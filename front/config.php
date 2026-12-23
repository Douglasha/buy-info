<?php

include '../../../inc/includes.php';

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Buyinfo\Config as BuyinfoConfig;
use GlpiPlugin\Buyinfo\FieldsMigrator;
use GlpiPlugin\Buyinfo\Menu;
use GlpiPlugin\Buyinfo\OptionRepository;
use GlpiPlugin\Buyinfo\Rights;

global $DB;

Session::checkLoginUser();
if (!Rights::canConfig()) {
    Html::displayErrorAndDie('Você precisa de permissão de configuração para acessar esta tela.');
}

$activeTab = (string) ($_REQUEST['tab'] ?? 'general');
if (!in_array($activeTab, ['general', 'lists', 'migration'], true)) {
    $activeTab = 'general';
}

$selectedList = (string) ($_REQUEST['list_key'] ?? 'tipo');
if (!OptionRepository::isValidListKey($selectedList)) {
    $selectedList = 'tipo';
}

$optionRepo = new OptionRepository($DB);
$migrator = new FieldsMigrator($DB);
$migrationReport = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    try {
        switch ($action) {
            case 'save_general':
                $activeTab = 'general';
                $selectedCategories = $_POST['category_ids'] ?? [];
                if (!is_array($selectedCategories)) {
                    $selectedCategories = BuyinfoConfig::parseCategoryIds((string) $selectedCategories);
                }
                $includeSubs = !empty($_POST['include_subcategories']);
                BuyinfoConfig::saveGeneral($selectedCategories, $includeSubs);
                Session::addMessageAfterRedirect('Configurações gerais salvas com sucesso.', true, INFO);
                Html::redirect('config.php?tab=general');
                break;

            case 'option_create':
                $activeTab = 'lists';
                $listKey = (string) ($_POST['list_key'] ?? 'tipo');
                $selectedList = OptionRepository::isValidListKey($listKey) ? $listKey : 'tipo';
                $optionRepo->create(
                    $selectedList,
                    (string) ($_POST['name'] ?? ''),
                    (int) ($_POST['sort_order'] ?? 0)
                );
                Session::addMessageAfterRedirect('Opção adicionada com sucesso.', true, INFO);
                Html::redirect('config.php?tab=lists&list_key=' . urlencode($selectedList));
                break;

            case 'option_update':
                $activeTab = 'lists';
                $listKey = (string) ($_POST['list_key'] ?? 'tipo');
                $selectedList = OptionRepository::isValidListKey($listKey) ? $listKey : 'tipo';
                $optionRepo->update(
                    (int) ($_POST['option_id'] ?? 0),
                    (string) ($_POST['name'] ?? ''),
                    (int) ($_POST['sort_order'] ?? 0),
                    !empty($_POST['is_active'])
                );
                Session::addMessageAfterRedirect('Opção atualizada com sucesso.', true, INFO);
                Html::redirect('config.php?tab=lists&list_key=' . urlencode($selectedList));
                break;

            case 'option_toggle':
                $activeTab = 'lists';
                $listKey = (string) ($_POST['list_key'] ?? 'tipo');
                $selectedList = OptionRepository::isValidListKey($listKey) ? $listKey : 'tipo';
                $newState = $optionRepo->toggleActive((int) ($_POST['option_id'] ?? 0));
                Session::addMessageAfterRedirect(
                    $newState ? 'Opção reativada com sucesso.' : 'Opção desativada com sucesso.',
                    true,
                    INFO
                );
                Html::redirect('config.php?tab=lists&list_key=' . urlencode($selectedList));
                break;

            case 'option_delete':
                $activeTab = 'lists';
                $listKey = (string) ($_POST['list_key'] ?? 'tipo');
                $selectedList = OptionRepository::isValidListKey($listKey) ? $listKey : 'tipo';
                $optionRepo->deleteIfUnused((int) ($_POST['option_id'] ?? 0));
                Session::addMessageAfterRedirect('Opção removida com sucesso.', true, INFO);
                Html::redirect('config.php?tab=lists&list_key=' . urlencode($selectedList));
                break;

            case 'migrate_dry_run':
                $activeTab = 'migration';
                $overwrite = !empty($_POST['overwrite_existing']);
                $migrationReport = $migrator->migrate(true, $overwrite);
                break;

            case 'migrate_execute':
                $activeTab = 'migration';
                $overwrite = !empty($_POST['overwrite_existing']);
                $migrationReport = $migrator->migrate(false, $overwrite);
                Session::addMessageAfterRedirect(
                    sprintf(
                        'Migração concluída: %d importado(s), %d atualizado(s), %d ignorado(s).',
                        $migrationReport['imported'],
                        $migrationReport['updated'],
                        $migrationReport['skipped_existing'] + $migrationReport['skipped_missing_ticket']
                    ),
                    true,
                    INFO
                );
                break;
        }
    } catch (Throwable $exception) {
        Session::addMessageAfterRedirect($exception->getMessage(), true, ERROR);
        if ($action !== 'migrate_dry_run' && $action !== 'migrate_execute') {
            $redirect = 'config.php?tab=' . urlencode($activeTab);
            if ($activeTab === 'lists') {
                $redirect .= '&list_key=' . urlencode($selectedList);
            }
            Html::redirect($redirect);
        }
    }
}

$usesHub = Plugin::isPluginActive('unimedhub');
Html::header(
    'Gestão de Compras — Configurações',
    $_SERVER['PHP_SELF'],
    $usesHub ? 'unimedapps' : 'tools',
    $usesHub ? 'GlpiPlugin\\Unimedhub\\Menu' : Menu::class,
    $usesHub ? 'buyinfo' : 'config'
);

$categories = [];
if ($DB->tableExists('glpi_itilcategories')) {
    foreach ($DB->request([
        'SELECT' => ['id', 'name', 'completename'],
        'FROM'   => 'glpi_itilcategories',
        'ORDER'  => ['completename ASC', 'name ASC'],
    ]) as $row) {
        $categories[] = [
            'id'   => (int) $row['id'],
            'name' => trim((string) (($row['completename'] ?? '') ?: ($row['name'] ?? ''))),
        ];
    }
}

$webDir = Plugin::getWebDir('buyinfo');

TemplateRenderer::getInstance()->display('@buyinfo/config.html.twig', [
    'active_tab'       => $activeTab,
    'selected_list'    => $selectedList,
    'config'           => BuyinfoConfig::getAll(),
    'effective_cats'   => BuyinfoConfig::getEffectiveCategoryIds(),
    'categories'       => $categories,
    'list_definitions' => OptionRepository::LIST_DEFINITIONS,
    'options_grouped'  => $optionRepo->listAllGrouped(false),
    'diagnosis'        => $migrator->diagnose(),
    'migration_report' => $migrationReport,
    'dashboard_url'    => $webDir . '/front/dashboard.php',
    'config_url'       => $webDir . '/front/config.php',
    'css_url'          => $webDir . '/public/css/buyinfo.css',
]);

Html::footer();
