<?php
// 	Задание №3
declare(strict_types=1);

namespace Lead;

use Bitrix\Crm\Service\Container;
use Bitrix\Main\Application;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Event;
use Bitrix\Main\Type\DateTime;
use CCrmOwnerType;
use RuntimeException;
use Throwable;

final class InteractionSync
{
    private const TEXT_FIELD = 'UF_CRM_LAST_INTERACTIONS';
    private const DATE_FIELD = 'UF_CRM_LAST_INTERACTION_DATE';

    /** @var array<int, int[]> Привязки до удаления, только в текущем запросе. */
    private static array $beforeDelete = [];

    public static function onSave(Event $event): void
    {
        $id = (int) $event->getParameter('ID');
        if ($id <= 0) {
            return;
        }

        try {
            self::refresh(Comments::leadIds($id));
        } catch (Throwable $error) {
            self::logError($id, $error);
        }
    }

    public static function remember(Event $event): void
    {
        $key = $event->getParameter('primary');
        if (isset($key['ENTITY_TYPE_ID']) && (int) $key['ENTITY_TYPE_ID'] !== CCrmOwnerType::Lead) {
            return;
        }

        $id = (int) ($key['ID'] ?? $key['OWNER_ID'] ?? 0);
        if ($id > 0) {
            self::rememberComment($id);
        }
    }

    // Учитываем и случай, когда к моменту удаления записи её привязок уже нет.
    public static function beforeAction(Event $event): void
    {
        $action = $event->getParameter('action');
        if ($action && strtolower($action->getName()) === 'delete') {
            $id = (int) $action->getController()->getRequest()->get('id');
            if ($id > 0) {
                self::rememberComment($id);
            }
        }
    }

    private static function rememberComment(int $id): void
    {
        try {
            self::$beforeDelete[$id] ??= Comments::leadIds($id);
        } catch (Throwable $error) {
            self::logError($id, $error);
        }
    }

    public static function onDelete(Event $event): void
    {
        $id = (int) $event->getParameter('ID');
        $leadIds = self::$beforeDelete[$id] ?? [];
        unset(self::$beforeDelete[$id]);
        self::refresh($leadIds);
    }

    // При нескольких привязках CRM может удалить только одну связь.
    public static function onUnbind(Event $event): void
    {
        $key = $event->getParameter('primary');
        if ((int) ($key['ENTITY_TYPE_ID'] ?? 0) !== CCrmOwnerType::Lead) {
            return;
        }

        $id = (int) $key['OWNER_ID'];
        $leadId = (int) $key['ENTITY_ID'];
        if (in_array($leadId, self::$beforeDelete[$id] ?? [], true)) {
            self::$beforeDelete[$id] = array_diff(self::$beforeDelete[$id], [$leadId]);
            if (!self::$beforeDelete[$id]) {
                unset(self::$beforeDelete[$id]);
            }
            self::refresh([$leadId]);
        }
    }

    private static function refresh(array $leadIds): void
    {
        foreach ($leadIds as $leadId) {
            try {
                self::rebuild($leadId);
            } catch (Throwable $error) {
                self::logError($leadId, $error);
            }
        }
    }

    public static function rebuild(int $leadId): void
    {
        $userId = (int) CurrentUser::get()->getId();
        if ($leadId <= 0 || $userId <= 0) {
            throw new RuntimeException('Не указан лид или пользователь.');
        }

        $crm = Container::getInstance();
        $rights = $crm->getUserPermissions($userId)->item();
        if (!$rights->canRead(CCrmOwnerType::Lead, $leadId) || !$rights->canUpdate(CCrmOwnerType::Lead, $leadId)) {
            throw new RuntimeException('Для пересчёта требуется чтение и изменение лида.');
        }

        $db = Application::getConnection();
        $lock = 'lead_interactions_' . $leadId;
        if (!$db->lock($lock, 5)) {
            throw new RuntimeException('Лид занят другим пересчётом.');
        }

        try {
            $factory = $crm->getFactory(CCrmOwnerType::Lead);
            $item = $factory?->getItem($leadId);
            if (!$item || !$item->hasField(self::TEXT_FIELD) || !$item->hasField(self::DATE_FIELD)) {
                throw new RuntimeException('Не найден лид или его поля взаимодействия.');
            }

            $comments = Comments::page($leadId, 3);
            $text = Comments::summary($comments);
            $date = $comments[0]['CREATED'] ?? null;
            $previous = $item->get(self::DATE_FIELD);
            $unchanged = $previous instanceof DateTime
                ? $previous->getTimestamp() === $date?->getTimestamp()
                : (string) $previous === (string) $date;

            if ((string) $item->get(self::TEXT_FIELD) === $text && $unchanged) {
                return;
            }

            $item->set(self::TEXT_FIELD, $text);
            $item->set(self::DATE_FIELD, $date);

            $result = $factory->getUpdateOperation($item)
                ->disableAutomation()
                ->disableBizProc()
                ->disableSaveToHistory()
                ->launch();

            if (!$result->isSuccess()) {
                $codes = array_map(static fn($error): string => (string) $error->getCode(), $result->getErrors());
                throw new RuntimeException('Ошибка сохранения лида. Коды CRM — ' . implode(', ', $codes));
            }
        } finally {
            $db->unlock($lock);
        }
    }

    private static function logError(int $id, Throwable $error): void
    {
        error_log('[lead.interactions] ID ' . $id . ' ' . $error->getMessage());
    }
}
