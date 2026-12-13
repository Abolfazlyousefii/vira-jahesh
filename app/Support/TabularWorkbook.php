<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/** Fixed one-sheet report; untrusted text is always literal, never a formula. */
final class TabularWorkbook
{
    public function create(string $name, array $headings, iterable $rows, string $overflowMessage, array $widths, array $notes = []): string
    {
        $sheet = tempnam(sys_get_temp_dir(), 'vira-sheet-');
        $path = tempnam(sys_get_temp_dir(), 'vira-xlsx-');
        $stream = null;
        $zip = new ZipArchive;
        $opened = false;
        try {
            $stream = fopen($sheet, 'wb');
            $header = count($notes) + 1;
            $columns = '';
            foreach ($widths as [$first, $last, $width]) {
                $columns .= '<col min="'.$first.'" max="'.$last.'" width="'.$width.'" customWidth="1"/>';
            }
            fwrite($stream, '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0" rightToLeft="1"><pane ySplit="'.$header.'" topLeftCell="A'.($header + 1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>'.$columns.'</cols><sheetData>');
            $index = 0;
            foreach ($notes as $note) {
                fwrite($stream, $this->row(++$index, [$note], false));
            }
            fwrite($stream, $this->row(++$index, $headings, true));
            foreach ($rows as $record) {
                if (++$index > 1048576) {
                    abort(422, $overflowMessage);
                }
                fwrite($stream, $this->row($index, $record, false));
            }
            $lastColumn = chr(64 + count($headings));
            fwrite($stream, '</sheetData><autoFilter ref="A'.$header.':'.$lastColumn.$index.'"/><pageSetup paperSize="9" orientation="landscape"/></worksheet>');
            fclose($stream);
            $stream = null;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create workbook');
            }
            $opened = true;
            foreach ($this->parts($name) as $part => $xml) {
                if (! $zip->addFromString($part, '<?xml version="1.0" encoding="UTF-8"?>'.$xml)) {
                    throw new RuntimeException('Cannot write workbook');
                }
            }
            if (! $zip->addFile($sheet, 'xl/worksheets/sheet1.xml') || ! $zip->close()) {
                throw new RuntimeException('Cannot finish workbook');
            }
            $opened = false;

            return $path;
        } catch (\Throwable $e) {
            if ($opened) {
                $zip->close();
            }
            if (is_file($path)) {
                unlink($path);
            }
            throw $e;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            unlink($sheet);
        }
    }

    private function row(int $index, array $values, bool $heading): string
    {
        $xml = '<row r="'.$index.'" ht="25" customHeight="1">';
        foreach ($values as $column => $value) {
            $ref = chr(65 + $column).$index;
            // Excel has 15 digits of numeric precision; larger amounts remain exact text.
            if (is_int($value) && strlen(ltrim((string) $value, '-')) <= 15) {
                $xml .= '<c r="'.$ref.'" s="2"><v>'.$value.'</v></c>';
            } else {
                $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value);
                $xml .= '<c r="'.$ref.'" s="'.($heading ? '1' : '0').'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars(mb_substr($text, 0, 32767), ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
            }
        }

        return $xml.'</row>';
    }

    private function parts(string $name): array
    {
        return [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8').'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Tahoma"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Tahoma"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF193548"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        ];
    }
}
