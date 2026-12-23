<?php

include '../../../inc/includes.php';

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Buyinfo\PurchaseService;
use GlpiPlugin\Buyinfo\Rights;

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

global $DB;

Session::checkLoginUser();

$respond = static function (array $payload, int $status = 200): never {
    http_response_code($status);
    $payload['csrf_token'] = Session::getNewCSRFToken();
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
};

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    $service = new PurchaseService($DB);

    if ($method === 'GET') {
        if (!Rights::canView()) {
            $respond(['ok' => false, 'error' => 'Sem permissão para visualizar informações de compras.'], 403);
        }

        $ticketId = (int) ($_GET['tickets_id'] ?? 0);
        if ($ticketId <= 0) {
            $respond(['ok' => false, 'error' => 'Informe um chamado válido.'], 400);
        }

        $context = $service->getFormContext($ticketId);
        $html = TemplateRenderer::getInstance()->render('@buyinfo/purchase_form.html.twig', [
            'context'  => $context,
            'can_edit' => Rights::canEdit(),
            'mode'     => 'drawer',
        ]);

        $respond([
            'ok'           => true,
            'ticket'       => $context['ticket'],
            'completion'   => $context['completion'],
            'is_finalized' => $context['is_finalized'],
            'can_edit'     => Rights::canEdit(),
            'html'         => $html,
        ]);
    }

    if ($method === 'POST') {
        if (!Rights::canEdit()) {
            $respond(['ok' => false, 'error' => 'Você não possui permissão para editar informações de compras.'], 403);
        }

        $ticketId = (int) ($_POST['tickets_id'] ?? 0);
        if ($ticketId <= 0) {
            $respond(['ok' => false, 'error' => 'Informe um chamado válido.'], 400);
        }

        $action = (string) ($_POST['buyinfo_action'] ?? 'save');

        if ($action === 'reopen') {
            $updatedTicket = $service->reopen($ticketId);
            $context = $service->getFormContext($ticketId);
            $html = TemplateRenderer::getInstance()->render('@buyinfo/purchase_form.html.twig', [
                'context'  => $context,
                'can_edit' => Rights::canEdit(),
                'mode'     => 'drawer',
            ]);

            $respond([
                'ok'           => true,
                'action'       => 'reopen',
                'message'      => 'Lançamento reaberto para edição.',
                'ticket'       => $updatedTicket,
                'completion'   => $context['completion'],
                'is_finalized' => false,
                'html'         => $html,
            ]);
        }

        $finalize = $action === 'finalize';
        $updatedTicket = $service->save($ticketId, $_POST, $finalize);

        $respond([
            'ok'           => true,
            'action'       => $finalize ? 'finalize' : 'save',
            'message'      => $finalize
                ? 'Informações salvas e lançamento finalizado com sucesso.'
                : 'Informações da compra salvas com sucesso.',
            'ticket'       => $updatedTicket,
            'is_finalized' => $finalize,
        ]);
    }

    $respond(['ok' => false, 'error' => 'Método HTTP não suportado.'], 405);
} catch (RuntimeException $exception) {
    $respond(['ok' => false, 'error' => $exception->getMessage()], 400);
} catch (Throwable $exception) {
    error_log('Plugin BuyInfo AJAX: ' . $exception->getMessage() . ' in ' . $exception->getFile() . ':' . $exception->getLine());
    $msg = Rights::isSuperAdmin()
        ? 'Erro ao processar os dados da compra: ' . $exception->getMessage()
        : 'Erro inesperado ao processar os dados da compra.';
    $respond(['ok' => false, 'error' => $msg], 500);
}
