<?php

use GlpiPlugin\Buyinfo\Config as BuyinfoConfig;
use GlpiPlugin\Buyinfo\OptionRepository;
use GlpiPlugin\Buyinfo\Profile as BuyinfoProfile;
use GlpiPlugin\Buyinfo\Purchase;

function plugin_buyinfo_install(): bool
{
    global $DB;

    $defaultCharset = method_exists(DBConnection::class, 'getDefaultCharset')
        ? DBConnection::getDefaultCharset()
        : 'utf8mb4';
    $defaultCollation = method_exists(DBConnection::class, 'getDefaultCollation')
        ? DBConnection::getDefaultCollation()
        : 'utf8mb4_unicode_ci';
    $defaultKeySign = method_exists(DBConnection::class, 'getDefaultPrimaryKeySignOption')
        ? DBConnection::getDefaultPrimaryKeySignOption()
        : 'unsigned';

    $optionsTable = OptionRepository::TABLE;
    if (!$DB->tableExists($optionsTable)) {
        $sql = "CREATE TABLE `{$optionsTable}` (
            `id` int {$defaultKeySign} NOT NULL AUTO_INCREMENT,
            `list_key` varchar(64) NOT NULL,
            `name` varchar(255) NOT NULL,
            `sort_order` int NOT NULL DEFAULT 0,
            `is_active` tinyint(1) NOT NULL DEFAULT 1,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity_list_name` (`list_key`, `name`),
            KEY `idx_list_active_order` (`list_key`, `is_active`, `sort_order`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$defaultCharset} COLLATE={$defaultCollation} ROW_FORMAT=DYNAMIC";

        $DB->doQueryOrDie($sql, "Erro ao criar a tabela {$optionsTable}");
    }

    $purchasesTable = Purchase::getTable();
    if (!$DB->tableExists($purchasesTable)) {
        $sql = "CREATE TABLE `{$purchasesTable}` (
            `id` int {$defaultKeySign} NOT NULL AUTO_INCREMENT,
            `tickets_id` int {$defaultKeySign} NOT NULL,
            `entities_id` int {$defaultKeySign} NOT NULL DEFAULT 0,
            `item_name` varchar(255) DEFAULT NULL,
            `type_option_id` int {$defaultKeySign} DEFAULT NULL,
            `locations_id` int {$defaultKeySign} NOT NULL DEFAULT 0,
            `location_custom` varchar(255) DEFAULT NULL,
            `suppliers_id` int {$defaultKeySign} NOT NULL DEFAULT 0,
            `supplier_custom` varchar(255) DEFAULT NULL,
            `payment_method_option_id` int {$defaultKeySign} DEFAULT NULL,
            `payment_method_details` varchar(255) DEFAULT NULL,
            `purchase_date` date DEFAULT NULL,
            `initial_value` decimal(12,2) DEFAULT NULL,
            `negotiated_value` decimal(12,2) DEFAULT NULL,
            `discount_value` decimal(12,2) DEFAULT NULL,
            `approved_option_id` int {$defaultKeySign} DEFAULT NULL,
            `approval_date` date DEFAULT NULL,
            `approved_by_option_id` int {$defaultKeySign} DEFAULT NULL,
            `approved_by_users_id` int {$defaultKeySign} NOT NULL DEFAULT 0,
            `approved_by_custom` varchar(255) DEFAULT NULL,
            `invoice_option_id` int {$defaultKeySign} DEFAULT NULL,
            `invoice_number` varchar(100) DEFAULT NULL,
            `finance_sent_option_id` int {$defaultKeySign} DEFAULT NULL,
            `delivered_option_id` int {$defaultKeySign} DEFAULT NULL,
            `acquisition_eval_option_id` int {$defaultKeySign} DEFAULT NULL,
            `cost_benefit_option_id` int {$defaultKeySign} DEFAULT NULL,
            `final_result_option_id` int {$defaultKeySign} DEFAULT NULL,
            `notes` text DEFAULT NULL,
            `is_finalized` tinyint(1) NOT NULL DEFAULT 0,
            `finalized_at` timestamp NULL DEFAULT NULL,
            `users_id_finalized` int {$defaultKeySign} NOT NULL DEFAULT 0,
            `migrated_from_fields` tinyint(1) NOT NULL DEFAULT 0,
            `users_id_creation` int {$defaultKeySign} NOT NULL DEFAULT 0,
            `users_id_mod` int {$defaultKeySign} NOT NULL DEFAULT 0,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity_ticket` (`tickets_id`),
            KEY `idx_entities_id` (`entities_id`),
            KEY `idx_purchase_date` (`purchase_date`),
            KEY `idx_approval_date` (`approval_date`),
            KEY `idx_suppliers_id` (`suppliers_id`),
            KEY `idx_locations_id` (`locations_id`),
            KEY `idx_approved_by_option_id` (`approved_by_option_id`),
            KEY `idx_approved_by_users_id` (`approved_by_users_id`),
            KEY `idx_is_finalized` (`is_finalized`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$defaultCharset} COLLATE={$defaultCollation} ROW_FORMAT=DYNAMIC";

        $DB->doQueryOrDie($sql, "Erro ao criar a tabela {$purchasesTable}");
    }

    $suppliersPivotTable = Purchase::SUPPLIERS_TABLE;
    if (!$DB->tableExists($suppliersPivotTable)) {
        $sql = "CREATE TABLE `{$suppliersPivotTable}` (
            `id` int {$defaultKeySign} NOT NULL AUTO_INCREMENT,
            `purchases_id` int {$defaultKeySign} NOT NULL,
            `suppliers_id` int {$defaultKeySign} NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity_purchase_supplier` (`purchases_id`, `suppliers_id`),
            KEY `idx_suppliers_id` (`suppliers_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$defaultCharset} COLLATE={$defaultCollation} ROW_FORMAT=DYNAMIC";

        $DB->doQueryOrDie($sql, "Erro ao criar a tabela {$suppliersPivotTable}");
    }

    Purchase::ensureSchema($DB);

    (new OptionRepository($DB))->seedDefaults();
    (new OptionRepository($DB))->syncStandardLists();
    BuyinfoConfig::installDefaults();
    BuyinfoProfile::installRights();

    return true;
}

function plugin_buyinfo_uninstall(): bool
{
    global $DB;

    BuyinfoProfile::uninstallRights();
    BuyinfoConfig::uninstall();

    foreach ([Purchase::SUPPLIERS_TABLE, Purchase::getTable(), OptionRepository::TABLE] as $table) {
        if ($DB->tableExists($table)) {
            $DB->doQueryOrDie("DROP TABLE `{$table}`", "Erro ao remover a tabela {$table}");
        }
    }

    return true;
}
