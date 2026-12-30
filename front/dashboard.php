<?php

include '../../../inc/includes.php';

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Buyinfo\Dashboard;
use GlpiPlugin\Buyinfo\DestinationUnitParser;
use GlpiPlugin\Buyinfo\Menu;
use GlpiPlugin\Buyinfo\Rights;

Session::checkLoginUser();
if (!Rights::canView()) {
    Html::displayErrorAndDie('Você precisa de permissão para visualizar a Gestão de Compras.');
}

$usesHub = Plugin::isPluginActive('unimedhub');
Html::header(
    'Gestão de Compras',
    $_SERVER['PHP_SELF'],
    $usesHub ? 'unimedapps' : 'tools',
    $usesHub ? 'GlpiPlugin\\Unimedhub\\Menu' : Menu::class,
    $usesHub ? 'buyinfo' : 'dashboard'
);

$query = $_GET;
if (empty($query)) {
    $query['competencia'] = date('Y-m');
} elseif (!empty($query['data_aprovacao_inicio']) || !empty($query['data_aprovacao_fim'])) {
    if (empty($query['data_inicio']) && empty($query['data_fim'])) {
        $query['competencia'] = '';
    }
}

$error = null;
$tickets = [];
try {
    $tickets = Dashboard::query($query);
} catch (InvalidArgumentException $exception) {
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    error_log('Plugin BuyInfo dashboard: ' . $exception->getMessage());
    $error = 'Não foi possível carregar os chamados de compras.';
}

$totals = Dashboard::totals($tickets);
$queryString = http_build_query(
    array_filter($query, static fn(mixed $value): bool => !is_array($value) && $value !== '')
);

$availableDestinationUnits = Dashboard::destinationUnits();
$selectedDestinationUnit = isset($query['unidade_destino']) && !is_array($query['unidade_destino'])
    ? (DestinationUnitParser::resolveUnitName((string) $query['unidade_destino']) ?? trim((string) $query['unidade_destino']))
    : '';

$availableLocations = Dashboard::locations($tickets);
if (!empty($query['local']) && !is_array($query['local']) && !in_array($query['local'], $availableLocations, true)) {
    $availableLocations[] = (string) $query['local'];
    natcasesort($availableLocations);
    $availableLocations = array_values($availableLocations);
}

$webDir = Plugin::getWebDir('buyinfo');
$assetVer = defined('PLUGIN_BUYINFO_VERSION') ? PLUGIN_BUYINFO_VERSION : '1.2.1';

TemplateRenderer::getInstance()->display('@buyinfo/dashboard.html.twig', [
    'query'                     => $query,
    'query_string'              => $queryString,
    'error'                     => $error,
    'tickets'                   => $tickets,
    'totals'                    => $totals,
    'available_units'           => $availableDestinationUnits,
    'selected_unit'             => $selectedDestinationUnit,
    'available_locations'       => $availableLocations,
    'can_edit'                  => Rights::canEdit(),
    'can_config'                => Rights::canConfig(),
    'csrf_token'                => Session::getNewCSRFToken(),
    'ajax_purchase_url'         => $webDir . '/ajax/purchase.php',
    'export_url'                => $webDir . '/front/export.php' . ($queryString !== '' ? '?' . $queryString : ''),
    'config_url'                => $webDir . '/front/config.php',
    'dashboard_url'             => $webDir . '/front/dashboard.php',
    'css_url'                   => $webDir . '/public/css/buyinfo.css?v=' . $assetVer,
    'searchable_js_url'         => $webDir . '/public/js/searchable-select.js?v=' . $assetVer,
    'js_url'                    => $webDir . '/public/js/dashboard.js?v=' . $assetVer,
    'evaluation_options'        => [
        'atende'        => 'Atende',
        'parcial'       => 'Atende parcialmente',
        'nao_atende'    => 'Não atende',
        'sem_avaliacao' => 'Sem avaliação',
    ],
    'status_badges'             => [
        1 => 'bg-blue-lt',
        2 => 'bg-azure-lt',
        3 => 'bg-indigo-lt',
        4 => 'bg-yellow-lt',
        5 => 'bg-green-lt',
        6 => 'bg-secondary-lt',
    ],
]);

Html::footer();
