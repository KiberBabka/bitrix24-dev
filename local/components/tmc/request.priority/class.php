<?php
// 	Задание №2
declare(strict_types=1);

use Bitrix\Main\Engine\ActionFilter;
use Bitrix\Main\Engine\Contract\Controllerable;
use Tmc\RequestFields;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

final class TmcRequestPriorityComponent extends CBitrixComponent implements Controllerable
{
    public function configureActions(): array
    {
        return [
            'colors' => [
                'prefilters' => [
                    new ActionFilter\Authentication(),
                    new ActionFilter\HttpMethod([ActionFilter\HttpMethod::METHOD_POST]),
                    new ActionFilter\Csrf(),
                ],
            ],
        ];
    }

    public function colorsAction(array $ids): array
    {
        try {
            return ['colors' => RequestFields::priorities($ids)];
        } catch (Throwable $error) {
            error_log('[tmc.priority] ' . $error->getMessage());

            return ['colors' => null];
        }
    }
}
