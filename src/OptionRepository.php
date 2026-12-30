<?php

namespace GlpiPlugin\Buyinfo;

use DBmysql;
use RuntimeException;

final class OptionRepository
{
    public const TABLE = 'glpi_plugin_buyinfo_options';

    /** @var array<string, array{label: string, description: string, purchase_column: string}> */
    public const LIST_DEFINITIONS = [
        'tipo' => [
            'label'           => 'Tipo de compra',
            'description'     => 'Classificação da solicitação (ex.: Produto, Serviço, Equipamento).',
            'purchase_column' => 'type_option_id',
        ],
        'forma_pagamento' => [
            'label'           => 'Forma de pagamento',
            'description'     => 'Meios de pagamento utilizados nas aquisições.',
            'purchase_column' => 'payment_method_option_id',
        ],
        'aprovado' => [
            'label'           => 'Aprovado',
            'description'     => 'Situação de aprovação da compra.',
            'purchase_column' => 'approved_option_id',
        ],
        'aprovado_por' => [
            'label'           => 'Aprovado por',
            'description'     => 'Alçada responsável pela aprovação da compra (regras do setor).',
            'purchase_column' => 'approved_by_option_id',
        ],
        'nota_fiscal' => [
            'label'           => 'Nota fiscal',
            'description'     => 'Situação da nota fiscal da aquisição.',
            'purchase_column' => 'invoice_option_id',
        ],
        'envio_financeiro' => [
            'label'           => 'Envio para o financeiro',
            'description'     => 'Situação do envio de documentos ao financeiro.',
            'purchase_column' => 'finance_sent_option_id',
        ],
        'entregue' => [
            'label'           => 'Entregue',
            'description'     => 'Situação de entrega do item ou serviço.',
            'purchase_column' => 'delivered_option_id',
        ],
        'avaliacao_aquisicao' => [
            'label'           => 'Avaliação aquisição/recebimento',
            'description'     => 'Avaliação do processo de compra e recebimento.',
            'purchase_column' => 'acquisition_eval_option_id',
        ],
        'custo_beneficio' => [
            'label'           => 'Custo-benefício',
            'description'     => 'Avaliação da relação custo-benefício da compra.',
            'purchase_column' => 'cost_benefit_option_id',
        ],
        'resultado_final' => [
            'label'           => 'Resultado final da aquisição',
            'description'     => 'Avaliação consolidada do resultado da compra.',
            'purchase_column' => 'final_result_option_id',
        ],
    ];

    /** @var array<string, list<string>> */
    public const DEFAULT_OPTIONS = [
        'tipo' => [
            'Produto',
            'Serviço',
            'Equipamento / TI',
            'Material de Consumo',
            'Manutenção',
            'Obra / Reforma',
            'Outro',
        ],
        'forma_pagamento' => [
            'Boleto',
            'PIX',
            'Cartão Corporativo',
            'Transferência Bancária',
            'Faturado',
            'Dinheiro',
        ],
        'aprovado' => [
            'Sim',
            'Não',
            'Em análise',
            'Pendente',
        ],
        'aprovado_por' => [
            'Diretoria',
            'Superintendente',
            'Compras',
        ],
        'nota_fiscal' => [
            'Emitida',
            'Recebida',
            'Pendente',
            'Não se aplica',
        ],
        'envio_financeiro' => [
            'Sim',
            'Não',
            'Pendente',
        ],
        'entregue' => [
            'Sim',
            'Parcial',
            'Não',
            'Em trânsito',
        ],
        'avaliacao_aquisicao' => [
            'Atende',
            'Atende parcialmente',
            'Não atende',
        ],
        'custo_beneficio' => [
            'Atende',
            'Atende parcialmente',
            'Não atende',
        ],
        'resultado_final' => [
            'Atende',
            'Atende parcialmente',
            'Não atende',
        ],
    ];

    /** Opções legadas das versões 1.0/1.1 substituídas pelo padrão ISO 9001. */
    private const LEGACY_EVAL_NAMES = [
        'otimo',
        'bom',
        'regular',
        'ruim',
        'nao avaliado',
        'atendeu plenamente',
        'atendeu parcialmente',
        'nao atendeu',
        'em avaliacao',
    ];

    public function __construct(private readonly DBmysql $db)
    {
    }

    public static function isValidListKey(string $listKey): bool
    {
        return isset(self::LIST_DEFINITIONS[$listKey]);
    }

    public function seedDefaults(): void
    {
        if (!$this->db->tableExists(self::TABLE)) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        foreach (self::DEFAULT_OPTIONS as $listKey => $names) {
            $existingCount = count($this->db->request([
                'SELECT' => ['id'],
                'FROM'   => self::TABLE,
                'WHERE'  => ['list_key' => $listKey],
                'LIMIT'  => 1,
            ]));

            if ($existingCount > 0) {
                continue;
            }

            $order = 10;
            foreach ($names as $name) {
                $this->db->insert(self::TABLE, [
                    'list_key'      => $listKey,
                    'name'          => $name,
                    'sort_order'    => $order,
                    'is_active'     => 1,
                    'date_creation' => $now,
                    'date_mod'      => $now,
                ]);
                $order += 10;
            }
        }
    }

    /**
     * Garante as opções padrão de Aprovado Por (Diretoria/Superintendente/Compras)
     * e o padrão ISO 9001 (Atende / Atende parcialmente / Não atende) nas 3 avaliações.
     */
    public function syncStandardLists(): void
    {
        if (!$this->db->tableExists(self::TABLE)) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $targetLists = ['aprovado_por', 'avaliacao_aquisicao', 'custo_beneficio', 'resultado_final'];

        foreach ($targetLists as $listKey) {
            $order = 10;
            foreach (self::DEFAULT_OPTIONS[$listKey] as $standardName) {
                $existing = $this->findByName($listKey, $standardName);
                if ($existing !== null) {
                    $this->db->update(
                        self::TABLE,
                        [
                            'name'       => $standardName,
                            'sort_order' => $order,
                            'is_active'  => 1,
                            'date_mod'   => $now,
                        ],
                        ['id' => (int) $existing['id']]
                    );
                } else {
                    $this->db->insert(self::TABLE, [
                        'list_key'      => $listKey,
                        'name'          => $standardName,
                        'sort_order'    => $order,
                        'is_active'     => 1,
                        'date_creation' => $now,
                        'date_mod'      => $now,
                    ]);
                }
                $order += 10;
            }
        }

        // Desativa (ou remove se não usada) opções legadas das 3 listas de avaliação
        foreach (['avaliacao_aquisicao', 'custo_beneficio', 'resultado_final'] as $evalList) {
            $column = self::LIST_DEFINITIONS[$evalList]['purchase_column'];
            foreach ($this->db->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => self::TABLE,
                'WHERE'  => ['list_key' => $evalList],
            ]) as $row) {
                $norm = Dashboard::normalize((string) $row['name']);
                if (!in_array($norm, self::LEGACY_EVAL_NAMES, true)) {
                    continue;
                }
                $optId = (int) $row['id'];
                $used = $this->db->tableExists(Purchase::getTable()) && count($this->db->request([
                    'SELECT' => ['id'],
                    'FROM'   => Purchase::getTable(),
                    'WHERE'  => [$column => $optId],
                    'LIMIT'  => 1,
                ])) > 0;

                if ($used) {
                    $this->db->update(
                        self::TABLE,
                        ['is_active' => 0, 'date_mod' => $now],
                        ['id' => $optId]
                    );
                } else {
                    $this->db->delete(self::TABLE, ['id' => $optId]);
                }
            }
        }
    }

    /**
     * @return array<string, list<array{id: int, list_key: string, name: string, sort_order: int, is_active: bool}>>
     */
    public function listAllGrouped(bool $onlyActive = false, array $includeIds = []): array
    {
        $grouped = [];
        foreach (array_keys(self::LIST_DEFINITIONS) as $key) {
            $grouped[$key] = [];
        }

        if (!$this->db->tableExists(self::TABLE)) {
            return $grouped;
        }

        $includeMap = [];
        foreach ($includeIds as $id) {
            $intId = (int) $id;
            if ($intId > 0) {
                $includeMap[$intId] = true;
            }
        }

        $rows = $this->db->request([
            'SELECT' => ['id', 'list_key', 'name', 'sort_order', 'is_active'],
            'FROM'   => self::TABLE,
            'ORDER'  => ['list_key ASC', 'sort_order ASC', 'name ASC'],
        ]);

        foreach ($rows as $row) {
            $listKey = (string) $row['list_key'];
            if (!isset($grouped[$listKey])) {
                continue;
            }
            $id = (int) $row['id'];
            $isActive = (int) $row['is_active'] === 1;
            if ($onlyActive && !$isActive && !isset($includeMap[$id])) {
                continue;
            }
            $grouped[$listKey][] = [
                'id'         => $id,
                'list_key'   => $listKey,
                'name'       => (string) $row['name'],
                'sort_order' => (int) $row['sort_order'],
                'is_active'  => $isActive,
            ];
        }

        return $grouped;
    }

    /**
     * Retorna mapa [id => name] de todas as opções cadastradas.
     *
     * @return array<int, string>
     */
    public function getNameMap(): array
    {
        $map = [];
        if (!$this->db->tableExists(self::TABLE)) {
            return $map;
        }

        foreach ($this->db->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => self::TABLE,
        ]) as $row) {
            $map[(int) $row['id']] = (string) $row['name'];
        }

        return $map;
    }

    /**
     * Valida se um option_id pertence à lista esperada.
     */
    public function belongsToList(int $optionId, string $listKey): bool
    {
        if ($optionId <= 0 || !self::isValidListKey($listKey)) {
            return false;
        }

        $row = $this->db->request([
            'SELECT' => ['id'],
            'FROM'   => self::TABLE,
            'WHERE'  => [
                'id'       => $optionId,
                'list_key' => $listKey,
            ],
            'LIMIT' => 1,
        ])->current();

        return is_array($row);
    }

    public function create(string $listKey, string $name, int $sortOrder = 0): int
    {
        if (!self::isValidListKey($listKey)) {
            throw new RuntimeException('Lista de opções inválida.');
        }

        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new RuntimeException('Informe o nome da opção.');
        }

        $existing = $this->findByName($listKey, $cleanName);
        if ($existing !== null) {
            throw new RuntimeException('Já existe uma opção com este nome nesta lista.');
        }

        if ($sortOrder <= 0) {
            $sortOrder = $this->nextSortOrder($listKey);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->insert(self::TABLE, [
            'list_key'      => $listKey,
            'name'          => $cleanName,
            'sort_order'    => $sortOrder,
            'is_active'     => 1,
            'date_creation' => $now,
            'date_mod'      => $now,
        ]);

        return (int) $this->db->insertId();
    }

    public function update(int $id, string $name, int $sortOrder, bool $isActive): void
    {
        $row = $this->findById($id);
        if ($row === null) {
            throw new RuntimeException('Opção não encontrada.');
        }

        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new RuntimeException('Informe o nome da opção.');
        }

        $duplicate = $this->findByName((string) $row['list_key'], $cleanName);
        if ($duplicate !== null && (int) $duplicate['id'] !== $id) {
            throw new RuntimeException('Já existe outra opção com este nome nesta lista.');
        }

        $this->db->update(
            self::TABLE,
            [
                'name'       => $cleanName,
                'sort_order' => $sortOrder,
                'is_active'  => $isActive ? 1 : 0,
                'date_mod'   => date('Y-m-d H:i:s'),
            ],
            ['id' => $id]
        );
    }

    public function toggleActive(int $id): bool
    {
        $row = $this->findById($id);
        if ($row === null) {
            throw new RuntimeException('Opção não encontrada.');
        }

        $nextState = ((int) $row['is_active'] === 1) ? 0 : 1;
        $this->db->update(
            self::TABLE,
            [
                'is_active' => $nextState,
                'date_mod'  => date('Y-m-d H:i:s'),
            ],
            ['id' => $id]
        );

        return $nextState === 1;
    }

    /**
     * Exclui a opção apenas se ela não estiver referenciada em nenhuma compra.
     */
    public function deleteIfUnused(int $id): void
    {
        $row = $this->findById($id);
        if ($row === null) {
            throw new RuntimeException('Opção não encontrada.');
        }

        $listKey = (string) $row['list_key'];
        $column = self::LIST_DEFINITIONS[$listKey]['purchase_column'] ?? null;
        if ($column !== null && $this->db->tableExists(Purchase::getTable())) {
            $used = count($this->db->request([
                'SELECT' => ['id'],
                'FROM'   => Purchase::getTable(),
                'WHERE'  => [$column => $id],
                'LIMIT'  => 1,
            ]));

            if ($used > 0) {
                throw new RuntimeException(
                    'Esta opção já está vinculada a compras registradas. Desative-a em vez de excluir.'
                );
            }
        }

        $this->db->delete(self::TABLE, ['id' => $id]);
    }

    /**
     * Localiza opção por nome (case/acento-insensitive) ou cria automaticamente.
     *
     * @return array{id: int, created: bool}
     */
    public function findOrCreateByName(string $listKey, string $name, bool $dryRun = false): array
    {
        if (!self::isValidListKey($listKey)) {
            throw new RuntimeException('Lista inválida: ' . $listKey);
        }

        $cleanName = trim($name);
        if ($cleanName === '') {
            return ['id' => 0, 'created' => false];
        }

        $existing = $this->findByName($listKey, $cleanName);
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'created' => false];
        }

        if ($dryRun) {
            return ['id' => 0, 'created' => true];
        }

        $newId = $this->create($listKey, $cleanName);
        return ['id' => $newId, 'created' => true];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = $this->db->request([
            'SELECT' => ['*'],
            'FROM'   => self::TABLE,
            'WHERE'  => ['id' => $id],
            'LIMIT'  => 1,
        ])->current();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByName(string $listKey, string $name): ?array
    {
        $needle = Dashboard::normalize($name);
        if ($needle === '') {
            return null;
        }

        foreach ($this->db->request([
            'SELECT' => ['*'],
            'FROM'   => self::TABLE,
            'WHERE'  => ['list_key' => $listKey],
        ]) as $row) {
            if (Dashboard::normalize((string) $row['name']) === $needle) {
                return $row;
            }
        }

        return null;
    }

    private function nextSortOrder(string $listKey): int
    {
        $row = $this->db->request([
            'SELECT' => ['MAX' => 'sort_order AS max_order'],
            'FROM'   => self::TABLE,
            'WHERE'  => ['list_key' => $listKey],
        ])->current();

        $max = is_array($row) ? (int) ($row['max_order'] ?? 0) : 0;
        return $max + 10;
    }
}
