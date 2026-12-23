<?php

namespace GlpiPlugin\Buyinfo;

final class Dashboard
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function query(array $query): array
    {
        $parameters = RequestParameters::fromQuery($query);
        global $DB;

        return (new TicketSearchService($DB))->search($parameters);
    }

    /**
     * @param list<array<string, mixed>> $tickets
     * @return array{count: int, pending: int, initial: float, negotiated: float, discount: float, approved: int}
     */
    public static function totals(array $tickets): array
    {
        $initial = 0.0;
        $negotiated = 0.0;
        $discount = 0.0;
        $approved = 0;
        $pending = 0;

        foreach ($tickets as $ticket) {
            $purchase = is_array($ticket['purchase'] ?? null) ? $ticket['purchase'] : [];
            if ($purchase['initial_value'] !== null) {
                $initial += (float) $purchase['initial_value'];
            }
            if ($purchase['negotiated_value'] !== null) {
                $negotiated += (float) $purchase['negotiated_value'];
            }
            if ($purchase['discount_value'] !== null) {
                $discount += (float) $purchase['discount_value'];
            }
            if (trim((string) ($purchase['approval_date'] ?? '')) !== '') {
                $approved++;
            }
            if (($ticket['completion']['code'] ?? 'empty') === 'empty') {
                $pending++;
            }
        }

        return [
            'count'      => count($tickets),
            'pending'    => $pending,
            'initial'    => round($initial, 2),
            'negotiated' => round($negotiated, 2),
            'discount'   => round($discount, 2),
            'approved'   => $approved,
        ];
    }

    public static function normalize(string $value): string
    {
        $val = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        return strtr($val, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
            'Á' => 'a', 'À' => 'a', 'Ã' => 'a', 'Â' => 'a', 'Ä' => 'a',
            'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
            'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
            'Ó' => 'o', 'Ò' => 'o', 'Õ' => 'o', 'Ô' => 'o', 'Ö' => 'o',
            'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
            'Ç' => 'c', 'Ñ' => 'n',
        ]);
    }

    /**
     * @return list<string>
     */
    public static function destinationUnits(): array
    {
        return DestinationUnitParser::availableUnits();
    }

    /**
     * @param list<array<string, mixed>> $tickets
     * @return list<string>
     */
    public static function locations(array $tickets = []): array
    {
        global $DB;
        $locations = [];

        if (isset($DB) && is_object($DB) && method_exists($DB, 'tableExists') && $DB->tableExists('glpi_locations')) {
            try {
                $where = [];
                if (method_exists($DB, 'fieldExists') && $DB->fieldExists('glpi_locations', 'is_deleted')) {
                    $where['is_deleted'] = 0;
                }
                if (function_exists('getEntitiesRestrictCriteria')) {
                    $where += getEntitiesRestrictCriteria('glpi_locations', '', '', true);
                }
                foreach ($DB->request([
                    'SELECT' => ['name', 'completename'],
                    'FROM'   => 'glpi_locations',
                    'WHERE'  => $where,
                    'ORDER'  => ['completename ASC', 'name ASC'],
                ]) as $row) {
                    $name = trim((string) (($row['completename'] ?? '') ?: ($row['name'] ?? '')));
                    if ($name !== '') {
                        $locations[$name] = $name;
                    }
                }
            } catch (\Throwable) {
                // Ignora caso não seja possível consultar localizações.
            }
        }

        foreach ($tickets as $ticket) {
            $loc = trim((string) ($ticket['purchase']['local_label'] ?? ''));
            if ($loc !== '' && $loc !== '—') {
                $locations[$loc] = $loc;
            }
        }

        natcasesort($locations);
        return array_values($locations);
    }

    public static function formatCurrency(?float $value, bool $dashWhenNull = true): string
    {
        if ($value === null) {
            return $dashWhenNull ? '—' : 'R$ 0,00';
        }
        return 'R$ ' . number_format($value, 2, ',', '.');
    }

    public static function formatDate(?string $value, bool $withTime = false): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '—';
        }
        $ts = strtotime($raw);
        return $ts === false ? $raw : date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $ts);
    }
}
