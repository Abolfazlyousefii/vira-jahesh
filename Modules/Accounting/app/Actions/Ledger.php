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
use Modules\Accounting\Support\ChartRules;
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
                ExpenseSetup::initialCategories();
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
            $this->require(! $this->journals($id)->where('status', 'posted')->exists(), 'closingReason', 'برای سال دارای سند قطعی، ابتدا عملیات پایان سال را انجام دهید.');
            $this->require(! DB::table('accounting_vouchers')->where('year_id', $id)->whereNull('journal_id')->whereNull('cancel_reason')->exists(), 'closingReason', 'ابتدا پیش‌نویس‌های خزانه را تعیین تکلیف کنید.');
            $this->require(! PurchaseBook::hasDrafts($id), 'closingReason', 'ابتدا پیش‌نویس فاکتورهای خرید را تعیین تکلیف کنید.');
            $this->require(! SaleReturns::hasPending($id), 'closingReason', 'ابتدا سند مرجوعی‌های فروش این دوره را ثبت کنید.');
            $this->require(! PosPosting::hasPending($id), 'closingReason', 'ابتدا سند فروش‌های صندوق این دوره را ثبت کنید.');
            $this->require(! ExpenseBook::hasOpenExpenses($id), 'closingReason', 'ابتدا هزینه‌های باز سال را تعیین تکلیف کنید.');
            $this->require(! $this->journals($id)->where('status', 'draft')->exists(), 'closingReason', 'ابتدا تکلیف پیش‌نویس‌های این سال مالی را مشخص کنید.');
            DB::table('accounting_years')->where('id', $id)->update([
                'closed_at' => now(), 'closed_by' => auth()->id(), 'closing_reason' => $reason,
            ]);
        }, 5);
    }

    public function rollover(int $source, int $equity, string $digest, string $reason, bool $valuationAccepted = false): stdClass
    {
        FiscalClosing::authorize();
        $reason = $this->description($reason, 'closingReason');

        return DB::transaction(function () use ($source, $equity, $digest, $reason, $valuationAccepted): stdClass {
            $this->lockBook();
            $year = $this->year($source);
            $prior = DB::table('accounting_rollovers')->where('source_id', $source)->first();
            if ($prior) {
                $this->require(hash_equals($prior->digest, $digest) && $prior->equity_id === $equity && $prior->actor_id === auth()->id()
                    && $year->closing_reason === $reason && (! $prior->valuation_review || $valuationAccepted), 'rollover', 'این انتقال قبلاً انجام شده است. سوابق سال مالی را ببینید.');

                return $prior;
            }
            $plan = app(FiscalClosing::class)->inspect($source, $equity, true);
            $this->require(! $plan->blocks, 'rollover', collect($plan->blocks)->first() ?? '');
            $this->require(hash_equals($plan->digest, $digest), 'rollover', 'اطلاعات دفتر تغییر کرده است. پیش‌نمایش را دوباره بررسی کنید.');
            $this->require(! $plan->valuationWarning || $valuationAccepted, 'rollover', 'بررسی مغایرت بهای فروش را جداگانه تأیید کنید.');
            $record = ['source_id' => $source, 'target_id' => $plan->next->id, 'equity_id' => $equity,
                'valuation_review' => $plan->valuationWarning,
                'result' => $plan->result, 'digest' => $digest, 'actor_id' => auth()->id(), 'created_at' => now()];
            foreach ($plan->documents as $kind => $rows) {
                if (! $rows) {
                    continue;
                }
                $opening = $kind === 'opening';
                $period = $this->year($opening ? $plan->next->id : $source);
                $date = $opening ? $period->starts_on : $period->ends_on;
                $lines = array_map(fn ($row) => array_diff_key($row, ['code' => 1, 'name' => 1]), $rows);
                $this->requireBalanced($lines);
                // Recheck the account rules, but preserve the exact snapshots that were reviewed.
                $this->validateLines($lines);
                $id = DB::table('accounting_journals')->insertGetId([
                    'year_id' => $period->id, 'fiscal_kind' => $kind, 'document_date' => $date,
                    'description' => FiscalClosing::LABELS[$kind].' · '.$period->name,
                    'request_token' => (string) Str::uuid(), 'request_hash' => hash('sha256', $digest.$kind),
                    'author_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach (array_chunk($lines, 75) as $chunk) {
                    $this->insertLines($id, $chunk);
                }
                $record[$kind.'_id'] = $this->finalize($this->journal($id), $period)->id;
            }
            DB::table('accounting_years')->where('id', $source)->update([
                'closed_at' => now(), 'closed_by' => auth()->id(), 'closing_reason' => $reason,
            ]);
            $id = DB::table('accounting_rollovers')->insertGetId($record);

            return DB::table('accounting_rollovers')->find($id);
        }, 5);
    }

    private function prepare(string $date, string $description, array $rows, ?string $reference): array
    {
        $date = self::parseDate($date, 'journalDate');
        $description = $this->description($description, 'journalDescription');
        $reference = filled($reference) ? WorkspaceAccess::digits($this->description($reference, 'journalReference', 120)) : null;
        Validator::make(['rows' => $rows], [
            'rows' => 'required|array|min:1|max:'.self::MAX_ROWS,
            'rows.*' => 'array:account_id,party_id,detail_id,center_id,note,debit,credit',
            'rows.*.detail_id' => 'nullable|integer|min:1',
            'rows.*.center_id' => 'nullable|integer|min:1',
            'rows.*.account_id' => 'required|integer|min:1',
            'rows.*.party_id' => 'nullable|integer|min:1',
            'rows.*.note' => 'nullable|string|max:200',
        ], [], ['rows' => 'ردیف‌های سند', 'rows.*.account_id' => 'حساب معین', 'rows.*.party_id' => 'طرف‌حساب', 'rows.*.detail_id' => 'تفصیلی شناور', 'rows.*.center_id' => 'مرکز هزینه یا پروژه', 'rows.*.note' => 'شرح ردیف'])->validate();
        $lines = [];
        foreach (array_values($rows) as $index => $row) {
            $debit = $this->amount($row['debit'] ?? '', "rows.$index.debit");
            $credit = $this->amount($row['credit'] ?? '', "rows.$index.credit");
            $this->require(! ($debit > 0 && $credit > 0), "rows.$index.debit", 'در یک ردیف فقط یکی از دو مبلغ را وارد کنید.');
            $lines[] = [
                'account_id' => (int) $row['account_id'], 'party_id' => empty($row['party_id']) ? null : (int) $row['party_id'],
                'note' => filled($row['note'] ?? null) ? trim($row['note']) : null, 'debit' => $debit, 'credit' => $credit,
            ];
            // Preserve the request hash for existing documents without dimensions.
            foreach (['detail_id', 'center_id'] as $key) {
                if (! empty($row[$key])) {
                    $lines[$index][$key] = (int) $row[$key];
                }
            }
        }

        return [$date, $description, $lines, $reference];
    }

    public function review(string $date, string $description, array $rows, ?string $reference): array
    {
        AccountingAccess::check('accounting.manage');
        [$date, , $lines] = $this->prepare($date, $description, $rows, $reference);
        $this->yearFor($date, 'journalDate');
        $this->requireBalanced($lines);

        return $this->validateLines($lines);
    }

    private function requireBalanced(array $lines): void
    {
        $debit = array_sum(array_column($lines, 'debit'));
        $this->require(count($lines) >= 2 && collect($lines)->every(fn ($line) => ((int) $line['debit'] > 0) !== ((int) $line['credit'] > 0))
            && $debit > 0 && $debit === array_sum(array_column($lines, 'credit')), 'journal', 'برای ثبت قطعی، حداقل دو ردیف دارای مبلغ و جمع بدهکار و بستانکار برابر لازم است.');
    }

    public function save(?int $id, string $token, int $version, string $date, string $description, array $rows, ?string $reference = null): stdClass
    {
        AccountingAccess::check('accounting.manage');
        $this->require(Str::isUuid($token), 'journal', 'شناسهٔ پیش‌نویس معتبر نیست.');
        [$date, $description, $lines, $reference] = $this->prepare($date, $description, $rows, $reference);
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
            if (! in_array($document->treasury_kind, ['petty', 'expense'], true)) {
                $this->require(! DB::table('accounting_funds')->whereIn('detail_id', $lines->pluck('detail_id')->filter())->exists(), 'journal', 'برای گردش تفصیلی تنخواه از بخش هزینه‌ها و تنخواه استفاده کنید.');
            }
            $rows = $lines->map(fn (stdClass $line) => (array) $line)->all();
            $this->requireBalanced($rows);
            $this->validateLines($rows);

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
            $this->require(! in_array($original->treasury_kind, ['sale_return', 'buy_return'], true), 'journal', 'سند مرجوعی به کالا و طرف‌حساب متصل است و جداگانه معکوس نمی‌شود.');
            $this->require($original->treasury_kind !== 'cost', 'journal', 'سند بهای تمام‌شده به خروج کالا متصل است و جداگانه معکوس نمی‌شود.');
            $this->require($original->treasury_kind !== 'purchase', 'journal', 'سند خرید متصل به فاکتور جداگانه معکوس نمی‌شود.');
            $this->require($original->sale_id === null, 'journal', 'سند فروش به فاکتور متصل است و جداگانه معکوس نمی‌شود.');
            if ($original->treasury_kind === 'cheque') {
                ChequeBook::access(true, true);
                $this->require($date <= now('Asia/Tehran')->toDateString(), 'reversalDate', 'تاریخ اصلاح عملیات چک نمی‌تواند در آینده باشد.');
            } elseif (in_array($original->treasury_kind, ['expense', 'petty'], true)) {
                ExpenseSetup::access(true, true);
            } elseif ($original->treasury_kind) {
                Treasury::access(true);
            }
            $this->require($original->fiscal_kind === null, 'journal', 'سند سیستمی سال مالی را نمی‌توان جداگانه معکوس کرد.');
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
                'detail_id' => $line->detail_id, 'detail_name' => $line->detail_name, 'center_id' => $line->center_id, 'center_name' => $line->center_name,
                'note' => $line->note, 'debit' => $line->credit, 'credit' => $line->debit,
            ])->all();
            $this->insertLines($reversal, $rows);

            $document = $this->finalize($this->journal($reversal), $year);
            if ($original->treasury_kind === 'cheque') {
                app(ChequeBook::class)->reverseLast($id, $document);
            } elseif (in_array($original->treasury_kind, ['expense', 'petty'], true)) {
                app(ExpenseBook::class)->reversed($id, $document);
            } elseif ($original->treasury_kind === 'payment') {
                ExpenseSettlement::onReversal($id);
                PurchaseSettlement::releaseVoucher($id);
            } elseif ($original->treasury_kind === 'receipt') {
                CollectionSources::reverseReceipt($id, $date);
            }

            return $document;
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
        $dimensions = ChartRules::dimensions()->keyBy('id');
        foreach ($lines as $index => &$line) {
            $account = $accounts->get($line['account_id']);
            $this->require($account !== null, "rows.$index.account_id", 'یک حساب معین فعال انتخاب کنید.');
            $party = $parties->get($line['party_id']);
            $this->require(($line['party_id'] === null && ! $account->party_required) || $party !== null, "rows.$index.party_id", 'طرف‌حساب معتبر برای این ردیف انتخاب کنید.');
            $line['party_name'] = $party;
            $line = array_replace($line, ChartRules::validate(ChartRules::account($account), $line, $dimensions, $index));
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

    public function amount(mixed $value, string $key): int
    {
        $this->require(is_string($value) || is_int($value), $key, 'مبلغ را به تومان و به‌صورت عدد صحیح وارد کنید.');
        $digits = str_replace(['٬', ','], '', WorkspaceAccess::digits((string) $value));
        $this->require((string) $value === '' || (ctype_digit($digits) && strlen($digits) <= 13 && (int) $digits <= self::MAX_AMOUNT),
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
