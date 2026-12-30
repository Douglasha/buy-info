<?php

namespace GlpiPlugin\Buyinfo;

use RuntimeException;
use ZipArchive;

/**
 * Gerador leve e nativo de arquivos XLSX (OOXML) sem dependências externas.
 * Suporta cabeçalho estilizado, congelamento de painel, auto-filtro,
 * larguras automáticas e tipos nativos (texto, inteiro, moeda BRL).
 */
final class XlsxExporter
{
    /**
     * Gera o binário XLSX em memória a partir das colunas e linhas informadas.
     *
     * @param list<array{label: string, type: 'string'|'wrap'|'int'|'currency'|'date', min_width?: int, max_width?: int}> $columns
     * @param list<list<mixed>> $rows
     */
    public static function build(array $columns, array $rows, string $sheetTitle = 'Gestao de Compras'): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('A extensão PHP zip (ZipArchive) é necessária para exportar em XLSX.');
        }

        $tmpDir = defined('GLPI_TMP_DIR') && is_dir((string) GLPI_TMP_DIR) && is_writable((string) GLPI_TMP_DIR)
            ? (string) GLPI_TMP_DIR
            : sys_get_temp_dir();

        $tmpFile = tempnam($tmpDir, 'buyinfo_xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Não foi possível criar arquivo temporário para geração do XLSX.');
        }

        try {
            @unlink($tmpFile);
            $zip = new ZipArchive();
            if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Não foi possível inicializar o pacote XLSX.');
            }

            $safeTitle = self::sanitizeSheetTitle($sheetTitle);

            $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
            $zip->addFromString('_rels/.rels', self::rootRelsXml());
            $zip->addFromString('xl/workbook.xml', self::workbookXml($safeTitle));
            $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
            $zip->addFromString('xl/styles.xml', self::stylesXml());
            $zip->addFromString('xl/worksheets/sheet1.xml', self::worksheetXml($columns, $rows));

            $zip->close();

            $binary = file_get_contents($tmpFile);
            if ($binary === false) {
                throw new RuntimeException('Falha ao ler o arquivo XLSX gerado.');
            }

            return $binary;
        } finally {
            @unlink($tmpFile);
        }
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(string $sheetTitle): string
    {
        $escapedTitle = self::xmlEscape($sheetTitle);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="' . $escapedTitle . '" sheetId="1" r:id="rId1"/>'
            . '</sheets>'
            . '</workbook>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1">'
            . '<numFmt numFmtId="164" formatCode="&quot;R$ &quot;#,##0.00;&quot;R$ &quot;-#,##0.00;&quot;R$ &quot;0.00"/>'
            . '</numFmts>'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF00995D"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFD9E2EC"/></left>'
            . '<right style="thin"><color rgb="FFD9E2EC"/></right>'
            . '<top style="thin"><color rgb="FFD9E2EC"/></top>'
            . '<bottom style="thin"><color rgb="FFD9E2EC"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            . '</cellStyleXfs>'
            . '<cellXfs count="6">'
            // 0: Texto padrão
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
            . '<alignment vertical="center" horizontal="left"/>'
            . '</xf>'
            // 1: Cabeçalho
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            . '<alignment vertical="center" horizontal="center" wrapText="1"/>'
            . '</xf>'
            // 2: Moeda BRL
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1">'
            . '<alignment vertical="center" horizontal="right"/>'
            . '</xf>'
            // 3: Inteiro
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1">'
            . '<alignment vertical="center" horizontal="center"/>'
            . '</xf>'
            // 4: Texto com quebra de linha
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
            . '<alignment vertical="center" horizontal="left" wrapText="1"/>'
            . '</xf>'
            // 5: Data / centralizado
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
            . '<alignment vertical="center" horizontal="center"/>'
            . '</xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /**
     * @param list<array{label: string, type: 'string'|'wrap'|'int'|'currency'|'date', min_width?: int, max_width?: int}> $columns
     * @param list<list<mixed>> $rows
     */
    private static function worksheetXml(array $columns, array $rows): string
    {
        $colCount = count($columns);
        $widths = [];

        foreach ($columns as $idx => $col) {
            $minW = $col['min_width'] ?? 12;
            $widths[$idx] = max($minW, self::strLen($col['label']) + 4);
        }

        foreach ($rows as $row) {
            foreach ($columns as $idx => $col) {
                $val = $row[$idx] ?? '';
                if ($val === null || $val === '') {
                    continue;
                }
                $len = $col['type'] === 'currency'
                    ? 15
                    : self::maxLineLength((string) $val) + 3;
                $maxW = $col['max_width'] ?? 42;
                $widths[$idx] = min($maxW, max($widths[$idx], $len));
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews>'
            . '<sheetView tabSelected="1" workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            . '</sheetView>'
            . '</sheetViews>'
            . '<sheetFormatPr defaultRowHeight="20"/>';

        $xml .= '<cols>';
        foreach ($widths as $idx => $width) {
            $colNum = $idx + 1;
            $xml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . number_format((float) $width, 2, '.', '') . '" customWidth="1"/>';
        }
        $xml .= '</cols>';

        $xml .= '<sheetData>';

        // Linha 1: Cabeçalho
        $xml .= '<row r="1" ht="28" customHeight="1">';
        foreach ($columns as $idx => $col) {
            $ref = self::columnLetter($idx) . '1';
            $xml .= self::inlineStringCell($ref, $col['label'], 1);
        }
        $xml .= '</row>';

        // Linhas de dados
        $rowNum = 2;
        foreach ($rows as $row) {
            $xml .= '<row r="' . $rowNum . '">';
            foreach ($columns as $idx => $col) {
                $ref = self::columnLetter($idx) . $rowNum;
                $val = $row[$idx] ?? null;
                $type = $col['type'];

                if ($type === 'int') {
                    if ($val !== null && $val !== '' && is_numeric($val)) {
                        $xml .= '<c r="' . $ref . '" s="3"><v>' . (int) $val . '</v></c>';
                    } else {
                        $xml .= '<c r="' . $ref . '" s="3"/>';
                    }
                } elseif ($type === 'currency') {
                    if ($val !== null && $val !== '' && is_numeric($val)) {
                        $xml .= '<c r="' . $ref . '" s="2"><v>' . number_format((float) $val, 2, '.', '') . '</v></c>';
                    } else {
                        $xml .= '<c r="' . $ref . '" s="2"/>';
                    }
                } elseif ($type === 'date') {
                    $xml .= self::inlineStringCell($ref, (string) ($val ?? ''), 5);
                } elseif ($type === 'wrap') {
                    $xml .= self::inlineStringCell($ref, (string) ($val ?? ''), 4);
                } else {
                    $xml .= self::inlineStringCell($ref, (string) ($val ?? ''), 0);
                }
            }
            $xml .= '</row>';
            $rowNum++;
        }

        $xml .= '</sheetData>';

        if ($colCount > 0) {
            $lastCol = self::columnLetter($colCount - 1);
            $lastRow = max(1, $rowNum - 1);
            $xml .= '<autoFilter ref="A1:' . $lastCol . $lastRow . '"/>';
        }

        $xml .= '</worksheet>';

        return $xml;
    }

    private static function inlineStringCell(string $ref, string $value, int $styleIndex): string
    {
        $clean = self::stripInvalidXmlChars($value);
        if ($clean === '') {
            return '<c r="' . $ref . '" s="' . $styleIndex . '"/>';
        }

        return '<c r="' . $ref . '" t="inlineStr" s="' . $styleIndex . '"><is><t xml:space="preserve">'
            . self::xmlEscape($clean)
            . '</t></is></c>';
    }

    private static function columnLetter(int $zeroBasedIndex): string
    {
        $letter = '';
        $num = $zeroBasedIndex + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $num = intdiv($num - 1, 26);
        }
        return $letter;
    }

    private static function sanitizeSheetTitle(string $title): string
    {
        $clean = (string) preg_replace('/[\\\\\/\?\*\[\]\:]/', ' ', $title);
        $clean = trim($clean);
        if ($clean === '') {
            $clean = 'Gestao de Compras';
        }
        return function_exists('mb_substr') ? mb_substr($clean, 0, 31, 'UTF-8') : substr($clean, 0, 31);
    }

    private static function stripInvalidXmlChars(string $value): string
    {
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
    }

    private static function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function strLen(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private static function maxLineLength(string $value): int
    {
        $max = 0;
        foreach (preg_split('/\r\n|\r|\n/', $value) ?: [''] as $line) {
            $len = self::strLen($line);
            if ($len > $max) {
                $max = $len;
            }
        }
        return $max;
    }
}
