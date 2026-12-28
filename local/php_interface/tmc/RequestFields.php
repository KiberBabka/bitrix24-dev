<?php
// 	Задание №2
declare(strict_types=1);

namespace Tmc;

use Bitrix\Crm\Service\Container;
use Bitrix\Main\Context;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Loader;
use Bitrix\Main\UI\Extension;
use RuntimeException;

final class RequestFields
{
    private const TYPE_ID = 1038;
    private const PRIORITY = 'UF_CRM_4_PRIORITY';
    private const COLORS = [26 => 'normal', 27 => 'urgent', 28 => 'critical'];

    public static function loadExtension(): void
    {
        $uri = Context::getCurrent()->getServer()->getRequestUri();
        $path = (string) parse_url($uri ?? '', PHP_URL_PATH);
        $prefix = '/crm/type/' . self::TYPE_ID . '/';

        if (str_starts_with($path, $prefix)) {
            Extension::load('tmc.request');
        }
    }

    /** @return array<int, string> */
    public static function priorities(array $ids): array
    {
        $userId = (int) CurrentUser::get()->getId();
        if ($userId <= 0 || !$ids || count($ids) > 100) {
            return [];
        }

        $unique = [];
        foreach ($ids as $raw) {
            if (!is_int($raw) && !is_string($raw)) {
                return [];
            }
            $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                return [];
            }
            $unique[$id] = $id;
        }

        if (!Loader::includeModule('crm')) {
            throw new RuntimeException('Модуль CRM недоступен.');
        }

        $factory = Container::getInstance()->getFactory(self::TYPE_ID);
        if ($factory === null) {
            throw new RuntimeException('Тип заявок на ТМЦ не найден.');
        }

        $items = $factory->getItemsFilteredByPermissions([
            'select' => ['ID', self::PRIORITY],
            'filter' => ['@ID' => array_values($unique)],
            'limit' => count($unique),
        ], $userId);

        $colors = [];
        foreach ($items as $item) {
            $priority = (int) $item->get(self::PRIORITY);
            $colors[$item->getId()] = self::COLORS[$priority] ?? '';
        }

        return $colors;
    }
}
