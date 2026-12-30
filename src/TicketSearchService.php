<?php

namespace GlpiPlugin\Buyinfo;

use DBmysql;
use Ticket;

final class TicketSearchService
{
    private const LIMIT = 5000;

    private const STATUS_NAMES = [
        1 => 'Novo',
        2 => 'Processando (Atribuído)',
        3 => 'Processando (Planejado)',
        4 => 'Pendente',
        5 => 'Solucionado',
        6 => 'Fechado',
    ];

    public function __construct(private readonly DBmysql $db)
    {
        Purchase::ensureSchema($this->db);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function search(RequestParameters $parameters): array
    {
        $categoryIds = Config::getEffectiveCategoryIds();
        $where = [
            'itilcategories_id' => $categoryIds,
            'is_deleted'        => 0,
        ];

        if ($parameters->dataInicio !== null && $parameters->dataFim !== null) {
            $where[] = ['date' => ['>=', $parameters->dataInicio]];
            $where[] = ['date' => ['<=', $parameters->dataFim]];
        } elseif ($parameters->dataInicio !== null) {
            $where['date'] = ['>=', $parameters->dataInicio];
        } elseif ($parameters->dataFim !== null) {
            $where['date'] = ['<=', $parameters->dataFim];
        } elseif ($parameters->competencia !== null) {
            $where['date'] = ['LIKE', '%' . $parameters->competencia . '%'];
        }

        if ($parameters->status !== null && ctype_digit($parameters->status)) {
            $where['status'] = (int) $parameters->status;
        }

        $rows = $this->db->request([
            'SELECT' => ['id', 'name', 'content', 'status', 'date', 'entities_id', 'locations_id'],
            'FROM'   => 'glpi_tickets',
            'WHERE'  => $where,
            'ORDER'  => ['date DESC'],
            'LIMIT'  => self::LIMIT,
        ]);

        $tickets = [];
        $ticketContents = [];
        $ticketModel = new Ticket();

        foreach ($rows as $row) {
            $ticketId = (int) $row['id'];
            if (!$ticketModel->getFromDB($ticketId) || !$ticketModel->canViewItem()) {
                continue;
            }
            $ticketContents[$ticketId] = (string) ($row['content'] ?? '');
            $tickets[$ticketId] = $this->makeBaseTicket($row);
        }

        $this->hydrateTickets($tickets, $ticketContents);

        if ($parameters->unidadeDestino !== null && $parameters->unidadeDestino !== '') {
            $unitFilter = $parameters->unidadeDestino;
            $tickets = array_filter($tickets, static function (array $ticket) use ($unitFilter): bool {
                $units = is_array($ticket['unidades_destino'] ?? null) ? $ticket['unidades_destino'] : [];
                return DestinationUnitParser::matchesFilter($units, $unitFilter);
            });
        }

        if ($parameters->local !== null && $parameters->local !== '') {
            $needle = Dashboard::normalize($parameters->local);
            $tickets = array_filter($tickets, static function (array $ticket) use ($needle): bool {
                $localVal = (string) ($ticket['purchase']['local_label'] ?? '');
                $haystack = Dashboard::normalize($localVal);
                if (str_contains($haystack, $needle)) {
                    return true;
                }
                if (str_ends_with($needle, 's') && strlen($needle) > 3) {
                    return str_contains($haystack, substr($needle, 0, -1));
                }
                return false;
            });
        }

        if ($parameters->fornecedor !== null && $parameters->fornecedor !== '') {
            $needle = Dashboard::normalize($parameters->fornecedor);
            $tickets = array_filter($tickets, static function (array $ticket) use ($needle): bool {
                $supplierVal = (string) ($ticket['purchase']['fornecedor_label'] ?? '');
                return str_contains(Dashboard::normalize($supplierVal), $needle);
            });
        }

        if ($parameters->situacao !== null && $parameters->situacao !== '') {
            $situacao = $parameters->situacao;
            $tickets = array_filter(
                $tickets,
                static fn(array $ticket): bool => (string) ($ticket['completion']['code'] ?? '') === $situacao
            );
        }

        if ($parameters->avaliacao !== null && $parameters->avaliacao !== '') {
            $evalFilter = $parameters->avaliacao;
            $tickets = array_filter(
                $tickets,
                static fn(array $ticket): bool => (string) ($ticket['purchase']['evaluation_summary']['code'] ?? 'sem_avaliacao') === $evalFilter
            );
        }

        if ($parameters->dataAprovacaoInicio !== null || $parameters->dataAprovacaoFim !== null) {
            $inicioTs = self::parseTimestamp($parameters->dataAprovacaoInicio, false);
            $fimTs = self::parseTimestamp($parameters->dataAprovacaoFim, true);

            $tickets = array_filter($tickets, static function (array $ticket) use ($inicioTs, $fimTs): bool {
                $dateRaw = (string) ($ticket['purchase']['approval_date'] ?? '');
                if ($dateRaw === '') {
                    return false;
                }
                $ts = self::parseTimestamp($dateRaw, false);
                if ($ts === null) {
                    return false;
                }
                if ($inicioTs !== null && $ts < $inicioTs) {
                    return false;
                }
                if ($fimTs !== null && $ts > $fimTs) {
                    return false;
                }
                return true;
            });
        }

        return array_values($tickets);
    }

    /**
     * Retorna um único chamado hidratado (usado após salvar no drawer AJAX).
     *
     * @return array<string, mixed>|null
     */
    public function findSingle(int $ticketId): ?array
    {
        $ticketModel = new Ticket();
        if ($ticketId <= 0 || !$ticketModel->getFromDB($ticketId) || !$ticketModel->canViewItem()) {
            return null;
        }

        $row = [
            'id'           => $ticketId,
            'name'         => (string) ($ticketModel->fields['name'] ?? ''),
            'content'      => (string) ($ticketModel->fields['content'] ?? ''),
            'status'       => (int) ($ticketModel->fields['status'] ?? 0),
            'date'         => (string) ($ticketModel->fields['date'] ?? ''),
            'entities_id'  => (int) ($ticketModel->fields['entities_id'] ?? 0),
            'locations_id' => (int) ($ticketModel->fields['locations_id'] ?? 0),
        ];

        $tickets = [$ticketId => $this->makeBaseTicket($row)];
        $ticketContents = [$ticketId => $row['content']];
        $this->hydrateTickets($tickets, $ticketContents);

        return $tickets[$ticketId] ?? null;
    }

    /**
     * Resolve unidade de destino para um único chamado (conteúdo + fallback formulário GLPI 11).
     *
     * @return array{units: list<string>, quantities: array<string, int|float>, mode: ?string, label: string}
     */
    public function resolveDestinationUnitForTicket(int $ticketId, string $content): array
    {
        $parsed = DestinationUnitParser::parseFromContent($content);
        if ($parsed['units'] !== []) {
            return $parsed;
        }

        $tickets = [
            $ticketId => [
                'id'                           => $ticketId,
                'unidade_destino'              => '',
                'unidades_destino'             => [],
                'unidades_destino_quantidades' => [],
            ],
        ];
        $this->addDestinationUnitsFromFormAnswers($tickets, [$ticketId]);

        return [
            'units'      => $tickets[$ticketId]['unidades_destino'],
            'quantities' => $tickets[$ticketId]['unidades_destino_quantidades'],
            'mode'       => $tickets[$ticketId]['unidades_destino_quantidades'] !== [] ? 'multiple' : 'single',
            'label'      => (string) $tickets[$ticketId]['unidade_destino'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function makeBaseTicket(array $row): array
    {
        $ticketId = (int) $row['id'];
        $status = (int) ($row['status'] ?? 0);

        return [
            'id'                           => $ticketId,
            'name'                         => (string) ($row['name'] ?? ''),
            'status'                       => $status,
            'status_name'                  => self::STATUS_NAMES[$status] ?? '—',
            'date_creation'                => (string) ($row['date'] ?? ''),
            'locations_id'                 => (int) ($row['locations_id'] ?? 0),
            'ticket_url'                   => Ticket::getFormURLWithID($ticketId, false),
            'unidade_destino'              => '',
            'unidades_destino'             => [],
            'unidades_destino_quantidades' => [],
            'completion'                   => PurchaseService::computeCompletion(null),
            'purchase'                     => self::emptyPurchaseProjection(),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $tickets
     * @param array<int, string> $ticketContents
     */
    private function hydrateTickets(array &$tickets, array $ticketContents): void
    {
        if ($tickets === []) {
            return;
        }

        $ticketIds = array_keys($tickets);
        $purchaseRows = $this->loadPurchaseRows($ticketIds);
        $purchaseIds = [];
        foreach ($purchaseRows as $pRow) {
            $pId = (int) ($pRow['id'] ?? 0);
            if ($pId > 0) {
                $purchaseIds[] = $pId;
            }
        }
        $purchaseSupplierIdsMap = $this->loadPurchaseSuppliersMap($purchaseIds);
        $optionMap = (new OptionRepository($this->db))->getNameMap();
        $nativeSuppliers = $this->loadNativeSuppliers($ticketIds);

        $locationIds = [];
        $supplierIds = [];
        $userIds = [];

        foreach ($tickets as $ticketId => $ticket) {
            if ((int) $ticket['locations_id'] > 0) {
                $locationIds[(int) $ticket['locations_id']] = (int) $ticket['locations_id'];
            }
            $pRow = $purchaseRows[$ticketId] ?? null;
            if ($pRow !== null) {
                $pId = (int) ($pRow['id'] ?? 0);
                if ((int) ($pRow['locations_id'] ?? 0) > 0) {
                    $locationIds[(int) $pRow['locations_id']] = (int) $pRow['locations_id'];
                }
                if ((int) ($pRow['suppliers_id'] ?? 0) > 0) {
                    $supplierIds[(int) $pRow['suppliers_id']] = (int) $pRow['suppliers_id'];
                }
                foreach ($purchaseSupplierIdsMap[$pId] ?? [] as $sId) {
                    $supplierIds[$sId] = $sId;
                }
                if ((int) ($pRow['approved_by_users_id'] ?? 0) > 0) {
                    $userIds[(int) $pRow['approved_by_users_id']] = (int) $pRow['approved_by_users_id'];
                }
            }
        }

        $locationNames = $this->loadLocationNames(array_values($locationIds));
        $supplierNames = $this->loadSupplierNames(array_values($supplierIds));
        $userNames = $this->loadUserNames(array_values($userIds));

        foreach ($tickets as $ticketId => &$ticket) {
            $pRow = $purchaseRows[$ticketId] ?? null;
            $pId = $pRow !== null ? (int) ($pRow['id'] ?? 0) : 0;
            $linkedSupplierIds = $pId > 0 ? ($purchaseSupplierIdsMap[$pId] ?? []) : [];
            if ($linkedSupplierIds === [] && $pRow !== null && (int) ($pRow['suppliers_id'] ?? 0) > 0) {
                $linkedSupplierIds = [(int) $pRow['suppliers_id']];
            }

            $ticket['completion'] = PurchaseService::computeCompletion($pRow, $linkedSupplierIds);

            $nativeLocationName = $locationNames[(int) $ticket['locations_id']] ?? '';
            $nativeSupplierName = $nativeSuppliers[$ticketId] ?? '';

            if ($pRow === null) {
                $projection = self::emptyPurchaseProjection();
                $projection['local_label'] = $nativeLocationName;
                $projection['fornecedor_label'] = $nativeSupplierName;
                $ticket['purchase'] = $projection;
                continue;
            }

            $locId = (int) ($pRow['locations_id'] ?? 0);
            $localLabel = ($locId > 0 && isset($locationNames[$locId]))
                ? $locationNames[$locId]
                : trim((string) ($pRow['location_custom'] ?? ''));
            if ($localLabel === '') {
                $localLabel = $nativeLocationName;
            }

            $resolvedSuppliers = [];
            foreach ($linkedSupplierIds as $sId) {
                if (isset($supplierNames[$sId]) && $supplierNames[$sId] !== '') {
                    $resolvedSuppliers[] = $supplierNames[$sId];
                }
            }
            $customSupplier = trim((string) ($pRow['supplier_custom'] ?? ''));
            if ($customSupplier !== '' && !in_array($customSupplier, $resolvedSuppliers, true)) {
                $resolvedSuppliers[] = $customSupplier;
            }
            $supplierLabel = $resolvedSuppliers !== []
                ? implode(', ', array_unique($resolvedSuppliers))
                : $nativeSupplierName;

            $approvedByOptId = (int) ($pRow['approved_by_option_id'] ?? 0);
            $approvedByLabel = $approvedByOptId > 0 ? ($optionMap[$approvedByOptId] ?? '') : '';
            if ($approvedByLabel === '') {
                $approvedByLabel = trim((string) ($pRow['approved_by_custom'] ?? ''));
            }
            if ($approvedByLabel === '') {
                $appUserId = (int) ($pRow['approved_by_users_id'] ?? 0);
                if ($appUserId > 0 && isset($userNames[$appUserId])) {
                    $approvedByLabel = $userNames[$appUserId];
                }
            }

            $paymentOpt = $optionMap[(int) ($pRow['payment_method_option_id'] ?? 0)] ?? '';
            $paymentDetails = trim((string) ($pRow['payment_method_details'] ?? ''));
            $paymentLabel = $paymentOpt;
            if ($paymentDetails !== '') {
                $paymentLabel = $paymentOpt !== '' ? ($paymentOpt . ' — ' . $paymentDetails) : $paymentDetails;
            }

            $invoiceOpt = $optionMap[(int) ($pRow['invoice_option_id'] ?? 0)] ?? '';
            $invoiceNumber = trim((string) ($pRow['invoice_number'] ?? ''));
            $invoiceLabel = $invoiceOpt;
            if ($invoiceNumber !== '') {
                $invoiceLabel = $invoiceOpt !== '' ? ($invoiceOpt . ' (' . $invoiceNumber . ')') : $invoiceNumber;
            }

            $initial = $pRow['initial_value'] !== null ? (float) $pRow['initial_value'] : null;
            $negotiated = $pRow['negotiated_value'] !== null ? (float) $pRow['negotiated_value'] : null;
            $discount = $pRow['discount_value'] !== null
                ? (float) $pRow['discount_value']
                : (($initial !== null && $negotiated !== null) ? round($initial - $negotiated, 2) : null);

            $acqEval = $optionMap[(int) ($pRow['acquisition_eval_option_id'] ?? 0)] ?? '';
            $costBenefit = $optionMap[(int) ($pRow['cost_benefit_option_id'] ?? 0)] ?? '';
            $finalResult = $optionMap[(int) ($pRow['final_result_option_id'] ?? 0)] ?? '';

            $ticket['purchase'] = [
                'has_record'               => true,
                'is_finalized'             => (int) ($pRow['is_finalized'] ?? 0) === 1,
                'item_name'                => (string) ($pRow['item_name'] ?? ''),
                'tipo_label'               => $optionMap[(int) ($pRow['type_option_id'] ?? 0)] ?? '',
                'local_label'              => $localLabel,
                'fornecedor_label'         => $supplierLabel,
                'payment_method_label'     => $paymentLabel,
                'purchase_date'            => (string) ($pRow['purchase_date'] ?? ''),
                'approval_date'            => (string) ($pRow['approval_date'] ?? ''),
                'initial_value'            => $initial,
                'negotiated_value'         => $negotiated,
                'discount_value'           => $discount,
                'approved_label'           => $optionMap[(int) ($pRow['approved_option_id'] ?? 0)] ?? '',
                'approved_by_label'        => $approvedByLabel,
                'invoice_label'            => $invoiceLabel,
                'invoice_number'           => $invoiceNumber,
                'finance_sent_label'       => $optionMap[(int) ($pRow['finance_sent_option_id'] ?? 0)] ?? '',
                'delivered_label'          => $optionMap[(int) ($pRow['delivered_option_id'] ?? 0)] ?? '',
                'acquisition_eval_label'   => $acqEval,
                'cost_benefit_label'       => $costBenefit,
                'final_result_label'       => $finalResult,
                'evaluation_summary'       => self::computeEvaluationSummary($acqEval, $costBenefit, $finalResult),
                'notes'                    => (string) ($pRow['notes'] ?? ''),
            ];
        }
        unset($ticket);

        $this->addDestinationUnits($tickets, $ticketContents);
    }

    /**
     * @return array<string, mixed>
     */
    private static function emptyPurchaseProjection(): array
    {
        return [
            'has_record'             => false,
            'is_finalized'           => false,
            'item_name'              => '',
            'tipo_label'             => '',
            'local_label'            => '',
            'fornecedor_label'       => '',
            'payment_method_label'   => '',
            'purchase_date'          => '',
            'approval_date'          => '',
            'initial_value'          => null,
            'negotiated_value'       => null,
            'discount_value'         => null,
            'approved_label'         => '',
            'approved_by_label'      => '',
            'invoice_label'          => '',
            'invoice_number'         => '',
            'finance_sent_label'     => '',
            'delivered_label'        => '',
            'acquisition_eval_label' => '',
            'cost_benefit_label'     => '',
            'final_result_label'     => '',
            'evaluation_summary'     => self::computeEvaluationSummary('', '', ''),
            'notes'                  => '',
        ];
    }

    /**
     * Consolida as 3 avaliações ISO 9001 do fornecedor para exibição e filtro no painel.
     *
     * @return array{code: string, label: string, badge: string, tooltip: string}
     */
    public static function computeEvaluationSummary(string $acq, string $cost, string $final): array
    {
        $entries = [
            'Aquisição/recebimento' => trim($acq),
            'Custo-benefício'       => trim($cost),
            'Resultado final'       => trim($final),
        ];

        $filled = array_filter($entries, static fn(string $v): bool => $v !== '');
        if ($filled === []) {
            return [
                'code'    => 'sem_avaliacao',
                'label'   => '—',
                'badge'   => '',
                'tooltip' => 'Sem avaliação registrada',
            ];
        }

        $tooltipParts = [];
        foreach ($entries as $label => $val) {
            $tooltipParts[] = $label . ': ' . ($val !== '' ? $val : '—');
        }
        $tooltip = implode(' | ', $tooltipParts);

        $hasNaoAtende = false;
        $hasParcial = false;
        $allAtende = true;

        foreach ($filled as $val) {
            $norm = Dashboard::normalize($val);
            if (str_contains($norm, 'nao atende')) {
                $hasNaoAtende = true;
                $allAtende = false;
            } elseif (str_contains($norm, 'parcial')) {
                $hasParcial = true;
                $allAtende = false;
            } elseif (str_contains($norm, 'atende')) {
                // Conforme
            } else {
                $allAtende = false;
            }
        }

        if ($hasNaoAtende) {
            return [
                'code'    => 'nao_atende',
                'label'   => 'Não atende',
                'badge'   => 'bg-red-lt',
                'tooltip' => $tooltip,
            ];
        }

        if ($hasParcial) {
            return [
                'code'    => 'parcial',
                'label'   => 'Atende parcialmente',
                'badge'   => 'bg-yellow-lt',
                'tooltip' => $tooltip,
            ];
        }

        if ($allAtende) {
            return [
                'code'    => 'atende',
                'label'   => 'Atende',
                'badge'   => 'bg-green-lt',
                'tooltip' => $tooltip,
            ];
        }

        return [
            'code'    => 'outro',
            'label'   => (string) reset($filled),
            'badge'   => 'bg-secondary-lt',
            'tooltip' => $tooltip,
        ];
    }

    /**
     * @param list<int> $purchaseIds
     * @return array<int, list<int>>
     */
    private function loadPurchaseSuppliersMap(array $purchaseIds): array
    {
        if ($purchaseIds === [] || !$this->db->tableExists(Purchase::SUPPLIERS_TABLE)) {
            return [];
        }

        $map = [];
        foreach ($this->db->request([
            'SELECT' => ['purchases_id', 'suppliers_id'],
            'FROM'   => Purchase::SUPPLIERS_TABLE,
            'WHERE'  => ['purchases_id' => $purchaseIds],
            'ORDER'  => ['id ASC'],
        ]) as $row) {
            $pId = (int) ($row['purchases_id'] ?? 0);
            $sId = (int) ($row['suppliers_id'] ?? 0);
            if ($pId > 0 && $sId > 0) {
                $map[$pId][] = $sId;
            }
        }

        return $map;
    }

    /**
     * @param list<int> $ticketIds
     * @return array<int, array<string, mixed>>
     */
    private function loadPurchaseRows(array $ticketIds): array
    {
        if ($ticketIds === [] || !$this->db->tableExists(Purchase::getTable())) {
            return [];
        }

        $map = [];
        foreach ($this->db->request([
            'SELECT' => ['*'],
            'FROM'   => Purchase::getTable(),
            'WHERE'  => ['tickets_id' => $ticketIds],
        ]) as $row) {
            $map[(int) $row['tickets_id']] = $row;
        }

        return $map;
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private function loadLocationNames(array $ids): array
    {
        if ($ids === [] || !$this->db->tableExists('glpi_locations')) {
            return [];
        }

        $map = [];
        foreach ($this->db->request([
            'SELECT' => ['id', 'name', 'completename'],
            'FROM'   => 'glpi_locations',
            'WHERE'  => ['id' => $ids],
        ]) as $row) {
            $map[(int) $row['id']] = trim((string) (($row['completename'] ?? '') ?: ($row['name'] ?? '')));
        }

        return $map;
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private function loadSupplierNames(array $ids): array
    {
        if ($ids === [] || !$this->db->tableExists('glpi_suppliers')) {
            return [];
        }

        $map = [];
        foreach ($this->db->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => 'glpi_suppliers',
            'WHERE'  => ['id' => $ids],
        ]) as $row) {
            $map[(int) $row['id']] = trim((string) ($row['name'] ?? ''));
        }

        return $map;
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private function loadUserNames(array $ids): array
    {
        if ($ids === [] || !$this->db->tableExists('glpi_users')) {
            return [];
        }

        $map = [];
        foreach ($this->db->request([
            'SELECT' => ['id', 'name', 'realname', 'firstname'],
            'FROM'   => 'glpi_users',
            'WHERE'  => ['id' => $ids],
        ]) as $row) {
            $map[(int) $row['id']] = PurchaseService::formatUserLabel($row);
        }

        return $map;
    }

    /**
     * @param list<int> $ticketIds
     * @return array<int, string>
     */
    private function loadNativeSuppliers(array $ticketIds): array
    {
        if ($ticketIds === [] || !$this->db->tableExists('glpi_suppliers_tickets') || !$this->db->tableExists('glpi_suppliers')) {
            return [];
        }

        $map = [];
        try {
            $rows = $this->db->request([
                'SELECT' => [
                    'glpi_suppliers_tickets.tickets_id',
                    'glpi_suppliers.name',
                ],
                'FROM'       => 'glpi_suppliers_tickets',
                'INNER JOIN' => [
                    'glpi_suppliers' => [
                        'ON' => [
                            'glpi_suppliers_tickets' => 'suppliers_id',
                            'glpi_suppliers'         => 'id',
                        ],
                    ],
                ],
                'WHERE' => ['glpi_suppliers_tickets.tickets_id' => $ticketIds],
            ]);

            $grouped = [];
            foreach ($rows as $row) {
                $tId = (int) ($row['tickets_id'] ?? 0);
                $name = trim((string) ($row['name'] ?? ''));
                if ($tId > 0 && $name !== '') {
                    $grouped[$tId][] = $name;
                }
            }

            foreach ($grouped as $tId => $names) {
                $map[$tId] = implode(', ', array_unique($names));
            }
        } catch (\Throwable) {
            // Ignora silenciosamente se estrutura de fornecedores diferir.
        }

        return $map;
    }

    /**
     * @param array<int, array<string, mixed>> $tickets
     * @param array<int, string> $ticketContents
     */
    private function addDestinationUnits(array &$tickets, array $ticketContents): void
    {
        $unresolvedIds = [];
        foreach ($tickets as $ticketId => &$ticket) {
            $parsed = DestinationUnitParser::parseFromContent($ticketContents[$ticketId] ?? '');
            if ($parsed['units'] !== []) {
                $ticket['unidade_destino'] = $parsed['label'];
                $ticket['unidades_destino'] = $parsed['units'];
                $ticket['unidades_destino_quantidades'] = $parsed['quantities'];
            } else {
                $unresolvedIds[] = (int) $ticketId;
            }
        }
        unset($ticket);

        if ($unresolvedIds !== []) {
            $this->addDestinationUnitsFromFormAnswers($tickets, $unresolvedIds);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $tickets
     * @param list<int> $ticketIds
     */
    private function addDestinationUnitsFromFormAnswers(array &$tickets, array $ticketIds): void
    {
        if ($ticketIds === [] || !$this->db->tableExists('glpi_forms_answerssets')) {
            return;
        }

        try {
            $ticketToAnswerSet = [];

            if (
                $this->db->tableExists('glpi_forms_destinations_answerssets_formdestinationitems')
                && $this->db->fieldExists('glpi_forms_destinations_answerssets_formdestinationitems', 'forms_answerssets_id')
            ) {
                foreach ($this->db->request([
                    'SELECT' => ['items_id', 'forms_answerssets_id'],
                    'FROM'   => 'glpi_forms_destinations_answerssets_formdestinationitems',
                    'WHERE'  => [
                        'itemtype' => 'Ticket',
                        'items_id' => $ticketIds,
                    ],
                ]) as $row) {
                    $tId = (int) ($row['items_id'] ?? 0);
                    $asId = (int) ($row['forms_answerssets_id'] ?? 0);
                    if ($tId > 0 && $asId > 0 && !isset($ticketToAnswerSet[$tId])) {
                        $ticketToAnswerSet[$tId] = $asId;
                    }
                }
            }

            $remainingIds = array_values(array_diff($ticketIds, array_keys($ticketToAnswerSet)));
            if ($remainingIds !== [] && $this->db->tableExists('glpi_items_tickets')) {
                foreach ($this->db->request([
                    'SELECT' => ['tickets_id', 'items_id'],
                    'FROM'   => 'glpi_items_tickets',
                    'WHERE'  => [
                        'itemtype'   => 'Glpi\\Form\\AnswersSet',
                        'tickets_id' => $remainingIds,
                    ],
                ]) as $row) {
                    $tId = (int) ($row['tickets_id'] ?? 0);
                    $asId = (int) ($row['items_id'] ?? 0);
                    if ($tId > 0 && $asId > 0 && !isset($ticketToAnswerSet[$tId])) {
                        $ticketToAnswerSet[$tId] = $asId;
                    }
                }
            }

            if ($ticketToAnswerSet === []) {
                return;
            }

            $answerSetIds = array_values(array_unique(array_values($ticketToAnswerSet)));
            $decodedByAnswerSet = [];
            $questionIds = [];

            foreach ($this->db->request([
                'SELECT' => ['id', 'answers'],
                'FROM'   => 'glpi_forms_answerssets',
                'WHERE'  => ['id' => $answerSetIds],
            ]) as $row) {
                $asId = (int) ($row['id'] ?? 0);
                $decoded = json_decode((string) ($row['answers'] ?? ''), true);
                if ($asId <= 0 || !is_array($decoded)) {
                    continue;
                }
                $decodedByAnswerSet[$asId] = $decoded;
                foreach ($decoded as $entry) {
                    if (is_array($entry) && isset($entry['question_id']) && is_numeric($entry['question_id'])) {
                        $qId = (int) $entry['question_id'];
                        if ($qId > 0) {
                            $questionIds[$qId] = $qId;
                        }
                    }
                }
            }

            if ($decodedByAnswerSet === []) {
                return;
            }

            $questionOptions = [];
            $questionNames = [];
            if ($questionIds !== [] && $this->db->tableExists('glpi_forms_questions')) {
                $selectCols = ['id', 'name'];
                $hasExtraData = $this->db->fieldExists('glpi_forms_questions', 'extra_data');
                if ($hasExtraData) {
                    $selectCols[] = 'extra_data';
                }
                foreach ($this->db->request([
                    'SELECT' => $selectCols,
                    'FROM'   => 'glpi_forms_questions',
                    'WHERE'  => ['id' => array_values($questionIds)],
                ]) as $qRow) {
                    $qId = (int) ($qRow['id'] ?? 0);
                    if ($qId <= 0) {
                        continue;
                    }
                    $questionNames[$qId] = trim((string) ($qRow['name'] ?? ''));
                    if ($hasExtraData && !empty($qRow['extra_data'])) {
                        $extra = json_decode((string) $qRow['extra_data'], true);
                        if (is_array($extra) && isset($extra['options']) && is_array($extra['options'])) {
                            $opts = [];
                            foreach ($extra['options'] as $optKey => $optVal) {
                                if (is_scalar($optVal)) {
                                    $opts[(string) $optKey] = (string) $optVal;
                                }
                            }
                            if ($opts !== []) {
                                $questionOptions[$qId] = $opts;
                            }
                        }
                    }
                }
            }

            foreach ($ticketToAnswerSet as $tId => $asId) {
                if (!isset($tickets[$tId], $decodedByAnswerSet[$asId])) {
                    continue;
                }
                $entries = $decodedByAnswerSet[$asId];
                foreach ($entries as &$entry) {
                    if (is_array($entry)) {
                        $qId = (int) ($entry['question_id'] ?? 0);
                        if (empty($entry['question_label']) && $qId > 0 && !empty($questionNames[$qId])) {
                            $entry['question_label'] = $questionNames[$qId];
                        }
                    }
                }
                unset($entry);

                $parsed = DestinationUnitParser::parseFromAnswers($entries, $questionOptions);
                if ($parsed['units'] !== []) {
                    $tickets[$tId]['unidade_destino'] = $parsed['label'];
                    $tickets[$tId]['unidades_destino'] = $parsed['units'];
                    $tickets[$tId]['unidades_destino_quantidades'] = $parsed['quantities'];
                }
            }
        } catch (\Throwable) {
            // Ignora silenciosamente caso a estrutura de formulários seja diferente.
        }
    }

    public static function parseTimestamp(?string $value, bool $end = false): ?int
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $raw = trim($value);
        foreach (['!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d', '!d/m/Y', '!d-m-Y', '!d/m/Y H:i:s', '!d/m/Y H:i'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $raw);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                $hasTime = str_contains($format, 'H:i');
                if (!$hasTime) {
                    $date = $end ? $date->setTime(23, 59, 59) : $date->setTime(0, 0, 0);
                }
                return $date->getTimestamp();
            }
        }
        $ts = strtotime($raw);
        return $ts !== false ? $ts : null;
    }
}
