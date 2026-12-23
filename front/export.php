<?php

include '../../../inc/includes.php';

use GlpiPlugin\Buyinfo\Dashboard;
use GlpiPlugin\Buyinfo\Rights;

Session::checkLoginUser();
if (!Rights::canView()) {
    Html::displayErrorAndDie('Você precisa de permissão para exportar os dados da Gestão de Compras.');
}

try {
    $tickets = Dashboard::query($_GET);
} catch (Throwable $exception) {
    Session::addMessageAfterRedirect($exception->getMessage(), true, ERROR);
    Html::redirect('dashboard.php');
}

$filename = 'gestao-compras-' . date('Y-m-d-His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$output = fopen('php://output', 'wb');
if ($output === false) {
    exit;
}

fwrite($output, "\xEF\xBB\xBF");

$safeCell = static function (mixed $value): mixed {
    if (!is_string($value)) {
        return $value;
    }
    return preg_match('/^[=+\-@]/', $value) === 1 ? "'" . $value : $value;
};

$formatMoneyCsv = static function (mixed $value): string {
    if ($value === null || $value === '') {
        return '';
    }
    return number_format((float) $value, 2, ',', '');
};

$writeRow = static function (array $row) use ($output, $safeCell): void {
    fputcsv($output, array_map($safeCell, $row), ';', '"', '');
};

$writeRow([
    'Chamado',
    'Título',
    'Abertura',
    'Status',
    'Preenchimento',
    'Item',
    'Tipo',
    'Unidade de destino',
    'Local de uso',
    'Fornecedor',
    'Data da compra',
    'Data da aprovação',
    'Forma de pagamento',
    'Valor inicial',
    'Valor negociado',
    'Economia',
    'Aprovado',
    'Aprovado por',
    'Nota fiscal',
    'Nº Nota Fiscal',
    'Envio financeiro',
    'Entregue',
    'Avaliação aquisição/recebimento',
    'Custo-benefício',
    'Resultado final',
    'Observações',
]);

foreach ($tickets as $ticket) {
    $p = is_array($ticket['purchase'] ?? null) ? $ticket['purchase'] : [];
    $c = is_array($ticket['completion'] ?? null) ? $ticket['completion'] : [];

    $writeRow([
        $ticket['id'],
        $ticket['name'],
        $ticket['date_creation'],
        $ticket['status_name'] ?? '',
        $c['label'] ?? '',
        $p['item_name'] ?? '',
        $p['tipo_label'] ?? '',
        $ticket['unidade_destino'] ?? '',
        $p['local_label'] ?? '',
        $p['fornecedor_label'] ?? '',
        $p['purchase_date'] ?? '',
        $p['approval_date'] ?? '',
        $p['payment_method_label'] ?? '',
        $formatMoneyCsv($p['initial_value'] ?? null),
        $formatMoneyCsv($p['negotiated_value'] ?? null),
        $formatMoneyCsv($p['discount_value'] ?? null),
        $p['approved_label'] ?? '',
        $p['approved_by_label'] ?? '',
        $p['invoice_label'] ?? '',
        $p['invoice_number'] ?? '',
        $p['finance_sent_label'] ?? '',
        $p['delivered_label'] ?? '',
        $p['acquisition_eval_label'] ?? '',
        $p['cost_benefit_label'] ?? '',
        $p['final_result_label'] ?? '',
        $p['notes'] ?? '',
    ]);
}

fclose($output);
exit;
