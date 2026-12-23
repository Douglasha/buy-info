<?php

namespace GlpiPlugin\Buyinfo;

final class DestinationUnitParser
{
    /** Unidades canônicas exibidas no filtro da Gestão de Compras. */
    public const UNITS = [
        'Unimed',
        'Hospital',
        'NAS Passos',
        'NAS Piumhi',
        'Laboratório',
        'Fisioterapia',
    ];

    /**
     * @return list<string>
     */
    public static function availableUnits(): array
    {
        return self::UNITS;
    }

    /**
     * Converte o texto informado no formulário ou no filtro para a unidade canônica.
     */
    public static function resolveUnitName(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || preg_match('/^[-—–]+$/u', $trimmed) === 1) {
            return null;
        }

        $cleaned = trim((string) preg_replace('/[\s\*\:\.\;\-\(\)]+$/u', '', $trimmed));
        if ($cleaned === '') {
            return null;
        }

        $candidates = [$cleaned];
        if (str_contains($cleaned, '>')) {
            $firstPart = trim(explode('>', $cleaned, 2)[0]);
            if ($firstPart !== '') {
                $candidates[] = $firstPart;
            }
        }

        foreach ($candidates as $candidate) {
            $norm = self::normalizeToken($candidate);
            if (
                $norm === ''
                || in_array($norm, ['nao informado', 'nao definida', 'nao definido', 'outro', 'outros', 'nenhum', 'nenhuma'], true)
            ) {
                continue;
            }

            if (
                str_contains($norm, 'nas passos')
                || (str_contains($norm, 'nucleo') && str_contains($norm, 'passos'))
            ) {
                return 'NAS Passos';
            }

            if (
                str_contains($norm, 'nas piumhi')
                || str_contains($norm, 'piumhi')
            ) {
                return 'NAS Piumhi';
            }

            if (str_contains($norm, 'laboratorio') || $norm === 'lab') {
                return 'Laboratório';
            }

            if (str_contains($norm, 'fisioterapia') || $norm === 'fisio') {
                return 'Fisioterapia';
            }

            if (str_contains($norm, 'hospital')) {
                return 'Hospital';
            }

            if (
                str_contains($norm, 'matriz')
                || str_contains($norm, 'sede')
                || str_contains($norm, 'unimed')
            ) {
                return 'Unimed';
            }
        }

        return null;
    }

    /**
     * Verifica se a lista de unidades do chamado corresponde ao filtro selecionado.
     *
     * @param list<string> $units
     */
    public static function matchesFilter(array $units, string $filter): bool
    {
        $trimmed = trim($filter);
        if ($trimmed === '') {
            return true;
        }

        $canonical = self::resolveUnitName($trimmed);
        if ($canonical !== null) {
            return in_array($canonical, $units, true);
        }

        $needle = self::normalizeToken($trimmed);
        foreach ($units as $unit) {
            if (str_contains(self::normalizeToken($unit), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extrai as unidades de destino (e quantidades, quando múltiplas) a partir da descrição do chamado.
     *
     * @return array{units: list<string>, quantities: array<string, int|float>, mode: ?string, label: string}
     */
    public static function parseFromContent(?string $content): array
    {
        if ($content === null || trim($content) === '') {
            return self::emptyResult();
        }

        $lines = self::extractLines($content);
        if ($lines === []) {
            return self::emptyResult();
        }

        $mode = null;
        $singleUnits = [];
        $multiQuantities = [];
        $lineCount = count($lines);

        for ($i = 0; $i < $lineCount; $i++) {
            $line = $lines[$i];

            if (preg_match('/^(?:\d+\s*[)\.\-:]\s*)?local\s+de\s+uso\s*:\s*(.*)$/iu', $line, $m) === 1) {
                $val = trim($m[1]);
                if ($val === '' && isset($lines[$i + 1]) && !self::looksLikeFieldLine($lines[$i + 1])) {
                    $val = $lines[++$i];
                }
                $detectedMode = self::detectMode($val);
                if ($detectedMode !== null) {
                    $mode = $detectedMode;
                }
                continue;
            }

            if (preg_match('/^(?:\d+\s*[)\.\-:]\s*)?unidade(?:s)?\s+de\s+destino\s*:\s*(.*)$/iu', $line, $m) === 1) {
                $val = trim($m[1]);
                if ($val === '' && isset($lines[$i + 1]) && !self::looksLikeFieldLine($lines[$i + 1])) {
                    $val = $lines[++$i];
                }
                foreach (self::resolveMultipleUnits($val) as $unit) {
                    $singleUnits[$unit] = true;
                }
                continue;
            }

            if (preg_match('/^(?:\d+\s*[)\.\-:]\s*)?(?:qtd|qtde|quantidade)(?:\.\s*|\s+)(?:de\s+|para\s+)?([^:]+?)\s*:\s*(.*)$/iu', $line, $m) === 1) {
                $unit = self::resolveUnitName($m[1]);
                if ($unit === null) {
                    continue;
                }
                $val = trim($m[2]);
                if ($val === '' && isset($lines[$i + 1]) && !self::looksLikeFieldLine($lines[$i + 1])) {
                    $val = $lines[++$i];
                }
                $qty = self::parseQuantity($val);
                if ($qty >= 1.0) {
                    $multiQuantities[$unit] = self::normalizeQuantity($qty);
                }
            }
        }

        return self::buildResult($singleUnits, $multiQuantities, $mode);
    }

    /**
     * Extrai as unidades de destino a partir do JSON de respostas nativas do GLPI 11 (glpi_forms_answerssets.answers).
     *
     * @param array<int|string, mixed> $answers
     * @param array<int, array<string, string>> $questionOptions
     * @return array{units: list<string>, quantities: array<string, int|float>, mode: ?string, label: string}
     */
    public static function parseFromAnswers(array $answers, array $questionOptions = []): array
    {
        $mode = null;
        $singleUnits = [];
        $multiQuantities = [];

        foreach ($answers as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $questionId = (int) ($entry['question_id'] ?? $entry['id'] ?? 0);
            $label = trim((string) ($entry['question_label'] ?? $entry['label'] ?? $entry['name'] ?? ''));
            if ($label === '') {
                continue;
            }

            $rawValue = null;
            foreach (['formatted_value', 'raw_value', 'answer', 'value'] as $valueKey) {
                if (array_key_exists($valueKey, $entry) && $entry[$valueKey] !== null && $entry[$valueKey] !== '') {
                    $rawValue = $entry[$valueKey];
                    break;
                }
            }
            $resolvedValues = self::resolveAnswerValues($rawValue, $questionOptions[$questionId] ?? []);
            $normLabel = self::normalizeToken($label);

            if ($normLabel === 'local de uso') {
                foreach ($resolvedValues as $val) {
                    $detectedMode = self::detectMode($val);
                    if ($detectedMode !== null) {
                        $mode = $detectedMode;
                    }
                }
                continue;
            }

            if ($normLabel === 'unidade de destino' || $normLabel === 'unidades de destino') {
                foreach ($resolvedValues as $val) {
                    foreach (self::resolveMultipleUnits($val) as $unit) {
                        $singleUnits[$unit] = true;
                    }
                }
                continue;
            }

            if (preg_match('/^(?:qtd|qtde|quantidade)(?:\.\s*|\s+)(?:de\s+|para\s+)?(.+)$/iu', $label, $m) === 1) {
                $unit = self::resolveUnitName($m[1]);
                if ($unit === null) {
                    continue;
                }
                foreach ($resolvedValues as $val) {
                    $qty = self::parseQuantity($val);
                    if ($qty >= 1.0) {
                        $multiQuantities[$unit] = self::normalizeQuantity($qty);
                    }
                }
            }
        }

        return self::buildResult($singleUnits, $multiQuantities, $mode);
    }

    /**
     * @param array<string, bool> $singleUnits
     * @param array<string, int|float> $multiQuantities
     * @return array{units: list<string>, quantities: array<string, int|float>, mode: ?string, label: string}
     */
    private static function buildResult(array $singleUnits, array $multiQuantities, ?string $mode): array
    {
        if ($mode === 'multiple' || $multiQuantities !== []) {
            $orderedUnits = [];
            $orderedQuantities = [];
            $labelParts = [];
            foreach (self::UNITS as $unit) {
                if (isset($multiQuantities[$unit])) {
                    $qty = $multiQuantities[$unit];
                    $orderedUnits[] = $unit;
                    $orderedQuantities[$unit] = $qty;
                    $labelParts[] = $unit . ' (' . self::formatQuantity($qty) . ')';
                }
            }

            if ($orderedUnits !== []) {
                return [
                    'units'      => $orderedUnits,
                    'quantities' => $orderedQuantities,
                    'mode'       => 'multiple',
                    'label'      => implode(', ', $labelParts),
                ];
            }
        }

        if ($singleUnits !== []) {
            $orderedUnits = [];
            foreach (self::UNITS as $unit) {
                if (isset($singleUnits[$unit])) {
                    $orderedUnits[] = $unit;
                }
            }

            return [
                'units'      => $orderedUnits,
                'quantities' => [],
                'mode'       => $mode ?? 'single',
                'label'      => implode(', ', $orderedUnits),
            ];
        }

        return self::emptyResult($mode);
    }

    /**
     * @return array{units: list<string>, quantities: array<string, int|float>, mode: ?string, label: string}
     */
    private static function emptyResult(?string $mode = null): array
    {
        return [
            'units'      => [],
            'quantities' => [],
            'mode'       => $mode,
            'label'      => '',
        ];
    }

    /**
     * @return list<string>
     */
    private static function extractLines(string $content): array
    {
        $text = $content;
        for ($pass = 0; $pass < 2; $pass++) {
            $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $text) {
                break;
            }
            $text = $decoded;
        }

        $text = (string) preg_replace('/<\s*br\s*\/?>/i', "\n", $text);
        $text = (string) preg_replace('/<\/\s*(?:p|div|li|tr|h[1-6]|dt|dd|section|article)\s*>/i', "\n", $text);
        $text = (string) preg_replace('/<\/\s*(?:td|th)\s*>/i', ' ', $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\xC2\xA0", ' ', $text);

        $rawLines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $lines = [];
        foreach ($rawLines as $rawLine) {
            $clean = trim((string) preg_replace('/[ \t]+/', ' ', $rawLine));
            if ($clean !== '') {
                $lines[] = $clean;
            }
        }

        return $lines;
    }

    private static function looksLikeFieldLine(string $line): bool
    {
        return preg_match('/^\d+\s*[)\.\-:]\s*/', $line) === 1 || str_contains($line, ':');
    }

    private static function detectMode(string $value): ?string
    {
        $norm = self::normalizeToken($value);
        if ($norm === '') {
            return null;
        }
        if (str_contains($norm, 'varias') || str_contains($norm, 'mais de uma') || str_contains($norm, 'multipl')) {
            return 'multiple';
        }
        if (str_contains($norm, 'uma unidade')) {
            return 'single';
        }
        return null;
    }

    /**
     * @return list<string>
     */
    private static function resolveMultipleUnits(string $raw): array
    {
        $direct = self::resolveUnitName($raw);
        if ($direct !== null) {
            return [$direct];
        }

        $units = [];
        $parts = preg_split('/[,;\/\|]+/', $raw) ?: [];
        foreach ($parts as $part) {
            $resolved = self::resolveUnitName($part);
            if ($resolved !== null && !in_array($resolved, $units, true)) {
                $units[] = $resolved;
            }
        }

        return $units;
    }

    /**
     * @param array<string, string> $optionsMap
     * @return list<string>
     */
    private static function resolveAnswerValues(mixed $rawValue, array $optionsMap): array
    {
        if ($rawValue === null) {
            return [];
        }

        if (is_array($rawValue)) {
            $values = [];
            foreach ($rawValue as $item) {
                foreach (self::resolveAnswerValues($item, $optionsMap) as $resolved) {
                    $values[] = $resolved;
                }
            }
            return $values;
        }

        if (!is_scalar($rawValue)) {
            return [];
        }

        $str = trim((string) $rawValue);
        if ($str === '') {
            return [];
        }

        if (isset($optionsMap[$str])) {
            return [trim($optionsMap[$str])];
        }

        return [$str];
    }

    private static function parseQuantity(string $raw): float
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return 0.0;
        }

        if (preg_match('/^([+-]?\d+(?:[.,]\d+)*)/', $trimmed, $m) !== 1) {
            return 0.0;
        }

        $num = $m[1];
        if (str_contains($num, ',') && str_contains($num, '.')) {
            $num = str_replace('.', '', $num);
            $num = str_replace(',', '.', $num);
        } elseif (str_contains($num, ',')) {
            $num = str_replace(',', '.', $num);
        } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $num) === 1) {
            $num = str_replace('.', '', $num);
        }

        return is_numeric($num) ? (float) $num : 0.0;
    }

    private static function normalizeQuantity(float $qty): int|float
    {
        return abs($qty - round($qty)) < 0.00001 ? (int) round($qty) : $qty;
    }

    private static function formatQuantity(int|float $qty): string
    {
        if (is_int($qty)) {
            return (string) $qty;
        }
        return rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');
    }

    private static function normalizeToken(string $value): string
    {
        $norm = Dashboard::normalize($value);
        $norm = (string) preg_replace('/[^a-z0-9]+/', ' ', $norm);
        return trim($norm);
    }
}
