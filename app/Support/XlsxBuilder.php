<?php

namespace App\Support;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/**
 * Lightweight, zero-dependency OOXML (.xlsx) generator using PHP ZipArchive & XMLWriter.
 */
class XlsxBuilder
{
    /** @var array<int, array{name: string, headers: array<int, string>, rows: array<int, array<int, string|int|float|null>>}> */
    protected array $sheets = [];

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float|null>>  $rows
     */
    public function addSheet(string $name, array $headers, array $rows): self
    {
        $sanitizedName = preg_replace('/[\\\\\\/?*:\\[\\]]/', '', $name) ?: 'Sheet';
        $sanitizedName = mb_substr($sanitizedName, 0, 31);

        $this->sheets[] = [
            'name' => $sanitizedName,
            'headers' => array_values($headers),
            'rows' => array_values($rows),
        ];

        return $this;
    }

    public function buildToString(): string
    {
        if (empty($this->sheets)) {
            $this->addSheet('Report', ['No Data'], []);
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Unable to allocate temporary file for XLSX generation.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('Unable to open ZipArchive for XLSX generation.');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

        foreach ($this->sheets as $index => $sheet) {
            $sheetNo = $index + 1;
            $zip->addFromString("xl/worksheets/sheet{$sheetNo}.xml", $this->buildWorksheetXml($sheet));
        }

        $zip->close();
        $contents = file_get_contents($tmpFile);
        @unlink($tmpFile);

        if ($contents === false) {
            throw new RuntimeException('Failed reading generated XLSX file.');
        }

        return $contents;
    }

    protected function buildContentTypesXml(): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('Types');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/package/2006/content-types');

        $this->writeOverride($xml, '/_rels/.rels', 'application/vnd.openxmlformats-package.relationships+xml');
        $this->writeOverride($xml, '/xl/_rels/workbook.xml.rels', 'application/vnd.openxmlformats-package.relationships+xml');
        $this->writeOverride($xml, '/xl/workbook.xml', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml');
        $this->writeOverride($xml, '/xl/styles.xml', 'application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml');

        foreach ($this->sheets as $index => $_sheet) {
            $sheetNo = $index + 1;
            $this->writeOverride($xml, "/xl/worksheets/sheet{$sheetNo}.xml", 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml');
        }

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    protected function writeOverride(XMLWriter $xml, string $partName, string $contentType): void
    {
        $xml->startElement('Override');
        $xml->writeAttribute('PartName', $partName);
        $xml->writeAttribute('ContentType', $contentType);
        $xml->endElement();
    }

    protected function buildRootRelsXml(): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('Relationships');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/package/2006/relationships');
        $xml->startElement('Relationship');
        $xml->writeAttribute('Id', 'rId1');
        $xml->writeAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument');
        $xml->writeAttribute('Target', 'xl/workbook.xml');
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    protected function buildWorkbookXml(): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('workbook');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $xml->startElement('sheets');

        foreach ($this->sheets as $index => $sheet) {
            $sheetNo = $index + 1;
            $xml->startElement('sheet');
            $xml->writeAttribute('name', $sheet['name']);
            $xml->writeAttribute('sheetId', (string) $sheetNo);
            $xml->writeAttribute('r:id', "rId{$sheetNo}");
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    protected function buildWorkbookRelsXml(): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('Relationships');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/package/2006/relationships');

        foreach ($this->sheets as $index => $_sheet) {
            $sheetNo = $index + 1;
            $xml->startElement('Relationship');
            $xml->writeAttribute('Id', "rId{$sheetNo}");
            $xml->writeAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet');
            $xml->writeAttribute('Target', "worksheets/sheet{$sheetNo}.xml");
            $xml->endElement();
        }

        $styleRelId = count($this->sheets) + 1;
        $xml->startElement('Relationship');
        $xml->writeAttribute('Id', "rId{$styleRelId}");
        $xml->writeAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles');
        $xml->writeAttribute('Target', 'styles.xml');
        $xml->endElement();

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    protected function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF047857"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    /**
     * @param  array{name: string, headers: array<int, string>, rows: array<int, array<int, string|int|float|null>>}  $sheet
     */
    protected function buildWorksheetXml(array $sheet): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('worksheet');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->startElement('sheetData');

        $rowNum = 1;
        if (!empty($sheet['headers'])) {
            $xml->startElement('row');
            $xml->writeAttribute('r', (string) $rowNum);
            foreach (array_values($sheet['headers']) as $colIdx => $header) {
                $this->writeStringCell($xml, $this->colLetter($colIdx) . $rowNum, (string) $header, 1);
            }
            $xml->endElement();
            $rowNum++;
        }

        foreach ($sheet['rows'] as $row) {
            $xml->startElement('row');
            $xml->writeAttribute('r', (string) $rowNum);
            foreach (array_values($row) as $colIdx => $val) {
                $ref = $this->colLetter($colIdx) . $rowNum;
                if ($val === null) {
                    $this->writeStringCell($xml, $ref, '');
                } elseif (is_int($val) || is_float($val)) {
                    $xml->startElement('c');
                    $xml->writeAttribute('r', $ref);
                    $xml->writeAttribute('t', 'n');
                    $xml->writeElement('v', (string) $val);
                    $xml->endElement();
                } else {
                    $this->writeStringCell($xml, $ref, (string) $val);
                }
            }
            $xml->endElement();
            $rowNum++;
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    protected function writeStringCell(XMLWriter $xml, string $ref, string $value, int $styleIndex = 0): void
    {
        // Neutralize spreadsheet formula injection payloads in text cells
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $value = "'" . $value;
        }

        $xml->startElement('c');
        $xml->writeAttribute('r', $ref);
        $xml->writeAttribute('t', 'inlineStr');
        if ($styleIndex > 0) {
            $xml->writeAttribute('s', (string) $styleIndex);
        }
        $xml->startElement('is');
        $xml->startElement('t');
        if ($value !== '' && (str_starts_with($value, ' ') || str_ends_with($value, ' '))) {
            $xml->writeAttribute('xml:space', 'preserve');
        }
        $xml->text($value);
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
    }

    protected function colLetter(int $index): string
    {
        $letter = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $num = intdiv($num - 1, 26);
        }

        return $letter;
    }
}
