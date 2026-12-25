<?php

declare(strict_types=1);

use Bitrix\Main\Event;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;
use Bitrix\Main\Page\Asset;
use Bitrix\UI\Buttons\Color;
use Bitrix\UI\Toolbar\Facade\Toolbar;
use Tmc\RequestRevision;

Loader::registerAutoLoadClasses(null, [
    RequestRevision::class => '/local/php_interface/tmc/RequestRevision.php',
]);

EventManager::getInstance()->addEventHandler(
    'crm',
    'onEntityDetailsTabsInitialized',
    static function (Event $event): void {
        if ((int) $event->getParameter('entityTypeID') !== RequestRevision::TYPE_ID) {
            return;
        }

        $itemId = (int) $event->getParameter('entityID');

        try {
            if (!RequestRevision::canReturn($itemId) || !Loader::includeModule('ui')) {
                return;
            }

            Toolbar::addButton([
                'text' => 'На доработку',
                'color' => Color::SUCCESS,
                'dataset' => ['tmc-revision' => (string) $itemId],
            ]);

            $assets = Asset::getInstance();
            $assets->addString('<meta name="tmc-revision" content="' . $itemId . '">', true);
            $assets->addJs('/local/js/tmc/request-revision.js');
        } catch (Throwable $error) {
            error_log('[tmc.revision] ' . $error->getMessage());
        }
    }
);
