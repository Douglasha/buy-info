<?php

namespace GlpiPlugin\Buyinfo;

use CommonDBTM;
use CommonGLPI;
use DBConnection;
use DBmysql;
use Glpi\Application\View\TemplateRenderer;
use Plugin;
use Ticket;

final class Purchase extends CommonDBTM
{
    public const SUPPLIERS_TABLE = 'glpi_plugin_buyinfo_purchases_suppliers';

    public static $rightname = Rights::RIGHT_PURCHASE;

    private static bool $schemaChecked = false;

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_buyinfo_purchases';
    }

    public static function getTypeName($nb = 0): string
    {
        return 'Informações da Compra';
    }

    public static function getIcon(): string
    {
        return 'ti ti-shopping-bag';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        if (!$item instanceof Ticket || $withtemplate) {
            return '';
        }

        if (!Rights::canView()) {
            return '';
        }

        $ticketId = (int) $item->getID();
        if ($ticketId <= 0) {
            return '';
        }

        if (!self::shouldDisplayForTicket($item)) {
            return '';
        }

        $hasRecord = self::existsForTicket($ticketId);
        return self::createTabEntry(
            self::getTypeName(),
            $hasRecord ? 1 : 0,
            self::class
        );
    }

    public static function displayTabContentForItem(
        CommonGLPI $item,
        $tabnum = 1,
        $withtemplate = 0
    ): bool {
        if (!$item instanceof Ticket || !Rights::canView()) {
            return false;
        }

        $ticketId = (int) $item->getID();
        if ($ticketId <= 0 || !$item->canViewItem()) {
            return false;
        }

        global $DB;
        $service = new PurchaseService($DB);
        $context = $service->getFormContext($ticketId);

        $webDir = Plugin::getWebDir('buyinfo');
        $assetVer = defined('PLUGIN_BUYINFO_VERSION') ? PLUGIN_BUYINFO_VERSION : '1.2.1';

        TemplateRenderer::getInstance()->display('@buyinfo/ticket_tab.html.twig', [
            'context'           => $context,
            'can_edit'          => Rights::canEdit(),
            'form_action'       => $webDir . '/front/purchase.form.php',
            'dashboard_url'     => $webDir . '/front/dashboard.php',
            'css_url'           => $webDir . '/public/css/buyinfo.css?v=' . $assetVer,
            'searchable_js_url' => $webDir . '/public/js/searchable-select.js?v=' . $assetVer,
        ]);

        return true;
    }

    public static function shouldDisplayForTicket(Ticket $ticket): bool
    {
        $ticketId = (int) $ticket->getID();
        if ($ticketId <= 0) {
            return false;
        }

        $categoryId = (int) ($ticket->fields['itilcategories_id'] ?? 0);
        if (in_array($categoryId, Config::getEffectiveCategoryIds(), true)) {
            return true;
        }

        return self::existsForTicket($ticketId);
    }

    public static function existsForTicket(int $ticketId): bool
    {
        global $DB;

        if ($ticketId <= 0 || !$DB->tableExists(self::getTable())) {
            return false;
        }

        $row = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['tickets_id' => $ticketId],
            'LIMIT'  => 1,
        ])->current();

        return is_array($row);
    }

    /**
     * Garante que colunas adicionadas em versões novas existam mesmo sem reinstalação manual.
     */
    public static function ensureSchema(?DBmysql $db = null): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        if ($db === null) {
            global $DB;
            $db = $DB;
        }

        $table = self::getTable();
        if (!$db->tableExists($table)) {
            return;
        }

        $defaultCharset = method_exists(DBConnection::class, 'getDefaultCharset')
            ? DBConnection::getDefaultCharset()
            : 'utf8mb4';
        $defaultCollation = method_exists(DBConnection::class, 'getDefaultCollation')
            ? DBConnection::getDefaultCollation()
            : 'utf8mb4_unicode_ci';
        $defaultKeySign = method_exists(DBConnection::class, 'getDefaultPrimaryKeySignOption')
            ? DBConnection::getDefaultPrimaryKeySignOption()
            : 'unsigned';

        $alterParts = [];
        if (!$db->fieldExists($table, 'approved_by_option_id')) {
            $alterParts[] = "ADD COLUMN `approved_by_option_id` int {$defaultKeySign} DEFAULT NULL AFTER `approval_date`";
            $alterParts[] = "ADD KEY `idx_approved_by_option_id` (`approved_by_option_id`)";
        }
        if (!$db->fieldExists($table, 'is_finalized')) {
            $alterParts[] = "ADD COLUMN `is_finalized` tinyint(1) NOT NULL DEFAULT 0 AFTER `notes`";
            $alterParts[] = "ADD KEY `idx_is_finalized` (`is_finalized`)";
        }
        if (!$db->fieldExists($table, 'finalized_at')) {
            $alterParts[] = "ADD COLUMN `finalized_at` timestamp NULL DEFAULT NULL AFTER `is_finalized`";
        }
        if (!$db->fieldExists($table, 'users_id_finalized')) {
            $alterParts[] = "ADD COLUMN `users_id_finalized` int {$defaultKeySign} NOT NULL DEFAULT 0 AFTER `finalized_at`";
        }

        if ($alterParts !== []) {
            $db->doQuery("ALTER TABLE `{$table}` " . implode(', ', $alterParts));
        }

        $pivotTable = self::SUPPLIERS_TABLE;
        if (!$db->tableExists($pivotTable)) {
            $sql = "CREATE TABLE `{$pivotTable}` (
                `id` int {$defaultKeySign} NOT NULL AUTO_INCREMENT,
                `purchases_id` int {$defaultKeySign} NOT NULL,
                `suppliers_id` int {$defaultKeySign} NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_purchase_supplier` (`purchases_id`, `suppliers_id`),
                KEY `idx_suppliers_id` (`suppliers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$defaultCharset} COLLATE={$defaultCollation} ROW_FORMAT=DYNAMIC";
            $db->doQuery($sql);

            // Backfill automático de compras já cadastradas com fornecedor único
            try {
                $db->doQuery(
                    "INSERT IGNORE INTO `{$pivotTable}` (`purchases_id`, `suppliers_id`)
                     SELECT `id`, `suppliers_id` FROM `{$table}` WHERE `suppliers_id` > 0"
                );
            } catch (\Throwable) {
                // Ignora caso não existam registros ainda.
            }
        }

        // Sincroniza listas padrão da v1.2.0 (Aprovado por e ISO 9001) uma única vez
        if (Config::getSchemaSyncVersion() !== '1.2.0') {
            try {
                (new OptionRepository($db))->syncStandardLists();
                Config::setSchemaSyncVersion('1.2.0');
            } catch (\Throwable) {
                // Mantém o sistema operacional mesmo se a sincronização falhar.
            }
        }
    }
}
