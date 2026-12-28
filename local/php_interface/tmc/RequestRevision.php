<?php
// 	Задания №1
declare(strict_types=1);

namespace Tmc;

use Bitrix\Crm\Service\Container;
use Bitrix\Main\Application;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Loader;
use Bitrix\Main\UserTable;
use RuntimeException;

final class RequestRevision
{
    public const TYPE_ID = 1038;
    private const CATEGORY_ID = 8;
    private const APPROVAL = 'DT1038_8:CLIENT';
    private const START = 'DT1038_8:NEW';
    private const TEMPLATE_ID = 6;
    private const ADMIN_ID = 1;

    public static function canReturn(int $itemId): bool
    {
        return self::matchesStage($itemId, self::APPROVAL);
    }

    private static function matchesStage(int $itemId, string $stage): bool
    {
        $userId = (int) CurrentUser::get()->getId();

        if ($itemId <= 0 || $userId <= 0 || !Loader::includeModule('crm')) {
            return false;
        }

        $factory = Container::getInstance()->getFactory(self::TYPE_ID);
        if ($factory === null) {
            return false;
        }

        $items = $factory->getItemsFilteredByPermissions([
            'select' => ['ID'],
            'filter' => [
                '=ID' => $itemId,
                '=CATEGORY_ID' => self::CATEGORY_ID,
                '=CREATED_BY' => $userId,
                '=STAGE_ID' => $stage,
            ],
            'limit' => 1,
        ], $userId);

        return $items !== [];
    }

    public static function run(int $itemId): array
    {
        $db = Application::getConnection();
        $lock = 'tmc_revision_' . self::TYPE_ID . '_' . $itemId;

        if (!$db->lock($lock)) {
            return ['started' => false, 'message' => 'Возврат уже выполняется. Обнови карточку.'];
        }

        try {
            if (!self::canReturn($itemId)) {
                return ['started' => false, 'message' => 'Возврат недоступен. Обнови карточку.'];
            }

            self::startWorkflow($itemId);

            return ['started' => true, 'confirmed' => self::matchesStage($itemId, self::START)];
        } finally {
            $db->unlock($lock);
        }
    }

    private static function startWorkflow(int $itemId): void
    {
        if (!Loader::includeModule('bizproc')) {
            throw new RuntimeException('Модуль bizproc недоступен.');
        }

        $admin = UserTable::getByPrimary(self::ADMIN_ID, ['select' => ['ACTIVE']])->fetch();
        $groups = array_map('intval', \CUser::GetUserGroup(self::ADMIN_ID));

        if (($admin['ACTIVE'] ?? null) !== 'Y' || !in_array(1, $groups, true)) {
            throw new RuntimeException('Проверь учётную запись администратора БП.');
        }

        $type = \CCrmBizProcHelper::ResolveDocumentType(self::TYPE_ID);
        $document = \CCrmBizProcHelper::ResolveDocumentId(self::TYPE_ID, $itemId);

        if (!$type || !$document) {
            throw new RuntimeException('Не удалось определить документ CRM.');
        }

        $template = \CBPWorkflowTemplateLoader::GetList(
            [],
            ['ID' => self::TEMPLATE_ID, 'DOCUMENT_TYPE' => $type, 'ACTIVE' => 'Y'],
            false,
            false,
            ['ID']
        )->fetch();

        if (!$template) {
            throw new RuntimeException('Активный шаблон БП для заявок не найден.');
        }

        $errors = [];
        $workflowId = \CBPDocument::StartWorkflow(
            self::TEMPLATE_ID,
            $document,
            ['TargetUser' => 'user_' . self::ADMIN_ID],
            $errors
        );

        if (!$workflowId || $errors) {
            throw new RuntimeException($errors[0]['message'] ?? 'Ошибка запуска БП.');
        }
    }
}
