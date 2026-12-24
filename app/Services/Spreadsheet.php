<?php

namespace App\Services;

use DateTimeInterface;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Writes a plain one-sheet Excel file. Text stays text, so version 1.10 doesn't turn into
 * 1.1 the way it does when Excel opens a CSV.
 */
class Spreadsheet
{
    /**
     * @param  array<string, int>  $columns  Heading => width in characters.
     * @param  iterable<int, array<int, string|int|DateTimeInterface|null>>  $rows
     * @return string Where the file was written. Whoever asked for it deletes it.
     */
    public function write(string $sheet, array $columns, iterable $rows): string
    {
        $directory = storage_path('app/tmp');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $path = $directory.'/'.Str::uuid().'.xlsx';
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Could not create the Excel file.');
        }

        $header = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

        $zip->addFromString('[Content_Types].xml', $header."<Types xmlns=\"{$package}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"{$type}.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$type}.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$type}.styles+xml\"/></Types>");
        $zip->addFromString('_rels/.rels', $header."<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
        $zip->addFromString('xl/workbook.xml', $header."<workbook xmlns=\"{$main}\" xmlns:r=\"{$office}\"><sheets><sheet name=\"{$this->escape(mb_substr($sheet, 0, 31))}\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', $header."<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$office}/styles\" Target=\"styles.xml\"/></Relationships>");
        // Styles: 0 plain, 1 heading, 2 date.
        $zip->addFromString('xl/styles.xml', $header."<styleSheet xmlns=\"{$main}\"><numFmts count=\"1\"><numFmt numFmtId=\"164\" formatCode=\"d\\ mmm\\ yyyy\"/></numFmts><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"2\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill></fills><borders count=\"1\"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count=\"1\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\"/></cellStyleXfs><cellXfs count=\"3\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\"/><xf numFmtId=\"0\" fontId=\"1\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyFont=\"1\"/><xf numFmtId=\"164\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\"/></cellXfs></styleSheet>");
        $zip->addFromString('xl/worksheets/sheet1.xml', $header.$this->sheet($main, $columns, $rows));

        if (! $zip->close()) {
            throw new RuntimeException('Could not write the Excel file.');
        }

        return $path;
    }

    protected function sheet(string $namespace, array $columns, iterable $rows): string
    {
        $widths = '';

        foreach (array_values($columns) as $i => $width) {
            $number = $i + 1;
            $widths .= "<col min=\"{$number}\" max=\"{$number}\" width=\"{$width}\" customWidth=\"1\"/>";
        }

        $count = 1;
        $data = $this->row($count, array_keys($columns), 1);

        foreach ($rows as $row) {
            $data .= $this->row(++$count, array_values($row));
        }

        $last = $this->column(count($columns) - 1).$count;

        return "<worksheet xmlns=\"{$namespace}\"><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews><cols>{$widths}</cols><sheetData>{$data}</sheetData><autoFilter ref=\"A1:{$last}\"/></worksheet>";
    }

    protected function row(int $number, array $values, int $style = 0): string
    {
        $cells = '';

        foreach ($values as $i => $value) {
            $cell = $this->column($i).$number;

            $cells .= match (true) {
                $value === null, $value === '' => '',
                $value instanceof DateTimeInterface => "<c r=\"{$cell}\" s=\"2\"><v>{$this->dateNumber($value)}</v></c>",
                is_int($value) => "<c r=\"{$cell}\" s=\"{$style}\"><v>{$value}</v></c>",
                default => "<c r=\"{$cell}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">{$this->escape($value)}</t></is></c>",
            };
        }

        return "<row r=\"{$number}\">{$cells}</row>";
    }

    protected function column(int $index): string
    {
        return ($index >= 26 ? chr(64 + intdiv($index, 26)) : '').chr(65 + $index % 26);
    }

    /**
     * Excel counts days from 30 December 1899.
     */
    protected function dateNumber(DateTimeInterface $date): int
    {
        return intdiv(gmmktime(0, 0, 0, (int) $date->format('n'), (int) $date->format('j'), (int) $date->format('Y')), 86400) + 25569;
    }

    protected function escape(string $text): string
    {
        // Control characters aren't allowed in XML and would make Excel refuse the file.
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text), ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }
}
