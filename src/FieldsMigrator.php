<?php

namespace GlpiPlugin\Buyinfo;

use DBmysql;
use Session;

final class FieldsMigrator
{
    private const SOURCE_CLASS = 'PluginFieldsTicketinformaesdacompra';
    private const SOURCE_TABLE_FALLBACKS = [
        'glpi_plugin_fields_ticketinformaesdacompras',
        'glpi_plugin_fields_ticketinformacoesdacompras',
    ];

    /** @var array<string, list<array{column: string, table: string}>> */
    private const DROPDOWN_MAPPINGS = [
        'tipo' => [
            ['column' => 'plugin_fields_tipofielddropdowns_id', 'table' => 'glpi_plugin_fields_tipofielddropdowns'],
            ['column' => 'plugin_fields_tiposfielddropdowns_id', 'table' => 'glpi_plugin_fields_tiposfielddropdowns'],
        ],
        'aprovado' => [
            ['column' => 'plugin_fields_aprovadofielddropdowns_id', 'table' => 'glpi_plugin_fields_aprovadofielddropdowns'],
        ],
        'aprovado_por' => [
            ['column' => 'plugin_fields_aprovadoporfielddropdowns_id', 'table' => 'glpi_plugin_fields_aprovadoporfielddropdowns'],
        ],
        'nota_fiscal' => [
            ['column' => 'plugin_fields_notafiscalfielddropdowns_id', 'table' => 'glpi_plugin_fields_notafiscalfielddropdowns'],
        ],
        'envio_financeiro' => [
            ['column' => 'plugin_fields_enviopfinanceirofielddropdowns_id', 'table' => 'glpi_plugin_fields_enviopfinanceirofielddropdowns'],
        ],
        'entregue' => [
            ['column' => 'plugin_fields_entreguefielddropdowns_id', 'table' => 'glpi_plugin_fields_entreguefielddropdowns'],
        ],
        'avaliacao_aquisicao' => [
            ['column' => 'plugin_fields_avaliaraquisioerecebimentofielddropdowns_id', 'table' => 'glpi_plugin_fields_avaliaraquisioerecebimentofielddropdowns'],
        ],
        'custo_beneficio' => [
            ['column' => 'plugin_fields_custobenefciofielddropdowns_id', 'table' => 'glpi_plugin_fields_custobenefciofielddropdowns'],
        ],
        'resultado_final' => [
            ['column' => 'plugin_fields_avaliarresultadofinaldaaquisiofielddropdowns_id', 'table' => 'glpi_plugin_fields_avaliarresultadofinaldaaquisiofielddropdowns'],
        ],
    ];

    private const APPROVED_BY_MAPPINGS = [
        ['column' => 'plugin_fields_aprovadoporfielddropdowns_id', 'table' => 'glpi_plugin_fields_aprovadoporfielddropdowns'],
    ];

    private const LOCAL_MAPPINGS = [
        ['column' => 'locations_id', 'table' => 'glpi_locations'],
        ['column' => 'plugin_fields_localdeusofielddropdowns_id', 'table' => 'glpi_plugin_fields_localdeusofielddropdowns'],
        ['column' => 'plugin_fields_localdeusofields_id', 'table' => 'glpi_plugin_fields_localdeusofielddropdowns'],
        ['column' => 'plugin_fields_locaisfielddropdowns_id', 'table' => 'glpi_plugin_fields_locaisfielddropdowns'],
        ['column' => 'plugin_fields_localfielddropdowns_id', 'table' => 'glpi_plugin_fields_localfielddropdowns'],
        ['column' => 'plugin_fields_locaisdropdowns_id', 'table' => 'glpi_plugin_fields_locaisdropdowns'],
        ['column' => 'plugin_fields_localdropdowns_id', 'table' => 'glpi_plugin_fields_localdropdowns'],
        ['column' => 'plugin_fields_setordeusofielddropdowns_id', 'table' => 'glpi_plugin_fields_setordeusofielddropdowns'],
        ['column' => 'plugin_fields_setorfielddropdowns_id', 'table' => 'glpi_plugin_fields_setorfielddropdowns'],
        ['column' => 'plugin_fields_unidadefielddropdowns_id', 'table' => 'glpi_plugin_fields_unidadefielddropdowns'],
    ];

    private const SUPPLIER_MAPPINGS = [
        ['column' => 'suppliers_id', 'table' => 'glpi_suppliers'],
        ['column' => 'plugin_fields_suppliers_id', 'table' => 'glpi_suppliers'],
        ['column' => 'plugin_fields_suppliersfielddropdowns_id', 'table' => 'glpi_suppliers'],
        ['column' => 'plugin_fields_supplierfielddropdowns_id', 'table' => 'glpi_suppliers'],
        ['column' => 'suppliers_id_fornecedor', 'table' => 'glpi_suppliers'],
        ['column' => 'plugin_fields_fornecedorfielddropdowns_id', 'table' => 'glpi_plugin_fields_fornecedorfielddropdowns'],
        ['column' => 'plugin_fields_fornecedoresfielddropdowns_id', 'table' => 'glpi_plugin_fields_fornecedoresfielddropdowns'],
        ['column' => 'plugin_fields_fornecedordropdowns_id', 'table' => 'glpi_plugin_fields_fornecedordropdowns'],
    ];

    /** Colunas conhecidas de ID que não representam Fornecedor. */
    private const NON_SUPPLIER_ID_COLUMNS = [
        'id',
        'items_id',
        'entities_id',
        'locations_id',
        'plugin_fields_containers_id',
        'plugin_fields_tipofielddropdowns_id',
        'plugin_fields_tiposfielddropdowns_id',
        'plugin_fields_localdeusofielddropdowns_id',
        'plugin_fields_localdeusofields_id',
        'plugin_fields_locaisfielddropdowns_id',
        'plugin_fields_localfielddropdowns_id',
        'plugin_fields_locaisdropdowns_id',
        'plugin_fields_localdropdowns_id',
        'plugin_fields_setordeusofielddropdowns_id',
        'plugin_fields_setorfielddropdowns_id',
        'plugin_fields_unidadefielddropdowns_id',
        'plugin_fields_aprovadofielddropdowns_id',
        'plugin_fields_aprovadoporfielddropdowns_id',
        'plugin_fields_notafiscalfielddropdowns_id',
        'plugin_fields_enviopfinanceirofielddropdowns_id',
        'plugin_fields_entreguefielddropdowns_id',
        'plugin_fields_avaliaraquisioerecebimentofielddropdowns_id',
        'plugin_fields_custobenefciofielddropdowns_id',
        'plugin_fields_avaliarresultadofinaldaaquisiofielddropdowns_id',
    ];

    /** @var array<string, array<int, string>> */
    private array $tableNameCache = [];

    public function __construct(private readonly DBmysql $db)
    {
        Purchase::ensureSchema($this->db);
    }

    public function detectSourceTable(): ?string
    {
        $sourceClass = self::SOURCE_CLASS;
        if (class_exists($sourceClass) && method_exists($sourceClass, 'getTable')) {
            try {
                $table = (string) $sourceClass::getTable();
                if ($table !== '' && $this->db->tableExists($table)) {
                    return $table;
                }
            } catch (\Throwable) {
                // Faz fallback para os nomes conhecidos da tabela.
            }
        }

        foreach (self::SOURCE_TABLE_FALLBACKS as $candidate) {
            if ($this->db->tableExists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return array{
     *   available: bool,
     *   source_table: ?string,
     *   total_in_fields: int,
     *   already_in_buyinfo: int,
     *   pending_import: int
     * }
     */
    public function diagnose(): array
    {
        $alreadyInBuyinfo = $this->countBuyinfoRecords();
        $sourceTable = $this->detectSourceTable();
        if ($sourceTable === null || !$this->db->fieldExists($sourceTable, 'items_id')) {
            return [
                'available'          => false,
                'source_table'       => null,
                'total_in_fields'    => 0,
                'already_in_buyinfo' => $alreadyInBuyinfo,
                'pending_import'     => 0,
            ];
        }

        $fieldTicketIds = [];
        try {
            foreach ($this->db->request([
                'SELECT' => ['items_id'],
                'FROM'   => $sourceTable,
            ]) as $row) {
                $tId = (int) ($row['items_id'] ?? 0);
                if ($tId > 0) {
                    $fieldTicketIds[$tId] = true;
                }
            }
        } catch (\Throwable) {
            return [
                'available'          => false,
                'source_table'       => $sourceTable,
                'total_in_fields'    => 0,
                'already_in_buyinfo' => $alreadyInBuyinfo,
                'pending_import'     => 0,
            ];
        }

        $existingBuyinfoIds = $this->loadExistingBuyinfoTicketIds();
        $pending = 0;
        foreach (array_keys($fieldTicketIds) as $tId) {
            if (!isset($existingBuyinfoIds[$tId])) {
                $pending++;
            }
        }

        return [
            'available'          => true,
            'source_table'       => $sourceTable,
            'total_in_fields'    => count($fieldTicketIds),
            'already_in_buyinfo' => count($existingBuyinfoIds),
            'pending_import'     => $pending,
        ];
    }

    /**
     * Executa a simulação (dry-run) ou importação real dos registros do plugin Fields.
     *
     * @return array{
     *   dry_run: bool,
     *   source_table: ?string,
     *   processed: int,
     *   imported: int,
     *   updated: int,
     *   skipped_existing: int,
     *   skipped_missing_ticket: int,
     *   options_created: int,
     *   warnings: list<string>
     * }
     */
    public function migrate(bool $dryRun = true, bool $overwrite = false): array
    {
        $sourceTable = $this->detectSourceTable();
        $report = [
            'dry_run'                => $dryRun,
            'source_table'           => $sourceTable,
            'processed'              => 0,
            'imported'               => 0,
            'updated'                => 0,
            'skipped_existing'       => 0,
            'skipped_missing_ticket' => 0,
            'options_created'        => 0,
            'warnings'               => [],
        ];

        if ($sourceTable === null) {
            $report['warnings'][] = 'Tabela do bloco “Informações da compra” do plugin Fields não foi encontrada no banco de dados.';
            return $report;
        }

        $optionRepo = new OptionRepository($this->db);
        $existingMap = $this->loadExistingBuyinfoTicketIds();
        $supplierIndex = $this->buildNormalizedIndex('glpi_suppliers', ['name']);
        $locationIndex = $this->buildNormalizedIndex('glpi_locations', ['completename', 'name']);

        $createdVirtualOptions = [];
        $now = date('Y-m-d H:i:s');
        $currentUserId = (int) Session::getLoginUserID();

        foreach ($this->db->request([
            'SELECT' => ['*'],
            'FROM'   => $sourceTable,
            'ORDER'  => ['id ASC'],
        ]) as $row) {
            $report['processed']++;
            $ticketId = (int) ($row['items_id'] ?? 0);
            if ($ticketId <= 0) {
                $report['skipped_missing_ticket']++;
                continue;
            }

            $ticketInfo = $this->findTicketEntity($ticketId);
            if ($ticketInfo === null) {
                $report['skipped_missing_ticket']++;
                continue;
            }

            $alreadyExists = isset($existingMap[$ticketId]);
            if ($alreadyExists && !$overwrite) {
                $report['skipped_existing']++;
                continue;
            }

            $mappedOptions = [];
            foreach (self::DROPDOWN_MAPPINGS as $listKey => $candidates) {
                $columnName = OptionRepository::LIST_DEFINITIONS[$listKey]['purchase_column'];
                $label = $this->resolveFromMappings($row, $candidates);
                if ($label === null || $label === '') {
                    $mappedOptions[$columnName] = null;
                    continue;
                }

                $virtualKey = $listKey . ':' . Dashboard::normalize($label);
                $res = $optionRepo->findOrCreateByName($listKey, $label, $dryRun);
                if ($res['created'] && !isset($createdVirtualOptions[$virtualKey])) {
                    $createdVirtualOptions[$virtualKey] = true;
                    $report['options_created']++;
                }
                $mappedOptions[$columnName] = $res['id'] > 0 ? $res['id'] : null;
            }

            // Local de uso -> nativo glpi_locations (Fields ou Ticket) ou fallback textual
            [$locationId, $locationCustom, $sectorDetail] = $this->resolveLocation(
                $row,
                $locationIndex,
                $ticketInfo['locations_id']
            );

            // Fornecedor -> nativo glpi_suppliers ou fallback textual
            [$supplierId, $supplierCustom] = $this->resolveSupplier($row, $supplierIndex);

            // Forma de pagamento -> casa com lista ou preserva em detalhes
            $paymentRaw = trim((string) ($row['formadepgtofield'] ?? ''));
            $paymentOptionId = null;
            $paymentDetails = null;
            if ($paymentRaw !== '') {
                $existingPaymentOpt = $optionRepo->findByName('forma_pagamento', $paymentRaw);
                if ($existingPaymentOpt !== null) {
                    $paymentOptionId = (int) $existingPaymentOpt['id'];
                } else {
                    $paymentDetails = $this->truncate($paymentRaw, 255);
                }
            }

            $purchaseDate = $this->safeParseDate($row['datadacomprafield'] ?? null);
            $approvalDate = $this->safeParseDate($row['dataaprovaofield'] ?? null);

            $initialValue = $this->safeParseMoney($row['valorinicialfield'] ?? null);
            $negotiatedValue = $this->safeParseMoney($row['valornegociadofield'] ?? null);
            $discountValue = ($initialValue !== null && $negotiatedValue !== null)
                ? round($initialValue - $negotiatedValue, 2)
                : null;

            $notes = $sectorDetail !== null ? ('Setor/detalhe de uso (Fields): ' . $sectorDetail) : null;

            $itemName = trim((string) ($row['itenfield'] ?? ''));
            $payload = array_merge($mappedOptions, [
                'entities_id'              => $ticketInfo['entities_id'],
                'item_name'                => $itemName !== '' ? $this->truncate($itemName, 255) : null,
                'locations_id'             => $locationId,
                'location_custom'          => $locationCustom,
                'suppliers_id'             => $supplierId,
                'supplier_custom'          => $supplierCustom,
                'payment_method_option_id' => $paymentOptionId,
                'payment_method_details'   => $paymentDetails,
                'purchase_date'            => $purchaseDate,
                'initial_value'            => $initialValue,
                'negotiated_value'         => $negotiatedValue,
                'discount_value'           => $discountValue,
                'approval_date'            => $approvalDate,
                'approved_by_users_id'     => 0,
                'approved_by_custom'       => null,
                'notes'                    => $notes,
                'migrated_from_fields'     => 1,
                'users_id_mod'             => $currentUserId,
                'date_mod'                 => $now,
            ]);

            if (!$dryRun) {
                try {
                    if ($alreadyExists) {
                        $this->db->update(Purchase::getTable(), $payload, ['tickets_id' => $ticketId]);
                        $existingRow = $this->db->request([
                            'SELECT' => ['id'],
                            'FROM'   => Purchase::getTable(),
                            'WHERE'  => ['tickets_id' => $ticketId],
                            'LIMIT'  => 1,
                        ])->current();
                        $purchaseId = is_array($existingRow) ? (int) ($existingRow['id'] ?? 0) : 0;
                        $report['updated']++;
                    } else {
                        $payload['tickets_id'] = $ticketId;
                        $payload['users_id_creation'] = $currentUserId;
                        $payload['date_creation'] = $now;
                        $this->db->insert(Purchase::getTable(), $payload);
                        $purchaseId = (int) $this->db->insertId();
                        $existingMap[$ticketId] = true;
                        $report['imported']++;
                    }

                    if ($purchaseId > 0 && $this->db->tableExists(Purchase::SUPPLIERS_TABLE)) {
                        $this->db->delete(Purchase::SUPPLIERS_TABLE, ['purchases_id' => $purchaseId]);
                        if ($supplierId > 0) {
                            $this->db->insert(Purchase::SUPPLIERS_TABLE, [
                                'purchases_id' => $purchaseId,
                                'suppliers_id' => $supplierId,
                            ]);
                        }
                    }
                } catch (\Throwable $e) {
                    if (count($report['warnings']) < 30) {
                        $report['warnings'][] = "Chamado #{$ticketId}: " . $e->getMessage();
                    }
                }
            } else {
                if ($alreadyExists) {
                    $report['updated']++;
                } else {
                    $existingMap[$ticketId] = true;
                    $report['imported']++;
                }
            }
        }

        if (!$dryRun) {
            $summary = sprintf(
                'Processados: %d | Importados: %d | Atualizados: %d | Ignorados: %d | Novas opções: %d',
                $report['processed'],
                $report['imported'],
                $report['updated'],
                $report['skipped_existing'] + $report['skipped_missing_ticket'],
                $report['options_created']
            );
            Config::saveMigrationLog($summary);
        }

        return $report;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, int> $locationIndex
     * @return array{0: int, 1: ?string, 2: ?string} [locations_id, location_custom, extra_sector_detail]
     */
    private function resolveLocation(array $row, array $locationIndex, int $ticketLocationId = 0): array
    {
        $sectorText = null;
        if (isset($row['setordeusofield']) && is_string($row['setordeusofield']) && trim($row['setordeusofield']) !== '') {
            $sectorText = trim($row['setordeusofield']);
        }

        // 1. Qualquer coluna nativa de FK para glpi_locations (ex.: locations_id, locations_id_localdeusofield)
        foreach ($row as $colKey => $colVal) {
            $k = strtolower((string) $colKey);
            if (!str_starts_with($k, 'locations_id') && !str_contains($k, 'location')) {
                continue;
            }
            if (is_numeric($colVal) && (int) $colVal > 0) {
                $id = (int) $colVal;
                $locName = $this->lookupTableName('glpi_locations', $id);
                if ($locName !== null) {
                    $extra = ($sectorText !== null && Dashboard::normalize($sectorText) !== Dashboard::normalize($locName))
                        ? $sectorText
                        : null;
                    return [$id, null, $extra];
                }
            }
        }

        // 2. Dropdowns conhecidos do Fields para local/setor
        $label = $this->resolveFromMappings($row, self::LOCAL_MAPPINGS);

        // 3. Qualquer outra coluna numérica contendo local/setor/unidade apontando para glpi_locations
        if ($label === null || $label === '') {
            foreach ($row as $colKey => $colVal) {
                $k = strtolower((string) $colKey);
                if (!str_contains($k, 'local') && !str_contains($k, 'setor') && !str_contains($k, 'unidade')) {
                    continue;
                }
                if (is_numeric($colVal) && (int) $colVal > 0) {
                    $id = (int) $colVal;
                    $locName = $this->lookupTableName('glpi_locations', $id);
                    if ($locName !== null) {
                        $extra = ($sectorText !== null && Dashboard::normalize($sectorText) !== Dashboard::normalize($locName))
                            ? $sectorText
                            : null;
                        return [$id, null, $extra];
                    }
                }
            }
        }

        // 4. Localização nativa já vinculada ao próprio chamado (glpi_tickets.locations_id)
        if (($label === null || $label === '') && $ticketLocationId > 0) {
            $ticketLocName = $this->lookupTableName('glpi_locations', $ticketLocationId);
            if ($ticketLocName !== null) {
                $extra = ($sectorText !== null && Dashboard::normalize($sectorText) !== Dashboard::normalize($ticketLocName))
                    ? $sectorText
                    : null;
                return [$ticketLocationId, null, $extra];
            }
        }

        // 5. Fallback textual (ex.: setordeusofield)
        if ($label === null || $label === '') {
            foreach ($row as $key => $val) {
                $k = strtolower((string) $key);
                if (!str_contains($k, 'local') && !str_contains($k, 'setor') && !str_contains($k, 'unidade')) {
                    continue;
                }
                if (is_string($val) && trim($val) !== '' && !is_numeric($val)) {
                    $label = trim($val);
                    break;
                }
            }
        }

        if ($label === null || $label === '') {
            return [0, null, null];
        }

        $norm = Dashboard::normalize($label);
        if (isset($locationIndex[$norm])) {
            $locId = $locationIndex[$norm];
            $extra = ($sectorText !== null && Dashboard::normalize($sectorText) !== $norm) ? $sectorText : null;
            return [$locId, null, $extra];
        }

        return [0, $this->truncate($label, 255), null];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, int> $supplierIndex
     * @return array{0: int, 1: ?string}
     */
    private function resolveSupplier(array $row, array $supplierIndex): array
    {
        // 1. Qualquer coluna com 'supplier' ou 'forneced' contendo ID de glpi_suppliers (ex.: suppliers_id_fornecedorfield)
        foreach ($row as $colKey => $colVal) {
            $k = strtolower((string) $colKey);
            if (!str_contains($k, 'supplier') && !str_contains($k, 'forneced')) {
                continue;
            }
            if (is_numeric($colVal) && (int) $colVal > 0) {
                $id = (int) $colVal;
                if ($this->lookupTableName('glpi_suppliers', $id) !== null) {
                    return [$id, null];
                }
            }
        }

        // 2. Dropdowns conhecidos do Fields para fornecedor
        $label = $this->resolveFromMappings($row, self::SUPPLIER_MAPPINGS);

        // 3. Qualquer coluna de dropdown do Fields com 'forneced'/'supplier' cujo nome da tabela siga o padrão glpi_<col sem _id>
        if ($label === null || $label === '') {
            foreach ($row as $colKey => $colVal) {
                $k = strtolower((string) $colKey);
                if ((!str_contains($k, 'supplier') && !str_contains($k, 'forneced')) || !str_ends_with($k, '_id')) {
                    continue;
                }
                $id = (int) $colVal;
                if ($id <= 0) {
                    continue;
                }
                $candidateTable = 'glpi_' . substr($k, 0, -3);
                $resolved = $this->lookupTableName($candidateTable, $id);
                if ($resolved !== null && $resolved !== '') {
                    $label = $resolved;
                    break;
                }
            }
        }

        // 4. Inspeciona qualquer coluna de ID não mapeada que aponte para glpi_suppliers (mesmo critério do plugin compras)
        if ($label === null || $label === '') {
            foreach ($row as $colKey => $colVal) {
                $k = strtolower((string) $colKey);
                if (
                    in_array($k, self::NON_SUPPLIER_ID_COLUMNS, true)
                    || str_starts_with($k, 'locations_id')
                    || str_starts_with($k, 'users_id')
                ) {
                    continue;
                }
                if (str_ends_with($k, '_id') || str_ends_with($k, 'dropdowns_id') || str_ends_with($k, 's_id')) {
                    $id = (int) $colVal;
                    if ($id > 0 && $this->lookupTableName('glpi_suppliers', $id) !== null) {
                        return [$id, null];
                    }
                }
            }
        }

        // 5. Fallback textual em colunas de fornecedor
        if ($label === null || $label === '') {
            foreach ($row as $colKey => $colVal) {
                $k = strtolower((string) $colKey);
                if (!str_contains($k, 'forneced') && !str_contains($k, 'supplier')) {
                    continue;
                }
                if (is_string($colVal) && trim($colVal) !== '' && !is_numeric($colVal)) {
                    $label = trim($colVal);
                    break;
                }
            }
        }

        if ($label === null || $label === '') {
            return [0, null];
        }

        $norm = Dashboard::normalize($label);
        if (isset($supplierIndex[$norm])) {
            return [$supplierIndex[$norm], null];
        }

        return [0, $this->truncate($label, 255)];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, int> $userIndex
     * @return array{0: int, 1: ?string}
     */
    private function resolveApprovedBy(array $row, array $userIndex): array
    {
        $label = $this->resolveFromMappings($row, self::APPROVED_BY_MAPPINGS);
        if ($label === null || $label === '') {
            return [0, null];
        }

        $norm = Dashboard::normalize($label);
        if (isset($userIndex[$norm])) {
            return [$userIndex[$norm], null];
        }

        return [0, $this->truncate($label, 255)];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<array{column: string, table: string}> $mappings
     */
    private function resolveFromMappings(array $row, array $mappings): ?string
    {
        foreach ($mappings as $map) {
            $col = $map['column'];
            $id = (int) ($row[$col] ?? 0);
            if ($id > 0) {
                $name = $this->lookupTableName($map['table'], $id);
                if ($name !== null && $name !== '') {
                    return $name;
                }
            }
        }
        return null;
    }

    private function lookupTableName(string $table, int $id): ?string
    {
        if ($id <= 0) {
            return null;
        }

        if (!isset($this->tableNameCache[$table])) {
            $this->tableNameCache[$table] = [];
            if ($this->db->tableExists($table)) {
                $hasComplete = $this->db->fieldExists($table, 'completename');
                $cols = $hasComplete ? ['id', 'name', 'completename'] : ['id', 'name'];
                try {
                    foreach ($this->db->request(['SELECT' => $cols, 'FROM' => $table]) as $r) {
                        $label = trim((string) (($r['completename'] ?? '') ?: ($r['name'] ?? '')));
                        if ($label !== '') {
                            $this->tableNameCache[$table][(int) $r['id']] = $label;
                        }
                    }
                } catch (\Throwable) {
                    // Ignora caso a tabela auxiliar tenha formato inesperado.
                }
            }
        }

        return $this->tableNameCache[$table][$id] ?? null;
    }

    /**
     * @param list<string> $fields
     * @return array<string, int>
     */
    private function buildNormalizedIndex(string $table, array $fields): array
    {
        $index = [];
        if (!$this->db->tableExists($table)) {
            return $index;
        }

        $where = [];
        if ($this->db->fieldExists($table, 'is_deleted')) {
            $where['is_deleted'] = 0;
        }

        $cols = array_merge(['id'], $fields);
        foreach ($this->db->request([
            'SELECT' => $cols,
            'FROM'   => $table,
            'WHERE'  => $where,
        ]) as $row) {
            $id = (int) $row['id'];
            foreach ($fields as $field) {
                $val = trim((string) ($row[$field] ?? ''));
                if ($val !== '') {
                    $norm = Dashboard::normalize($val);
                    if (!isset($index[$norm])) {
                        $index[$norm] = $id;
                    }
                }
            }
        }

        return $index;
    }

    /**
     * @return array<string, int>
     */
    private function buildUserNormalizedIndex(): array
    {
        $index = [];
        if (!$this->db->tableExists('glpi_users')) {
            return $index;
        }

        foreach ($this->db->request([
            'SELECT' => ['id', 'name', 'firstname', 'realname'],
            'FROM'   => 'glpi_users',
            'WHERE'  => ['is_deleted' => 0],
        ]) as $row) {
            $id = (int) $row['id'];
            $login = trim((string) ($row['name'] ?? ''));
            $full = trim(trim((string) ($row['firstname'] ?? '')) . ' ' . trim((string) ($row['realname'] ?? '')));
            foreach ([$full, $login] as $candidate) {
                if ($candidate !== '') {
                    $norm = Dashboard::normalize($candidate);
                    if (!isset($index[$norm])) {
                        $index[$norm] = $id;
                    }
                }
            }
        }

        return $index;
    }

    /**
     * @return array<int, bool>
     */
    private function loadExistingBuyinfoTicketIds(): array
    {
        $ids = [];
        if (!$this->db->tableExists(Purchase::getTable())) {
            return $ids;
        }

        foreach ($this->db->request([
            'SELECT' => ['tickets_id'],
            'FROM'   => Purchase::getTable(),
        ]) as $row) {
            $tId = (int) ($row['tickets_id'] ?? 0);
            if ($tId > 0) {
                $ids[$tId] = true;
            }
        }

        return $ids;
    }

    private function countBuyinfoRecords(): int
    {
        return count($this->loadExistingBuyinfoTicketIds());
    }

    /**
     * @return array{entities_id: int, locations_id: int}|null
     */
    private function findTicketEntity(int $ticketId): ?array
    {
        $row = $this->db->request([
            'SELECT' => ['id', 'entities_id', 'locations_id'],
            'FROM'   => 'glpi_tickets',
            'WHERE'  => ['id' => $ticketId],
            'LIMIT'  => 1,
        ])->current();

        return is_array($row)
            ? [
                'entities_id'  => (int) ($row['entities_id'] ?? 0),
                'locations_id' => (int) ($row['locations_id'] ?? 0),
            ]
            : null;
    }

    private function safeParseDate(mixed $raw): ?string
    {
        try {
            return PurchaseService::parseDateInput($raw, 'Data');
        } catch (\Throwable) {
            return null;
        }
    }

    private function safeParseMoney(mixed $raw): ?float
    {
        try {
            return PurchaseService::parseMoneyInput($raw, 'Valor');
        } catch (\Throwable) {
            return null;
        }
    }

    private function truncate(string $value, int $maxLength): string
    {
        return function_exists('mb_substr')
            ? mb_substr($value, 0, $maxLength, 'UTF-8')
            : substr($value, 0, $maxLength);
    }
}
