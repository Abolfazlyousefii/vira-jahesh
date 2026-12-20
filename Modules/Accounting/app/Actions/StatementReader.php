<?php

namespace Modules\Accounting\Actions;

use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;

final class StatementReader
{
    private const HEADER = ['تاریخ', 'واریز', 'برداشت', 'شماره پیگیری', 'شرح'];

    private const MAX_ROWS = 500;

    /** @return list<array{date: string, amount: int, reference: string, description: string}> */
    public function read(string $text, string $unit): array
    {
        Treasury::access(true);
        if (! in_array($unit, ['toman', 'rial'], true)) {
            throw ValidationException::withMessages(['unit' => 'واحد مبلغ صورت‌حساب را از بین ریال و تومان انتخاب کنید.']);
        }
        if (strlen($text) > 512 * 1024) {
            $this->invalid('حجم صورت‌حساب نباید از ۵۱۲ کیلوبایت بیشتر باشد.');
        }
        if (! mb_check_encoding($text, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) {
            $this->invalid('رمزگذاری یا نویسه‌های فایل معتبر نیست. فایل را با رمزگذاری UTF-8 ذخیره کنید.');
        }

        $text = str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
        $lines = preg_split('/\r\n|[\n\r]/', trim($text, "\r\n"), self::MAX_ROWS + 2);
        $separator = str_contains($lines[0], "\t") ? "\t" : ',';
        $rows = [];
        $width = null;
        foreach ($lines as $offset => $line) {
            $number = $offset + 1;
            if (count($rows) >= self::MAX_ROWS) {
                $this->invalid('در هر نوبت حداکثر ۵۰۰ تراکنش وارد کنید.');
            }
            $cells = $this->cells($line, $separator, $number);
            $width ??= count($cells);
            if ($width !== count($cells)) {
                $this->invalid('تعداد ستون‌ها با سطر اول یکسان نیست.', $number);
            }
            if ($offset === 0 && $cells === array_slice(self::HEADER, 0, $width)) {
                continue;
            }
            [$date, $deposit, $withdrawal, $reference, $description] = array_pad($cells, 5, '');
            $date = WorkspaceAccess::digits($date);
            try {
                Ledger::parseDate($date, 'statement');
            } catch (ValidationException) {
                $this->invalid('تاریخ شمسی معتبر را با قالب ۱۴۰۵/۰۱/۰۱ وارد کنید.', $number);
            }
            $in = $this->amount($deposit, $unit, $number);
            $out = $this->amount($withdrawal, $unit, $number);
            if (($in > 0) === ($out > 0)) {
                $this->invalid('فقط یکی از ستون‌های واریز یا برداشت باید مبلغ مثبت داشته باشد.', $number);
            }
            $reference = WorkspaceAccess::digits($reference);
            if (mb_strlen($reference) > 100 || mb_strlen($description) > 255) {
                $this->invalid('شماره پیگیری حداکثر ۱۰۰ و شرح حداکثر ۲۵۵ نویسه باشد.', $number);
            }
            $rows[] = ['date' => $date, 'amount' => $in - $out, 'reference' => $reference, 'description' => $description];
        }
        if (! $rows) {
            $this->invalid('حداقل یک تراکنش وارد کنید.');
        }

        return $rows;
    }

    private function cells(string $line, string $separator, int $number): array
    {
        // str_getcsv tolerates a broken quotation mark. Validate each physical row first.
        $field = '(?:"(?:[^"]++|"")*+"|[^"'.$separator.']*+)';
        if (! preg_match('/\A'.$field.'(?:'.$separator.$field.'){2,4}\z/', $line)) {
            $this->invalid('هر تراکنش باید در یک سطر با ستون‌های تاریخ، واریز، برداشت و در صورت نیاز شماره پیگیری و شرح باشد. نقل‌قول‌ها را بررسی کنید.', $number);
        }

        return array_map('trim', str_getcsv($line, $separator, '"', ''));
    }

    private function amount(string $value, string $unit, int $number): int
    {
        if ($value === '') {
            return 0;
        }
        $value = WorkspaceAccess::digits($value);
        if (! preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:[,٬][0-9]{3})+)$/uD', $value)) {
            $this->invalid('مبلغ را به صورت عدد صحیح و بدون علامت وارد کنید.', $number);
        }
        $digits = ltrim(str_replace([',', '٬'], '', $value), '0');
        if ($digits === '') {
            return 0;
        }
        if ($unit === 'rial') {
            if (! str_ends_with($digits, '0')) {
                $this->invalid('مبلغ ریالی باید بدون گرد کردن به تومان تبدیل شود.', $number);
            }
            $digits = substr($digits, 0, -1);
        }
        if (strlen($digits) > strlen((string) Ledger::MAX_AMOUNT) || (int) $digits > Ledger::MAX_AMOUNT) {
            $this->invalid('مبلغ تراکنش از سقف یک تریلیون تومان بیشتر است.', $number);
        }

        return (int) $digits;
    }

    private function invalid(string $message, ?int $number = null): never
    {
        if ($number !== null) {
            $row = strtr((string) $number, ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹']);
            $message = 'سطر '.$row.' — '.$message;
        }

        throw ValidationException::withMessages(['statement' => $message]);
    }
}
