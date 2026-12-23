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
    $service = new PurchaseService($DB);
    $action = (string) ($_POST['buyinfo_action'] ?? 'save');

    if ($action === 'reopen') {
        $service->reopen($ticketId);
        Session::addMessageAfterRedirect('Lançamento reaberto para edição.', true, INFO);
    } elseif ($action === 'finalize') {
        $service->save($ticketId, $_POST, true);
        Session::addMessageAfterRedirect('Informações salvas e lançamento finalizado com sucesso.', true, INFO);
    } else {
        $service->save($ticketId, $_POST, false);
        Session::addMessageAfterRedirect('Informações da compra salvas com sucesso.', true, INFO);
    }
} catch (Throwable $exception) {
    error_log('Plugin BuyInfo (ticket tab): ' . $exception->getMessage());
    Session::addMessageAfterRedirect($exception->getMessage(), true, ERROR);
}

Html::back();
