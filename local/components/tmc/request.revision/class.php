<?php
// 	Задание №1
declare(strict_types=1);

use Bitrix\Main\Engine\ActionFilter;
use Bitrix\Main\Engine\Contract\Controllerable;
use Tmc\RequestRevision;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

final class TmcRequestRevisionComponent extends CBitrixComponent implements Controllerable
{
    public function configureActions(): array
    {
        return [
            'returnToStart' => [
                'prefilters' => [
                    new ActionFilter\Authentication(),
                    new ActionFilter\HttpMethod([ActionFilter\HttpMethod::METHOD_POST]),
                    new ActionFilter\Csrf(),
                ],
            ],
        ];
    }

    public function returnToStartAction(int $itemId): array
    {
        try {
            return RequestRevision::run($itemId);
        } catch (Throwable $error) {
            error_log('[tmc.revision] ' . $error->getMessage());

            return ['started' => false, 'message' => 'Ошибка возврата. Проверь стадию заявки.'];
        }
    }
}
