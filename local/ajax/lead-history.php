<?php
// 	Задание №3
declare(strict_types=1);

use Bitrix\Main\Context;
use Bitrix\Main\Loader;
use Lead\InteractionTab;

define('NO_KEEP_STATISTIC', true);
define('PUBLIC_AJAX_MODE', true);
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

global $APPLICATION;

header('Cache-Control: private, no-store');
$request = Context::getCurrent()->getRequest();
$leadId = filter_var($request->getQuery('leadId'), FILTER_VALIDATE_INT);
$data = $request->getPost('PARAMS');
$token = $data['params']['sessid'] ?? $request->getPost('sessid');

if (!$request->isPost() || !is_string($token) || !hash_equals(bitrix_sessid(), $token)
    || !$leadId || !Loader::includeModule('crm') || !InteractionTab::canRead($leadId)
) {
    http_response_code(403);
    exit('Нет доступа к истории.');
}

$APPLICATION->ShowAjaxHead();
$APPLICATION->IncludeComponent('bitrix:main.ui.grid', '', InteractionTab::grid($leadId));
CMain::FinalActions();
