<?php

namespace GlpiPlugin\Buyinfo;

use DBmysql;
use RuntimeException;
use Session;
use Ticket;

final class PurchaseService
{
    private const STATUS_NAMES = [
        1 => 'Novo',
        2 => 'Processando (Atribuído)',
        3 => 'Processando (Planejado)',
        4 => 'Pendente',
        5 => 'Solucionado',
        6 => 'Fechado',
    ];

    private const OPTION_FIELDS = [
        'type_option_id'             => 'tipo',
        'payment_method_option_id'   => 'forma_pagamento',
        'approved_option_id'         => 'aprovado',
        'approved_by_option_id'      => 'aprovado_por',
        'invoice_option_id'          => 'nota_fiscal',
        'finance_sent_option_id'     => 'envio_financeiro',
        'delivered_option_id'        => 'entregue',
        'acquisition_eval_option_id' => 'avaliacao_aquisicao',
        'cost_benefit_option_id'     => 'custo_beneficio',
        'final_result_option_id'     => 'resultado_final',
    ];

    public function __construct(private readonly DBmysql $db)
    {
        Purchase::ensureSchema($this->db);
    }

    /**
     * Carrega o contexto completo para o drawer lateral ou aba do chamado.
     *
     * @return array<string, mixed>
     */
    public function getFormContext(int $ticketId): array
    {
        $ticket = new Ticket();
        if ($ticketId <= 0 || !$ticket->getFromDB($ticketId) || !$ticket->canViewItem()) {
            throw new RuntimeException('Chamado não encontrado ou sem permissão de visualização.');
        }

        $purchaseRow = $this->findByTicketId($ticketId);
        $nativeLocationId = (int) ($ticket->fields['locations_id'] ?? 0);
        $nativeSupplierIds = $this->findNativeTicketSupplierIds($ticketId);
        $savedSupplierIds = $purchaseRow !== null
            ? $this->loadPurchaseSupplierIds((int) $purchaseRow['id'], (int) ($purchaseRow['suppliers_id'] ?? 0))
            : [];

        $data = $this->buildEditableData($purchaseRow, $nativeLocationId, $savedSupplierIds, $nativeSupplierIds);
        $optionRepo = new OptionRepository($this->db);

        $selectedOptionIds = [];
        foreach (array_keys(self::OPTION_FIELDS) as $col) {
            if (!empty($data[$col])) {
                $selectedOptionIds[] = (int) $data[$col];
            }
        }

        $ticketSummary = $this->buildTicketSummary($ticket);
        $audit = $this->buildAuditInfo($purchaseRow);

        $isFinalized = $purchaseRow !== null && (int) ($purchaseRow['is_finalized'] ?? 0) === 1;

        return [
            'ticket'       => $ticketSummary,
            'purchase'     => $data,
            'has_saved'    => $purchaseRow !== null,
            'is_finalized' => $isFinalized,
            'completion'   => self::computeCompletion($purchaseRow, $savedSupplierIds),
            'audit'        => $audit,
            'lists'        => $optionRepo->listAllGrouped(true, $selectedOptionIds),
            'suppliers'    => $this->listSuppliers($data['supplier_ids']),
            'locations'    => $this->listLocations((int) $data['locations_id']),
        ];
    }

    /**
     * Valida e salva os dados de compra para o chamado informado.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed> Registro consolidado pronto para atualizar o painel
     */
    public function save(int $ticketId, array $input, bool $finalize = false): array
    {
        if (!Rights::canEdit()) {
            throw new RuntimeException('Você não possui permissão para preencher ou editar informações de compras.');
        }

        $ticket = new Ticket();
        if ($ticketId <= 0 || !$ticket->getFromDB($ticketId) || !$ticket->canViewItem()) {
            throw new RuntimeException('Chamado não encontrado ou sem permissão de acesso.');
        }

        $existing = $this->findByTicketId($ticketId);
        if ($existing !== null && (int) ($existing['is_finalized'] ?? 0) === 1) {
            throw new RuntimeException('Este lançamento está finalizado. Reabra-o antes de alterar os dados.');
        }

        $optionRepo = new OptionRepository($this->db);

        $itemName = self::nullableString($input['item_name'] ?? null, 255);
        $locationId = max(0, (int) ($input['locations_id'] ?? 0));
        $locationCustom = self::nullableString($input['location_custom'] ?? null, 255);
        $supplierIds = self::parseIdList($input['suppliers_id'] ?? []);
        $primarySupplierId = $supplierIds[0] ?? 0;
        $supplierCustom = self::nullableString($input['supplier_custom'] ?? null, 255);
        $paymentDetails = self::nullableString($input['payment_method_details'] ?? null, 255);
        $invoiceNumber = self::nullableString($input['invoice_number'] ?? null, 100);
        $notes = self::nullableText($input['notes'] ?? null);

        $purchaseDate = self::parseDateInput($input['purchase_date'] ?? null, 'Data da compra');
        $approvalDate = self::parseDateInput($input['approval_date'] ?? null, 'Data da aprovação');

        $initialValue = self::parseMoneyInput($input['initial_value'] ?? null, 'Valor inicial');
        $negotiatedValue = self::parseMoneyInput($input['negotiated_value'] ?? null, 'Valor negociado');
        $discountValue = ($initialValue !== null && $negotiatedValue !== null)
            ? round($initialValue - $negotiatedValue, 2)
            : null;

        $optionValues = [];
        foreach (self::OPTION_FIELDS as $column => $listKey) {
            $optId = (int) ($input[$column] ?? 0);
            if ($optId > 0) {
                if (!$optionRepo->belongsToList($optId, $listKey)) {
                    throw new RuntimeException("Opção inválida selecionada para o campo {$listKey}.");
                }
                $optionValues[$column] = $optId;
            } else {
                $optionValues[$column] = null;
            }
        }

        // Quando um registro nativo é selecionado, limpa o fallback textual se duplicado
        if ($locationId > 0 && $locationCustom !== null && $locationCustom === $this->lookupLocationName($locationId)) {
            $locationCustom = null;
        }
        if ($primarySupplierId > 0 && $supplierCustom !== null && $supplierCustom === $this->lookupSupplierName($primarySupplierId)) {
            $supplierCustom = null;
        }

        $now = date('Y-m-d H:i:s');
        $userId = (int) Session::getLoginUserID();

        $payload = array_merge($optionValues, [
            'entities_id'            => (int) ($ticket->fields['entities_id'] ?? 0),
            'item_name'              => $itemName,
            'locations_id'           => $locationId,
            'location_custom'        => $locationCustom,
            'suppliers_id'           => $primarySupplierId,
            'supplier_custom'        => $supplierCustom,
            'payment_method_details' => $paymentDetails,
            'purchase_date'          => $purchaseDate,
            'initial_value'          => $initialValue,
            'negotiated_value'       => $negotiatedValue,
            'discount_value'         => $discountValue,
            'approval_date'          => $approvalDate,
            'approved_by_users_id'   => 0,
            'approved_by_custom'     => null,
            'invoice_number'         => $invoiceNumber,
            'notes'                  => $notes,
            'users_id_mod'           => $userId,
            'date_mod'               => $now,
        ]);

        if ($finalize) {
            $payload['is_finalized'] = 1;
            $payload['finalized_at'] = $now;
            $payload['users_id_finalized'] = $userId;
        }

        if ($existing !== null) {
            $purchaseId = (int) $existing['id'];
            $this->db->update(Purchase::getTable(), $payload, ['id' => $purchaseId]);
        } else {
            $payload['tickets_id'] = $ticketId;
            $payload['users_id_creation'] = $userId;
            $payload['date_creation'] = $now;
            $this->db->insert(Purchase::getTable(), $payload);
            $purchaseId = (int) $this->db->insertId();
        }

        $this->syncPurchaseSuppliers($purchaseId, $supplierIds);

        $searchService = new TicketSearchService($this->db);
        $ticketRow = $searchService->findSingle($ticketId);
        if ($ticketRow === null) {
            throw new RuntimeException('Dados salvos, mas não foi possível recarregar o resumo do chamado.');
        }

        return $ticketRow;
    }

    /**
     * Reabre um lançamento finalizado para permitir novas edições.
     *
     * @return array<string, mixed>
     */
    public function reopen(int $ticketId): array
    {
        if (!Rights::canEdit()) {
            throw new RuntimeException('Você não possui permissão para reabrir lançamentos de compras.');
        }

        $ticket = new Ticket();
        if ($ticketId <= 0 || !$ticket->getFromDB($ticketId) || !$ticket->canViewItem()) {
            throw new RuntimeException('Chamado não encontrado ou sem permissão de acesso.');
        }

        $existing = $this->findByTicketId($ticketId);
        if ($existing !== null) {
            $this->db->update(
                Purchase::getTable(),
                [
                    'is_finalized'       => 0,
                    'finalized_at'       => null,
                    'users_id_finalized' => 0,
                    'users_id_mod'       => (int) Session::getLoginUserID(),
                    'date_mod'           => date('Y-m-d H:i:s'),
                ],
                ['id' => (int) $existing['id']]
            );
        }

        $searchService = new TicketSearchService($this->db);
        $ticketRow = $searchService->findSingle($ticketId);
        if ($ticketRow === null) {
            throw new RuntimeException('Lançamento reaberto, mas não foi possível recarregar o resumo do chamado.');
        }

        return $ticketRow;
    }

    /**
     * Calcula a situação de preenchimento do registro de compra.
     *
     * @param array<string, mixed>|null $row
     * @param list<int> $supplierIds
     * @return array{code: string, label: string, badge: string}
     */
    public static function computeCompletion(?array $row, array $supplierIds = []): array
    {
        if ($row === null) {
            return [
                'code'  => 'empty',
                'label' => 'Pendente',
                'badge' => 'bg-yellow-lt',
            ];
        }

        if ((int) ($row['is_finalized'] ?? 0) === 1) {
            return [
                'code'  => 'finalized',
                'label' => 'Finalizado',
                'badge' => 'bg-green text-green-fg',
            ];
        }

        $anyFilled = $supplierIds !== [];
        $checkColumns = [
            'item_name',
            'type_option_id',
            'locations_id',
            'location_custom',
            'suppliers_id',
            'supplier_custom',
            'payment_method_option_id',
            'payment_method_details',
            'purchase_date',
            'initial_value',
            'negotiated_value',
            'approved_option_id',
            'approval_date',
            'approved_by_option_id',
            'approved_by_users_id',
            'approved_by_custom',
            'invoice_option_id',
            'invoice_number',
            'finance_sent_option_id',
            'delivered_option_id',
            'acquisition_eval_option_id',
            'cost_benefit_option_id',
            'final_result_option_id',
            'notes',
        ];

        if (!$anyFilled) {
            foreach ($checkColumns as $col) {
                $val = $row[$col] ?? null;
                if ($val !== null && $val !== '' && (is_string($val) ? trim($val) !== '' : (float) $val != 0.0)) {
                    $anyFilled = true;
                    break;
                }
            }
        }

        if (!$anyFilled) {
            return [
                'code'  => 'empty',
                'label' => 'Pendente',
                'badge' => 'bg-yellow-lt',
            ];
        }

        $hasItem = trim((string) ($row['item_name'] ?? '')) !== '';
        $hasSupplier = $supplierIds !== []
            || ((int) ($row['suppliers_id'] ?? 0) > 0)
            || trim((string) ($row['supplier_custom'] ?? '')) !== '';
        $hasDate = trim((string) ($row['purchase_date'] ?? '')) !== '';
        $hasNegotiated = $row['negotiated_value'] !== null && $row['negotiated_value'] !== '';
        $hasClosingStage = ((int) ($row['delivered_option_id'] ?? 0) > 0)
            || ((int) ($row['final_result_option_id'] ?? 0) > 0);

        if ($hasItem && $hasSupplier && $hasDate && $hasNegotiated && $hasClosingStage) {
            return [
                'code'  => 'complete',
                'label' => 'Completo',
                'badge' => 'bg-green-lt',
            ];
        }

        return [
            'code'  => 'partial',
            'label' => 'Em andamento',
            'badge' => 'bg-azure-lt',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByTicketId(int $ticketId): ?array
    {
        if ($ticketId <= 0 || !$this->db->tableExists(Purchase::getTable())) {
            return null;
        }

        $row = $this->db->request([
            'SELECT' => ['*'],
            'FROM'   => Purchase::getTable(),
            'WHERE'  => ['tickets_id' => $ticketId],
            'LIMIT'  => 1,
        ])->current();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed>|null $row
     * @param list<int> $savedSupplierIds
     * @param list<int> $nativeSupplierIds
     * @return array<string, mixed>
     */
    private function buildEditableData(
        ?array $row,
        int $nativeLocationId,
        array $savedSupplierIds,
        array $nativeSupplierIds
    ): array {
        $initial = $row !== null && $row['initial_value'] !== null ? (float) $row['initial_value'] : null;
        $negotiated = $row !== null && $row['negotiated_value'] !== null ? (float) $row['negotiated_value'] : null;
        $discount = $row !== null && $row['discount_value'] !== null
            ? (float) $row['discount_value']
            : (($initial !== null && $negotiated !== null) ? round($initial - $negotiated, 2) : null);

        $supplierIds = $row !== null ? $savedSupplierIds : $nativeSupplierIds;
        $legacyApprovedBy = '';
        if ($row !== null && (int) ($row['approved_by_option_id'] ?? 0) <= 0) {
            $legacyApprovedBy = trim((string) ($row['approved_by_custom'] ?? ''));
            if ($legacyApprovedBy === '' && (int) ($row['approved_by_users_id'] ?? 0) > 0) {
                $legacyApprovedBy = $this->lookupUserName((int) $row['approved_by_users_id']);
            }
        }

        return [
            'id'                         => $row !== null ? (int) $row['id'] : 0,
            'item_name'                  => (string) ($row['item_name'] ?? ''),
            'type_option_id'             => (int) ($row['type_option_id'] ?? 0),
            'locations_id'               => $row !== null ? (int) ($row['locations_id'] ?? 0) : $nativeLocationId,
            'location_custom'            => (string) ($row['location_custom'] ?? ''),
            'suppliers_id'               => $supplierIds[0] ?? 0,
            'supplier_ids'               => $supplierIds,
            'supplier_custom'            => (string) ($row['supplier_custom'] ?? ''),
            'payment_method_option_id'   => (int) ($row['payment_method_option_id'] ?? 0),
            'payment_method_details'     => (string) ($row['payment_method_details'] ?? ''),
            'purchase_date'              => (string) ($row['purchase_date'] ?? ''),
            'initial_value'              => $initial !== null ? number_format($initial, 2, ',', '.') : '',
            'negotiated_value'           => $negotiated !== null ? number_format($negotiated, 2, ',', '.') : '',
            'discount_value'             => $discount,
            'approved_option_id'         => (int) ($row['approved_option_id'] ?? 0),
            'approval_date'              => (string) ($row['approval_date'] ?? ''),
            'approved_by_option_id'      => (int) ($row['approved_by_option_id'] ?? 0),
            'approved_by_legacy'         => $legacyApprovedBy,
            'invoice_option_id'          => (int) ($row['invoice_option_id'] ?? 0),
            'invoice_number'             => (string) ($row['invoice_number'] ?? ''),
            'finance_sent_option_id'     => (int) ($row['finance_sent_option_id'] ?? 0),
            'delivered_option_id'        => (int) ($row['delivered_option_id'] ?? 0),
            'acquisition_eval_option_id' => (int) ($row['acquisition_eval_option_id'] ?? 0),
            'cost_benefit_option_id'     => (int) ($row['cost_benefit_option_id'] ?? 0),
            'final_result_option_id'     => (int) ($row['final_result_option_id'] ?? 0),
            'notes'                      => (string) ($row['notes'] ?? ''),
            'migrated_from_fields'       => (int) ($row['migrated_from_fields'] ?? 0) === 1,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTicketSummary(Ticket $ticket): array
    {
        $ticketId = (int) $ticket->getID();
        $status = (int) ($ticket->fields['status'] ?? 0);
        $destination = DestinationUnitParser::parseFromContent((string) ($ticket->fields['content'] ?? ''));

        if ($destination['units'] === []) {
            $searchService = new TicketSearchService($this->db);
            $resolved = $searchService->resolveDestinationUnitForTicket($ticketId, (string) ($ticket->fields['content'] ?? ''));
            $destination = $resolved;
        }

        return [
            'id'              => $ticketId,
            'name'            => (string) ($ticket->fields['name'] ?? ''),
            'status'          => $status,
            'status_name'     => self::STATUS_NAMES[$status] ?? '—',
            'date_creation'   => (string) ($ticket->fields['date'] ?? ''),
            'requester'       => $this->findTicketRequesterName($ticketId),
            'unidade_destino' => $destination['label'] !== '' ? $destination['label'] : '—',
            'url'             => Ticket::getFormURLWithID($ticketId, false),
        ];
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array<string, string>
     */
    private function buildAuditInfo(?array $row): array
    {
        if ($row === null) {
            return [
                'created_by' => '',
                'created_at' => '',
                'updated_by' => '',
                'updated_at' => '',
            ];
        }

        return [
            'created_by'   => $this->lookupUserName((int) ($row['users_id_creation'] ?? 0)),
            'created_at'   => (string) ($row['date_creation'] ?? ''),
            'updated_by'   => $this->lookupUserName((int) ($row['users_id_mod'] ?? 0)),
            'updated_at'   => (string) ($row['date_mod'] ?? ''),
            'finalized_by' => $this->lookupUserName((int) ($row['users_id_finalized'] ?? 0)),
            'finalized_at' => (string) ($row['finalized_at'] ?? ''),
        ];
    }

    /**
     * @return list<int>
     */
    private function findNativeTicketSupplierIds(int $ticketId): array
    {
        if (!$this->db->tableExists('glpi_suppliers_tickets')) {
            return [];
        }

        $ids = [];
        foreach ($this->db->request([
            'SELECT' => ['suppliers_id'],
            'FROM'   => 'glpi_suppliers_tickets',
            'WHERE'  => ['tickets_id' => $ticketId],
            'ORDER'  => ['id ASC'],
        ]) as $row) {
            $sId = (int) ($row['suppliers_id'] ?? 0);
            if ($sId > 0 && !in_array($sId, $ids, true)) {
                $ids[] = $sId;
            }
        }

        return $ids;
    }

    /**
     * @return list<int>
     */
    private function loadPurchaseSupplierIds(int $purchaseId, int $fallbackSupplierId = 0): array
    {
        $ids = [];
        if ($purchaseId > 0 && $this->db->tableExists(Purchase::SUPPLIERS_TABLE)) {
            foreach ($this->db->request([
                'SELECT' => ['suppliers_id'],
                'FROM'   => Purchase::SUPPLIERS_TABLE,
                'WHERE'  => ['purchases_id' => $purchaseId],
                'ORDER'  => ['id ASC'],
            ]) as $row) {
                $sId = (int) ($row['suppliers_id'] ?? 0);
                if ($sId > 0 && !in_array($sId, $ids, true)) {
                    $ids[] = $sId;
                }
            }
        }

        if ($ids === [] && $fallbackSupplierId > 0) {
            $ids[] = $fallbackSupplierId;
        }

        return $ids;
    }

    /**
     * @param list<int> $supplierIds
     */
    private function syncPurchaseSuppliers(int $purchaseId, array $supplierIds): void
    {
        if ($purchaseId <= 0 || !$this->db->tableExists(Purchase::SUPPLIERS_TABLE)) {
            return;
        }

        $this->db->delete(Purchase::SUPPLIERS_TABLE, ['purchases_id' => $purchaseId]);
        foreach ($supplierIds as $supplierId) {
            if ($supplierId > 0) {
                $this->db->insert(Purchase::SUPPLIERS_TABLE, [
                    'purchases_id' => $purchaseId,
                    'suppliers_id' => $supplierId,
                ]);
            }
        }
    }

    /**
     * @return list<int>
     */
    private static function parseIdList(mixed $raw): array
    {
        if (!is_array($raw)) {
            $raw = [$raw];
        }
        $ids = [];
        foreach ($raw as $item) {
            $val = (int) $item;
            if ($val > 0 && !in_array($val, $ids, true)) {
                $ids[] = $val;
            }
        }
        return $ids;
    }

    private function findTicketRequesterName(int $ticketId): string
    {
        if (!$this->db->tableExists('glpi_tickets_users')) {
            return '—';
        }

        $row = $this->db->request([
            'SELECT' => ['users_id', 'alternative_email'],
            'FROM'   => 'glpi_tickets_users',
            'WHERE'  => [
                'tickets_id' => $ticketId,
                'type'       => 1, // Requester
            ],
            'ORDER' => ['id ASC'],
            'LIMIT' => 1,
        ])->current();

        if (!is_array($row)) {
            return '—';
        }

        $userId = (int) ($row['users_id'] ?? 0);
        if ($userId > 0) {
            $name = $this->lookupUserName($userId);
            if ($name !== '') {
                return $name;
            }
        }

        $altEmail = trim((string) ($row['alternative_email'] ?? ''));
        return $altEmail !== '' ? $altEmail : '—';
    }

    /**
     * @param list<int> $selectedIds
     * @return list<array{id: int, name: string}>
     */
    private function listSuppliers(array $selectedIds = []): array
    {
        if (!$this->db->tableExists('glpi_suppliers')) {
            return [];
        }

        $where = [];
        if ($this->db->fieldExists('glpi_suppliers', 'is_deleted')) {
            $where['is_deleted'] = 0;
        }
        if (function_exists('getEntitiesRestrictCriteria')) {
            $where += getEntitiesRestrictCriteria('glpi_suppliers', '', '', true);
        }

        $items = [];
        $presentIds = [];
        foreach ($this->db->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => 'glpi_suppliers',
            'WHERE'  => $where,
            'ORDER'  => ['name ASC'],
        ]) as $row) {
            $id = (int) $row['id'];
            $name = trim((string) ($row['name'] ?? ''));
            if ($id > 0 && $name !== '') {
                $items[] = ['id' => $id, 'name' => $name];
                $presentIds[$id] = true;
            }
        }

        foreach ($selectedIds as $selectedId) {
            if ($selectedId > 0 && !isset($presentIds[$selectedId])) {
                $selectedName = $this->lookupSupplierName($selectedId);
                if ($selectedName !== '') {
                    array_unshift($items, ['id' => $selectedId, 'name' => $selectedName]);
                    $presentIds[$selectedId] = true;
                }
            }
        }

        return $items;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function listLocations(int $selectedId = 0): array
    {
        if (!$this->db->tableExists('glpi_locations')) {
            return [];
        }

        $where = [];
        if ($this->db->fieldExists('glpi_locations', 'is_deleted')) {
            $where['is_deleted'] = 0;
        }
        if (function_exists('getEntitiesRestrictCriteria')) {
            $where += getEntitiesRestrictCriteria('glpi_locations', '', '', true);
        }

        $items = [];
        $hasSelected = false;
        foreach ($this->db->request([
            'SELECT' => ['id', 'name', 'completename'],
            'FROM'   => 'glpi_locations',
            'WHERE'  => $where,
            'ORDER'  => ['completename ASC', 'name ASC'],
        ]) as $row) {
            $id = (int) $row['id'];
            $name = trim((string) (($row['completename'] ?? '') ?: ($row['name'] ?? '')));
            if ($id > 0 && $name !== '') {
                $items[] = ['id' => $id, 'name' => $name];
                if ($id === $selectedId) {
                    $hasSelected = true;
                }
            }
        }

        if ($selectedId > 0 && !$hasSelected) {
            $selectedName = $this->lookupLocationName($selectedId);
            if ($selectedName !== '') {
                array_unshift($items, ['id' => $selectedId, 'name' => $selectedName]);
            }
        }

        return $items;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function listUsers(int $selectedId = 0): array
    {
        if (!$this->db->tableExists('glpi_users')) {
            return [];
        }

        $items = [];
        $hasSelected = false;
        foreach ($this->db->request([
            'SELECT' => ['id', 'name', 'realname', 'firstname'],
            'FROM'   => 'glpi_users',
            'WHERE'  => [
                'is_deleted' => 0,
                'is_active'  => 1,
            ],
            'ORDER' => ['firstname ASC', 'realname ASC', 'name ASC'],
        ]) as $row) {
            $id = (int) $row['id'];
            $label = self::formatUserLabel($row);
            if ($id > 0 && $label !== '') {
                $items[] = ['id' => $id, 'name' => $label];
                if ($id === $selectedId) {
                    $hasSelected = true;
                }
            }
        }

        if ($selectedId > 0 && !$hasSelected) {
            $selectedName = $this->lookupUserName($selectedId);
            if ($selectedName !== '') {
                array_unshift($items, ['id' => $selectedId, 'name' => $selectedName]);
            }
        }

        return $items;
    }

    public static function formatUserLabel(array $row): string
    {
        $first = trim((string) ($row['firstname'] ?? ''));
        $last = trim((string) ($row['realname'] ?? ''));
        $login = trim((string) ($row['name'] ?? ''));
        $full = trim($first . ' ' . $last);

        if ($full !== '' && $login !== '') {
            return $full . ' (' . $login . ')';
        }

        return $full !== '' ? $full : $login;
    }

    private function lookupLocationName(int $id): string
    {
        if ($id <= 0 || !$this->db->tableExists('glpi_locations')) {
            return '';
        }

        $row = $this->db->request([
            'SELECT' => ['name', 'completename'],
            'FROM'   => 'glpi_locations',
            'WHERE'  => ['id' => $id],
            'LIMIT'  => 1,
        ])->current();

        return is_array($row) ? trim((string) (($row['completename'] ?? '') ?: ($row['name'] ?? ''))) : '';
    }

    private function lookupSupplierName(int $id): string
    {
        if ($id <= 0 || !$this->db->tableExists('glpi_suppliers')) {
            return '';
        }

        $row = $this->db->request([
            'SELECT' => ['name'],
            'FROM'   => 'glpi_suppliers',
            'WHERE'  => ['id' => $id],
            'LIMIT'  => 1,
        ])->current();

        return is_array($row) ? trim((string) ($row['name'] ?? '')) : '';
    }

    private function lookupUserName(int $id): string
    {
        if ($id <= 0 || !$this->db->tableExists('glpi_users')) {
            return '';
        }

        $row = $this->db->request([
            'SELECT' => ['name', 'realname', 'firstname'],
            'FROM'   => 'glpi_users',
            'WHERE'  => ['id' => $id],
            'LIMIT'  => 1,
        ])->current();

        return is_array($row) ? self::formatUserLabel($row) : '';
    }

    private static function nullableString(mixed $value, int $maxLength): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        $clean = trim((string) $value);
        if ($clean === '') {
            return null;
        }
        if (function_exists('mb_substr')) {
            return mb_substr($clean, 0, $maxLength, 'UTF-8');
        }
        return substr($clean, 0, $maxLength);
    }

    private static function nullableText(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        $clean = trim((string) $value);
        return $clean === '' ? null : $clean;
    }

    public static function parseDateInput(mixed $value, string $fieldLabel): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!Y-m-d H:i:s', '!Y-m-d H:i', '!d/m/Y H:i:s', '!d/m/Y H:i'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $raw);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        throw new RuntimeException("Data inválida informada em '{$fieldLabel}'.");
    }

    public static function parseMoneyInput(mixed $value, string $fieldLabel): ?float
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $cleaned = preg_replace('/[^\d,.-]/', '', $raw) ?? '';
        if ($cleaned === '' || $cleaned === '-' || $cleaned === '.' || $cleaned === ',') {
            throw new RuntimeException("Valor monetário inválido em '{$fieldLabel}'.");
        }

        if (str_contains($cleaned, ',') && str_contains($cleaned, '.')) {
            $lastComma = strrpos($cleaned, ',');
            $lastDot = strrpos($cleaned, '.');
            if ($lastComma !== false && $lastDot !== false && $lastComma > $lastDot) {
                $cleaned = str_replace('.', '', $cleaned);
                $cleaned = str_replace(',', '.', $cleaned);
            } else {
                $cleaned = str_replace(',', '', $cleaned);
            }
        } elseif (str_contains($cleaned, ',')) {
            $cleaned = str_replace(',', '.', $cleaned);
        }

        if (!is_numeric($cleaned)) {
            throw new RuntimeException("Valor monetário inválido em '{$fieldLabel}'.");
        }

        $amount = round((float) $cleaned, 2);
        if ($amount < 0) {
            throw new RuntimeException("O campo '{$fieldLabel}' não pode ser negativo.");
        }

        return $amount;
    }
}
