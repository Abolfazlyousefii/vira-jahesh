<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\RetailChart;
use Modules\Core\Models\Party;
use Modules\Core\Support\WorkspaceAccess;
use Morilog\Jalali\CalendarUtils;
use Morilog\Jalali\Jalalian;
use stdClass;
use Throwable;

final class Ledger
{
    private const BOOK = 1;

    public const MAX_ROWS = 100;

    public const MAX_AMOUNT = 1_000_000_000_000;

    public const EVIDENCE_DISK = 'accounting_evidence';

    public function openYear(string $name, string $startsOn, string $endsOn): int
    {
        AccountingAccess::check('accounting-settings.manage');
        $name = $this->description($name, 'yearName', 80);
        $start = self::parseDate($startsOn, 'yearStart');
        $end = self::parseDate($endsOn, 'yearEnd');
        $this->require($end >= $start, 'yearEnd', 'پایان سال مالی باید پس از شروع آن باشد.');

        return DB::transaction(function () use ($name, $start, $end): int {
            $this->lockBook();
            $years = DB::table('accounting_years')->where('book_id', self::BOOK);
            $overlaps = (clone $years)->where('starts_on', '<=', $end)->where('ends_on', '>=', $start)->exists();
            $this->require(! $overlaps, 'yearStart', 'بازه با سال مالی دیگری هم‌پوشانی دارد.');
            if (! DB::table('accounting_accounts')->where('book_id', self::BOOK)->exists()) {
                RetailChart::install(self::BOOK);
            }

            return $years->insertGetId(['book_id' => self::BOOK, 'name' => $name, 'starts_on' => $start, 'ends_on' => $end]);
        }, 5);
    }

    public function closeYear(int $id, string $reason): void
    {
        AccountingAccess::check('accounting-settings.manage');
        $reason = $this->description($reason, 'closingReason');
        DB::transaction(function () use ($id, $reason): void {
            $this->lockBook();
            $year = $this->year($id);
            $this->require($year->closed_at === null, 'closingReason', 'این سال مالی قبلاً بسته شده است.');
            $this->require(! $this->journals($id)->where('status', 'draft')->exists(), 'closingReason', 'ابتدا تکلیف پیش‌نویس‌های این سال مالی را مشخص کنید.');
            DB::table('accounting_years')->where('id', $id)->update([
                'closed_at' => now(), 'closed_by' => auth()->id(), 'closing_reason' => $reason,
            ]);
        }, 5);
    }

    public function addAccount(int $parentId, string $code, string $name, bool $partyRequired): void
    {
        AccountingAccess::check('accounting-settings.manage');
        $code = WorkspaceAccess::digits($code);
        $name = $this->description($name, 'accountName', 100);
        $this->require((bool) preg_match('/^[0-9]{2,16}$/D', $code), 'accountCode', 'کد حساب را با ۲ تا ۱۶ رقم وارد کنید.');
        DB::transaction(function () use ($parentId, $code, $name, $partyRequired): void {
            $this->lockBook();
            $accounts = DB::table('accounting_accounts')->where('book_id', self::BOOK);
            $parent = (clone $accounts)->find($parentId);
            $this->require($parent && $parent->active && $parent->level < 3, 'accountParent', 'یک حساب گروه یا کل فعال انتخاب کنید.');
            $this->require(str_starts_with($code, $parent->code) && strlen($code) > strlen($parent->code), 'accountCode', 'کد باید با کد حساب بالادست شروع شود و از آن بلندتر باشد.');
            $this->require(! (clone $accounts)->where('code', $code)->exists(), 'accountCode', 'این کد حساب قبلاً استفاده شده است.');
            $level = $parent->level + 1;
            $accounts->insert([
                'book_id' => self::BOOK, 'parent_id' => $parent->id, 'code' => $code, 'name' => $name,
                'kind' => $parent->kind, 'level' => $level, 'party_required' => $level === 3 && $partyRequired,
            ]);
        }, 5);
    }

    public function archiveAccount(int $id): void
    {
        AccountingAccess::check('accounting-settings.manage');
        DB::transaction(function () use ($id): void {
            $this->lockBook();
            $account = DB::table('accounting_accounts')->where('book_id', self::BOOK)->find($id);
            $this->require($account && $account->level === 3, 'account', 'فقط حساب معین قابل بایگانی است.');
            $this->require(! DB::table('accounting_lines')->join('accounting_journals', 'accounting_journals.id', '=', 'accounting_lines.journal_id')
                ->where('account_id', $id)->where('status', 'draft')->exists(), 'account', 'این حساب در یک سند پیش‌نویس استفاده شده است.');
            DB::table('accounting_accounts')->where('id', $id)->update(['active' => false]);
        }, 5);
    }

    public function save(?int $id, string $token, int $version, string $date, string $description, array $rows, ?string $reference = null): stdClass
    {
        AccountingAccess::check('accounting.manage');
        $this->require(Str::isUuid($token), 'journal', 'شناسهٔ پیش‌نویس معتبر نیست.');
        $date = self::parseDate($date, 'journalDate');
        $description = $this->description($description, 'journalDescription');
        $reference = filled($reference) ? WorkspaceAccess::digits($this->description($reference, 'journalReference', 120)) : null;
        Validator::make(['rows' => $rows], [
            'rows' => 'required|array|min:1|max:'.self::MAX_ROWS,
            'rows.*' => 'array:account_id,party_id,note,debit,credit',
            'rows.*.account_id' => 'required|integer|min:1',
            'rows.*.party_id' => 'nullable|integer|min:1',
            'rows.*.note' => 'nullable|string|max:200',
        ], [], ['rows' => 'ردیف‌های سند', 'rows.*.account_id' => 'حساب معین', 'rows.*.party_id' => 'طرف‌حساب', 'rows.*.note' => 'شرح ردیف'])->validate();
        $lines = [];
        foreach (array_values($rows) as $index => $row) {
            $debit = $this->amount($row['debit'] ?? '', "rows.$index.debit");
            $credit = $this->amount($row['credit'] ?? '', "rows.$index.credit");
            $this->require(! ($debit > 0 && $credit > 0), "rows.$index.debit", 'در یک ردیف فقط یکی از دو مبلغ را وارد کنید.');
            $lines[] = [
                'account_id' => (int) $row['account_id'], 'party_id' => empty($row['party_id']) ? null : (int) $row['party_id'],
                'note' => filled($row['note'] ?? null) ? trim($row['note']) : null, 'debit' => $debit, 'credit' => $credit,
            ];
        }
        $payload = [$date, $description, $lines];
        if ($reference !== null) {
            $payload[] = $reference;
        }
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($id, $token, $version, $date, $description, $lines, $hash, $reference): stdClass {
            $this->lockBook();
            $existing = DB::table('accounting_journals')->where('request_token', $token)->first();
            if ($existing && $existing->request_hash === $hash
                && (($id === null && $existing->author_id === auth()->id()) || $existing->id === $id)) {
                return $existing;
            }
            $this->require($id === null ? $existing === null : $existing && $existing->id === $id
                && $existing->status === 'draft' && $existing->version === $version, 'journal', 'سند تغییر کرده است. آخرین نسخه را باز کنید.');
            $year = $this->yearFor($date, 'journalDate');
            $lines = $this->validateLines($lines);
            $data = ['year_id' => $year->id, 'document_date' => $date, 'description' => $description,
                'reference' => $reference, 'request_hash' => $hash, 'updated_at' => now()];
            if ($id === null) {
                $id = DB::table('accounting_journals')->insertGetId([
                    ...$data, 'request_token' => $token, 'author_id' => auth()->id(), 'created_at' => now(),
                ]);
            } else {
                DB::table('accounting_journals')->where('id', $id)->update([...$data, 'version' => $version + 1]);
                DB::table('accounting_lines')->where('journal_id', $id)->delete();
            }
            $this->insertLines($id, $lines);

            return $this->journal($id);
        }, 5);
    }

    public function discard(int $id, int $version): void
    {
        AccountingAccess::check('accounting.manage');
        DB::transaction(function () use ($id, $version): void {
            $this->lockBook();
            $document = $this->journal($id);
            $this->require($document->status === 'draft' && $document->version === $version, 'journal', 'پیش‌نویس تغییر کرده است. آخرین نسخه را باز کنید.');
            DB::table('accounting_lines')->where('journal_id', $id)->delete();
            DB::table('accounting_journals')->where('id', $id)->delete();
            $this->deleteEvidenceAfterCommit($document->evidence_path);
        }, 5);
    }

    public function setEvidence(int $id, int $version, ?string $path, ?string $name): stdClass
    {
        AccountingAccess::check('accounting.manage');

        return DB::transaction(function () use ($id, $version, $path, $name): stdClass {
            $this->lockBook();
            $document = $this->journal($id);
            $this->require($document->status === 'draft' && $document->version === $version,
                'journalEvidence', 'پیوست فقط در آخرین نسخهٔ پیش‌نویس قابل تغییر است.');
            $this->yearFor($document->document_date, 'journalEvidence');
            DB::table('accounting_journals')->where('id', $id)->update([
                'evidence_path' => $path,
                'evidence_name' => $name,
                'version' => $version + 1,
                'updated_at' => now(),
            ]);
            $this->deleteEvidenceAfterCommit($document->evidence_path);

            return $this->journal($id);
        }, 5);
    }

    public function post(int $id, int $version): stdClass
    {
        AccountingAccess::check('accounting-posting.manage');

        return DB::transaction(function () use ($id, $version): stdClass {
            $this->lockBook();
            $document = $this->journal($id);
            if ($document->status === 'posted' && $document->version === $version + 1) {
                return $document;
            }
            $this->require($document->status === 'draft' && $document->version === $version, 'journal', 'پیش‌نویس تغییر کرده است. آخرین نسخه را باز کنید.');
            $year = $this->yearFor($document->document_date, 'journal');
            $lines = DB::table('accounting_lines')->where('journal_id', $id)->get();
            $debit = $lines->sum('debit');
            $this->require($lines->count() >= 2 && $lines->every(fn ($line) => ((int) $line->debit > 0) !== ((int) $line->credit > 0))
                && $debit > 0 && $debit === $lines->sum('credit'), 'journal', 'برای ثبت قطعی، حداقل دو ردیف دارای مبلغ و جمع بدهکار و بستانکار برابر لازم است.');
            $this->validateLines($lines->map(fn (stdClass $line) => (array) $line)->all());

            return $this->finalize($document, $year);
        }, 5);
    }

    public function reverse(int $id, string $date, string $reason): stdClass
    {
        AccountingAccess::check('accounting-posting.manage');
        $date = self::parseDate($date, 'reversalDate');
        $reason = $this->description($reason, 'reversalReason', 400);

        return DB::transaction(function () use ($id, $date, $reason): stdClass {
            $this->lockBook();
            $original = $this->journal($id);
            $this->require($original->status === 'posted' && $original->reverses_id === null, 'journal', 'این سند برای ثبت معکوس معتبر نیست.');
            $description = 'معکوس سند '.$original->number.' · '.$reason;
            $existing = DB::table('accounting_journals')->where('reverses_id', $id)->first();
            if ($existing) {
                $this->require($existing->description === $description && $existing->document_date === $date, 'journal', 'برای سند قبلاً ثبت معکوس انجام شده است.');

                return $existing;
            }
            $this->require($date >= $original->document_date, 'reversalDate', 'تاریخ معکوس باید در تاریخ سند یا پس از آن باشد.');
            $year = $this->yearFor($date, 'reversalDate');
            $reversal = DB::table('accounting_journals')->insertGetId([
                'year_id' => $year->id, 'request_token' => (string) Str::uuid(), 'request_hash' => hash('sha256', $description),
                'document_date' => $date, 'description' => $description, 'reverses_id' => $id,
                'author_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $rows = DB::table('accounting_lines')->where('journal_id', $id)->orderBy('id')->get()->map(fn ($line) => [
                'account_id' => $line->account_id, 'party_id' => $line->party_id, 'party_name' => $line->party_name,
                'note' => $line->note, 'debit' => $line->credit, 'credit' => $line->debit,
            ])->all();
            $this->insertLines($reversal, $rows);

            return $this->finalize($this->journal($reversal), $year);
        }, 5);
    }

    public function trial(int $year): Collection
    {
        AccountingAccess::check();
        $this->year($year);
        $totals = DB::table('accounting_lines as l')->join('accounting_journals as j', 'l.journal_id', '=', 'j.id')
            ->where('j.year_id', $year)->where('j.status', 'posted')->groupBy('l.account_id')
            ->selectRaw('l.account_id, SUM(l.debit) AS debit, SUM(l.credit) AS credit');

        return DB::table('accounting_accounts as a')->where('a.book_id', self::BOOK)->where('a.level', 3)
            ->leftJoinSub($totals, 'totals', 'totals.account_id', '=', 'a.id')->orderBy('a.code')
            ->select('a.id', 'a.name', 'a.code', 'a.kind')
            ->selectRaw('COALESCE(totals.debit, 0) as debit, COALESCE(totals.credit, 0) as credit, COALESCE(totals.debit, 0) - COALESCE(totals.credit, 0) as balance')->get();
    }

    public function journals(int $year): Builder
    {
        AccountingAccess::check();

        return DB::table('accounting_journals')->whereIn('year_id', DB::table('accounting_years')
            ->where('book_id', self::BOOK)->where('id', $year)->select('id'));
    }

    public function journal(int $id): stdClass
    {
        AccountingAccess::check();

        $document = DB::table('accounting_journals')->whereIn('year_id', DB::table('accounting_years')->where('book_id', self::BOOK)->select('id'))->find($id);
        abort_if($document === null, 404);

        return $document;
    }

    public function lines(int $id): Collection
    {
        $this->journal($id);

        return DB::table('accounting_lines as l')->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.journal_id', $id)->orderBy('l.id')->select('l.*', 'a.code', 'a.name')->get();
    }

    private function year(int $id): stdClass
    {
        $year = DB::table('accounting_years')->where('book_id', self::BOOK)->find($id);
        abort_if($year === null, 404);

        return $year;
    }

    private function yearFor(string $date, string $errorKey): stdClass
    {
        $year = DB::table('accounting_years')->where('book_id', self::BOOK)->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->first();
        $this->require($year && $year->closed_at === null, $errorKey, 'تاریخ سند باید در یک سال مالی باز قرار بگیرد.');

        return $year;
    }

    private function lockBook(): void
    {
        DB::table('accounting_books')->where('id', self::BOOK)->lockForUpdate()->sole();
    }

    private function validateLines(array $lines): array
    {
        $accounts = DB::table('accounting_accounts')->where('book_id', self::BOOK)->where('level', 3)->where('active', true)
            ->whereIn('id', array_column($lines, 'account_id'))->get()->keyBy('id');
        $parties = Party::query()->whereIn('id', array_filter(array_column($lines, 'party_id')))->pluck('name', 'id');
        foreach ($lines as $index => &$line) {
            $account = $accounts->get($line['account_id']);
            $this->require($account !== null, "rows.$index.account_id", 'یک حساب معین فعال انتخاب کنید.');
            $party = $parties->get($line['party_id']);
            $this->require(($line['party_id'] === null && ! $account->party_required) || $party !== null, "rows.$index.party_id", 'طرف‌حساب معتبر برای این ردیف انتخاب کنید.');
            $line['party_name'] = $party;
        }
        unset($line);

        return $lines;
    }

    private function insertLines(int $id, array $lines): void
    {
        DB::table('accounting_lines')->insert(array_map(fn ($line) => ['journal_id' => $id, ...$line], $lines));
    }

    private function deleteEvidenceAfterCommit(?string $path): void
    {
        if ($path !== null) {
            DB::afterCommit(fn () => Storage::disk(self::EVIDENCE_DISK)->delete($path));
        }
    }

    private function finalize(stdClass $document, stdClass $year): stdClass
    {
        DB::table('accounting_journals')->where('id', $document->id)->update([
            'number' => $year->next_number, 'status' => 'posted', 'posted_at' => now(),
            'posted_by' => auth()->id(), 'version' => $document->version + 1, 'updated_at' => now(),
        ]);
        DB::table('accounting_years')->where('id', $year->id)->increment('next_number');

        return $this->journal($document->id);
    }

    public static function jalali(string $date): string
    {
        return Jalalian::fromDateTime($date)->format('Y/m/d');
    }

    public static function formatAmount(int|string $amount): string
    {
        return preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/', ',', (string) $amount);
    }

    public static function parseDate(string $value, string $key): string
    {
        $date = WorkspaceAccess::digits(trim($value));
        try {
            if (preg_match('/^([0-9]{4})\/([0-9]{2})\/([0-9]{2})$/D', $date, $parts)
                && CalendarUtils::checkDate((int) $parts[1], (int) $parts[2], (int) $parts[3], true)) {
                return Jalalian::fromFormat('Y/m/d', $date)->toCarbon()->toDateString();
            }
        } catch (Throwable) {
            // Invalid input is reported against the field below.
        }

        throw ValidationException::withMessages([$key => 'تاریخ شمسی معتبر را با قالب ۱۴۰۵/۰۱/۰۱ وارد کنید.']);
    }

    private function amount(mixed $value, string $key): int
    {
        $this->require(is_string($value) || is_int($value), $key, 'مبلغ را به تومان و به‌صورت عدد صحیح وارد کنید.');
        $digits = str_replace(['٬', ','], '', WorkspaceAccess::digits((string) $value));
        $this->require($digits === '' || (ctype_digit($digits) && strlen($digits) <= 13 && (int) $digits <= self::MAX_AMOUNT),
            $key, 'مبلغ را به تومان و در بازهٔ صفر تا یک تریلیون وارد کنید.');

        return (int) $digits;
    }

    private function description(string $value, string $key, int $max = 500): string
    {
        $value = trim($value);
        $this->require($value !== '' && mb_strlen($value) <= $max, $key, 'این متن را وارد کنید (حداکثر '.$max.' نویسه).');

        return $value;
    }

    private function require(bool $valid, string $key, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$key => $message]);
        }
    }
}
