<?php

include '../../../inc/includes.php';

use GlpiPlugin\Buyinfo\Dashboard;
use GlpiPlugin\Buyinfo\Rights;
use GlpiPlugin\Buyinfo\XlsxExporter;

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

$formatDate = static function (?string $raw, bool $withTime = false): string {
    $trimmed = trim((string) $raw);
    if ($trimmed === '') {
        return '';
    }
    $ts = strtotime($trimmed);
    return $ts === false ? $trimmed : date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $ts);
};

$columns = [
    ['label' => 'Chamado',                         'type' => 'int',      'min_width' => 11],
    ['label' => 'Título',                          'type' => 'wrap',     'min_width' => 28, 'max_width' => 45],
    ['label' => 'Abertura',                        'type' => 'date',     'min_width' => 17],
    ['label' => 'Status',                          'type' => 'string',   'min_width' => 18],
    ['label' => 'Preenchimento',                   'type' => 'string',   'min_width' => 15],
    ['label' => 'Item',                            'type' => 'string',   'min_width' => 22, 'max_width' => 40],
    ['label' => 'Tipo',                            'type' => 'string',   'min_width' => 16],
    ['label' => 'Unidade de destino',              'type' => 'string',   'min_width' => 20],
    ['label' => 'Local de uso',                    'type' => 'string',   'min_width' => 22],
    ['label' => 'Fornecedor(es)',                  'type' => 'wrap',     'min_width' => 24, 'max_width' => 45],
    ['label' => 'Data da compra',                  'type' => 'date',     'min_width' => 15],
    ['label' => 'Data da aprovação',               'type' => 'date',     'min_width' => 16],
    ['label' => 'Forma de pagamento',              'type' => 'string',   'min_width' => 20],
    ['label' => 'Valor inicial',                   'type' => 'currency', 'min_width' => 15],
    ['label' => 'Valor negociado',                 'type' => 'currency', 'min_width' => 16],
    ['label' => 'Economia',                        'type' => 'currency', 'min_width' => 15],
    ['label' => 'Aprovado',                        'type' => 'string',   'min_width' => 13],
    ['label' => 'Aprovado por',                    'type' => 'string',   'min_width' => 16],
    ['label' => 'Nota fiscal',                     'type' => 'string',   'min_width' => 16],
    ['label' => 'Nº Nota Fiscal',                  'type' => 'string',   'min_width' => 15],
    ['label' => 'Envio financeiro',                'type' => 'string',   'min_width' => 16],
    ['label' => 'Entregue',                        'type' => 'string',   'min_width' => 13],
    ['label' => 'Avaliação aquisição/recebimento', 'type' => 'string',   'min_width' => 22],
    ['label' => 'Custo-benefício',                 'type' => 'string',   'min_width' => 20],
    ['label' => 'Resultado final',                 'type' => 'string',   'min_width' => 20],
    ['label' => 'Avaliação consolidada',           'type' => 'string',   'min_width' => 20],
    ['label' => 'Observações',                     'type' => 'wrap',     'min_width' => 26, 'max_width' => 50],
];

$rows = [];
foreach ($tickets as $ticket) {
    $p = is_array($ticket['purchase'] ?? null) ? $ticket['purchase'] : [];
    $c = is_array($ticket['completion'] ?? null) ? $ticket['completion'] : [];
    $ev = is_array($p['evaluation_summary'] ?? null) ? $p['evaluation_summary'] : [];
    $evLabel = ($ev['code'] ?? 'sem_avaliacao') === 'sem_avaliacao' ? '' : (string) ($ev['label'] ?? '');

    $rows[] = [
        (int) $ticket['id'],
        (string) ($ticket['name'] ?? ''),
        $formatDate((string) ($ticket['date_creation'] ?? ''), true),
        (string) ($ticket['status_name'] ?? ''),
        (string) ($c['label'] ?? ''),
        (string) ($p['item_name'] ?? ''),
        (string) ($p['tipo_label'] ?? ''),
        (string) ($ticket['unidade_destino'] ?? ''),
        (string) ($p['local_label'] ?? ''),
        (string) ($p['fornecedor_label'] ?? ''),
        $formatDate((string) ($p['purchase_date'] ?? '')),
        $formatDate((string) ($p['approval_date'] ?? '')),
        (string) ($p['payment_method_label'] ?? ''),
        $p['initial_value'] ?? null,
        $p['negotiated_value'] ?? null,
        $p['discount_value'] ?? null,
        (string) ($p['approved_label'] ?? ''),
        (string) ($p['approved_by_label'] ?? ''),
        (string) ($p['invoice_label'] ?? ''),
        (string) ($p['invoice_number'] ?? ''),
        (string) ($p['finance_sent_label'] ?? ''),
        (string) ($p['delivered_label'] ?? ''),
        (string) ($p['acquisition_eval_label'] ?? ''),
        (string) ($p['cost_benefit_label'] ?? ''),
        (string) ($p['final_result_label'] ?? ''),
        $evLabel,
        (string) ($p['notes'] ?? ''),
    ];
}

try {
    $binary = XlsxExporter::build($columns, $rows, 'Gestao de Compras');
} catch (Throwable $exception) {
    error_log('Plugin BuyInfo XLSX export: ' . $exception->getMessage());
    Session::addMessageAfterRedirect($exception->getMessage(), true, ERROR);
    Html::redirect('dashboard.php');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

$filename = 'gestao-compras-' . date('Y-m-d-His') . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($binary));
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

echo $binary;
exit;
