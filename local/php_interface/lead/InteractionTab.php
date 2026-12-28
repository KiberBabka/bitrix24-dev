<?php
// 	Задание №3
declare(strict_types=1);

namespace Lead;

use Bitrix\Crm\Service\Container;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Event;
use Bitrix\Main\EventResult;
use Bitrix\Main\Grid\Options;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\UI\PageNavigation;
use Bitrix\Main\UserTable;
use CCrmOwnerType;

final class InteractionTab
{
    private const GRID_ID = 'LEAD_INTERACTION_HISTORY';
    private const SIZES = [5, 10, 20, 50];

    public static function canRead(int $leadId): bool
    {
        $userId = (int) CurrentUser::get()->getId();

        return $userId > 0 && $leadId > 0
            && Container::getInstance()->getUserPermissions($userId)->item()->canRead(CCrmOwnerType::Lead, $leadId);
    }

    public static function add(Event $event): ?EventResult
    {
        $leadId = (int) $event->getParameter('entityID');
        if ((int) $event->getParameter('entityTypeID') !== CCrmOwnerType::Lead || !self::canRead($leadId)) {
            return null;
        }

        $url = '/local/ajax/lead-history.php?leadId=' . $leadId;
        $assets = Asset::getInstance();
        $assets->addString('<meta name="lead-history-url" content="' . $url . '">', true);
        $assets->addJs('/local/js/lead/history.js');

        $tabs = $event->getParameter('tabs');
        $tabs[] = [
            'id' => 'lead_interaction_history',
            'name' => 'История взаимодействия',
            'enabled' => true,
            'loader' => [
                'serviceUrl' => $url,
                'componentData' => ['template' => '', 'params' => ['sessid' => bitrix_sessid()]],
            ],
        ];

        return new EventResult(EventResult::SUCCESS, ['tabs' => $tabs]);
    }

    public static function grid(int $leadId): array
    {
        $options = new Options(self::GRID_ID);
        $sort = $options->getSorting(['sort' => ['CREATED' => 'desc']]);
        $oldestFirst = strtolower((string) ($sort['sort']['CREATED'] ?? 'desc')) === 'asc';

        $size = (int) $options->getNavParams(['nPageSize' => 5])['nPageSize'];
        $total = Comments::count($leadId);
        $nav = new PageNavigation('lead-history');
        $nav->allowAllRecords(false)
            ->setPageSizes(self::SIZES)
            ->setPageSize(in_array($size, self::SIZES, true) ? $size : 5)
            ->initFromUri();
        $nav->setRecordCount($total);
        $nav->setCurrentPage(max(1, min($nav->getCurrentPage(), $nav->getPageCount())));

        $comments = $total > 0 ? Comments::page($leadId, $nav->getLimit(), $nav->getOffset(), $oldestFirst) : [];
        $authors = self::authors($comments);
        $rows = [];
        foreach ($comments as $comment) {
            $authorId = (int) $comment['AUTHOR_ID'];
            $rows[] = [
                'id' => (int) $comment['ID'],
                'data' => [
                    'CREATED' => (clone $comment['CREATED'])->toUserTime()->format('d.m.Y H:i:s'),
                    'COMMENT' => htmlspecialcharsbx($comment['COMMENT']),
                    'AUTHOR_ID' => $authorId,
                ],
                'columns' => [
                    'AUTHOR_ID' => $authors[$authorId] ?? ($authorId ? 'Пользователь #' . $authorId : '—'),
                ],
            ];
        }

        return [
            'GRID_ID' => self::GRID_ID,
            'COLUMNS' => [
                ['id' => 'CREATED', 'name' => 'Дата создания', 'sort' => 'CREATED', 'default' => true],
                ['id' => 'COMMENT', 'name' => 'Комментарий', 'default' => true],
                ['id' => 'AUTHOR_ID', 'name' => 'Кто добавил', 'default' => true],
            ],
            'ROWS' => $rows,
            'SORT' => ['CREATED' => $oldestFirst ? 'asc' : 'desc'],
            'NAV_OBJECT' => $nav,
            'TOTAL_ROWS_COUNT' => $total,
            'SHOW_TOTAL_COUNTER' => true,
            'SHOW_PAGINATION' => true,
            'SHOW_PAGESIZE' => true,
            'PAGE_SIZES' => array_map(static fn(int $n): array => ['NAME' => $n, 'VALUE' => $n], self::SIZES),
            'SHOW_ROW_CHECKBOXES' => false,
            'SHOW_ROW_ACTIONS_MENU' => false,
            'SHOW_ACTION_PANEL' => false,
            'AJAX_MODE' => 'Y',
            'AJAX_OPTION_JUMP' => 'N',
            'AJAX_OPTION_HISTORY' => 'N',
        ];
    }

    private static function authors(array $comments): array
    {
        $ids = array_unique(array_filter(array_column($comments, 'AUTHOR_ID')));
        if (!$ids) {
            return [];
        }

        $users = UserTable::getList([
            'select' => ['ID', 'LAST_NAME', 'NAME'],
            'filter' => ['@ID' => array_values($ids)],
        ]);

        $links = [];
        while ($user = $users->fetch()) {
            $id = (int) $user['ID'];
            $name = trim($user['LAST_NAME'] . ' ' . $user['NAME']);
            $label = $name === '' ? 'Пользователь #' . $id : htmlspecialcharsbx($name);
            $links[$id] = '<a href="/company/personal/user/' . $id . '/">' . $label . '</a>';
        }

        return $links;
    }
}
