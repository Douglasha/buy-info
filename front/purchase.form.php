<?php

include '../../../inc/includes.php';

use GlpiPlugin\Buyinfo\PurchaseService;
use GlpiPlugin\Buyinfo\Rights;

global $DB;

Session::checkLoginUser();

if (!Rights::canEdit()) {
    Html::displayRightError();
}

$ticketId = (int) ($_POST['tickets_id'] ?? 0);
if ($ticketId <= 0) {
    Session::addMessageAfterRedirect('Chamado inválido.', true, ERROR);
    Html::back();
}

try {
    (new PurchaseService($DB))->save($ticketId, $_POST);
    Session::addMessageAfterRedirect('Informações da compra salvas com sucesso.', true, INFO);
} catch (Throwable $exception) {
    error_log('Plugin BuyInfo (ticket tab): ' . $exception->getMessage());
    Session::addMessageAfterRedirect($exception->getMessage(), true, ERROR);
}

Html::back();
