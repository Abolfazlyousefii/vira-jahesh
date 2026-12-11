<?php

namespace Modules\Sales\Actions;

use Illuminate\Database\Eloquent\Builder;
use Morilog\Jalali\Jalalian;
use RuntimeException;
use ZipArchive;

/** Fixed one-sheet report; untrusted text is always literal, never a formula. */
final class InvoiceArchiveWorkbook
{
    public function create(Builder $query): string
    {
        $sheet = tempnam(sys_get_temp_dir(), 'vira-sheet-');
        $path = tempnam(sys_get_temp_dir(), 'vira-xlsx-');
        $stream = null;
        $zip = new ZipArchive;
        $opened = false;
        try {
            $stream = fopen($sheet, 'wb');
            fwrite($stream, '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0" rightToLeft="1"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="3" width="23" customWidth="1"/><col min="4" max="5" width="30" customWidth="1"/><col min="6" max="14" width="24" customWidth="1"/></cols><sheetData>');
            fwrite($stream, $this->row(1, ['شماره فاکتور', 'شناسه سابق', 'تاریخ تهران', 'مشتری', 'ثبت‌کننده', 'کانال', 'وضعیت', 'مبلغ کل ـ تومان', 'دریافت اولیه ـ تومان', 'مانده ـ تومان', 'بازپرداخت مرجوعی ـ تومان', 'فروشنده زمان صدور', 'تیم زمان صدور', 'مسئول جاری']));
            $index = 1;
            foreach ($query->lazy(200) as $sale) {
                if (++$index > 1048576) {
                    abort(422, 'تعداد فاکتورها برای یک فایل اکسل زیاد است؛ فیلتر را محدود کنید.');
                }
                fwrite($stream, $this->row($index, [$sale->invoice_number, (string) $sale->id,
                    Jalalian::fromCarbon($sale->created_at->timezone('Asia/Tehran'))->format('Y/m/d H:i'),
                    $sale->customer_name, $sale->issuer?->name ?? 'کاربر حذف‌شده', $sale->channel === 'pos' ? 'صندوق' : 'مستقیم', $sale->balance_toman > 0 ? 'قطعی ـ شرایطی' : 'قطعی ـ تسویه‌شده',
                    (int) $sale->total_toman, $sale->received_toman, $sale->balance_toman, (int) ($sale->refunded_toman ?? 0), $sale->issuance_seller_name, $sale->issuance_attribution['organization_unit_name'] ?? 'ثبت نشده', $sale->assignedEmployee?->name ?? 'بدون مسئول']));
            }
            fwrite($stream, '</sheetData><autoFilter ref="A1:N'.$index.'"/><pageSetup paperSize="9" orientation="landscape"/></worksheet>');
            fclose($stream);
            $stream = null;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create invoice workbook');
            }
            $opened = true;
            foreach ($this->parts() as $name => $xml) {
                if (! $zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8"?>'.$xml)) {
                    throw new RuntimeException('Cannot write invoice workbook');
                }
            }
            if (! $zip->addFile($sheet, 'xl/worksheets/sheet1.xml') || ! $zip->close()) {
                throw new RuntimeException('Cannot finish invoice workbook');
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

    private function row(int $index, array $values): string
    {
        $xml = '<row r="'.$index.'" ht="25" customHeight="1">';
        foreach ($values as $column => $value) {
            $ref = chr(65 + $column).$index;
            // Excel has 15 digits of numeric precision; larger amounts remain exact text.
            if (is_int($value) && strlen(ltrim((string) $value, '-')) <= 15) {
                $xml .= '<c r="'.$ref.'" s="2"><v>'.$value.'</v></c>';
            } else {
                $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value);
                $xml .= '<c r="'.$ref.'" s="'.($index === 1 ? '1' : '0').'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars(mb_substr($text, 0, 32767), ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
            }
        }

        return $xml.'</row>';
    }

    private function parts(): array
    {
        return [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="فاکتورها" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Tahoma"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Tahoma"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF193548"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        ];
    }
}
