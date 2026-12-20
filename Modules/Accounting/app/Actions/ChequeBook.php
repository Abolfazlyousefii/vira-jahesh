<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\ChartRules;
use Modules\Core\Models\Party;
use Modules\Core\Support\WorkspaceAccess;
use stdClass;

final class ChequeBook
{
    public const STATES = ['pending' => 'در انتظار تأیید', 'held' => 'نزد صندوق', 'issued' => 'تحویل‌شده', 'collecting' => 'در جریان وصول', 'cleared' => 'وصول / پاس‌شده', 'endorsed' => 'خرج‌شده', 'bounced' => 'برگشتی', 'returned' => 'مستردشده', 'cancelled' => 'لغوشده'];

    public const OPS = ['register' => 'ثبت اولیه', 'approve' => 'تأیید و تحویل', 'cancel' => 'لغو ثبت', 'deposit' => 'واگذاری به بانک', 'clear' => 'ثبت وصول', 'endorse' => 'خرج چک', 'bounce' => 'ثبت برگشت', 'return' => 'استرداد', 'retry' => 'اقدام مجدد', 'withdraw' => 'پس گرفتن از بانک', 'reclaim' => 'پس گرفتن از شخص', 'reverse' => 'اصلاح با سند معکوس'];

    public const OPEN = ['held', 'issued', 'collecting', 'endorsed'];

    public const KINDS = ['in' => 'دریافتی', 'out' => 'پرداختی'];

    private const SNAPSHOT = ['state', 'account_id', 'recipient_id', 'verified'];

    public function __construct(private Ledger $ledger) {}

    public static function access(bool $write = false, bool $post = false): void
    {
        AccountingAccess::check('accounting-cheques.view');
        if ($write || $post) {
            AccountingAccess::check('accounting-cheques.manage');
            AccountingAccess::check('accounting.manage');
        }
        if ($post) {
            AccountingAccess::check('accounting-posting.manage');
        }
    }

    public static function number(int $id): string
    {
        return 'CH-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public static function allowed(object $ch): array
    {
        if ($ch->state === 'pending') {
            return ['approve', 'cancel'];
        }
        if ($ch->purpose === 'guarantee') {
            return in_array($ch->state, ['held', 'issued'], true) ? ['return'] : [];
        }

        return match ($ch->state) {
            'held' => ['deposit', 'clear', 'endorse', 'return'],
            'issued' => ['clear', 'bounce', 'return'],
            'collecting' => ['clear', 'bounce', 'withdraw'],
            'endorsed' => ['clear', 'bounce', 'reclaim'],
            'bounced' => ['retry', 'return'],
            default => [],
        };
    }

    public static function needsBank(object $ch, string $op): bool
    {
        return $op === 'deposit' || ($op === 'retry' && $ch->kind === 'in') || ($op === 'clear' && $ch->state === 'held');
    }

    public static function banks(): Collection
    {
        self::access();

        return ChartRules::dimensions()->filter(fn ($d) => $d['type'] === 'detail' && in_array('bank', $d['groups'], true))->keyBy('id');
    }

    public function people(string $term = '', ?int $id = null): Collection
    {
        self::access(true);
        $term = trim(mb_substr(str_replace(['%', '_'], '', $term), 0, 80));
        $code = preg_replace('/^P-/i', '', WorkspaceAccess::digits($term));

        return Party::query()->leftJoin('party_profiles as pp', 'pp.party_id', '=', 'parties.id')->whereNull('pp.archived_at')
            ->select('parties.id', 'parties.name')->when($id !== null, fn ($q) => $q->where('parties.id', $id))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('parties.name', 'like', '%'.$term.'%')
                ->when(ctype_digit($code) && strlen($code) <= 16, fn ($q) => $q->orWhere('parties.id', (int) $code))))
            ->orderBy('parties.name')->limit(20)->get();
    }

    public function query(): Builder
    {
        self::access();

        return DB::table('accounting_cheques as c')->where('c.book_id', 1)
            ->leftJoin('accounting_dimensions as d', 'd.id', '=', 'c.account_id')->leftJoin('parties as p', 'p.id', '=', 'c.recipient_id')
            ->select(['c.id', 'c.kind', 'c.purpose', 'c.party_id', 'c.party_name', 'c.issuer', 'c.serial', 'c.series', 'c.bank', 'c.branch', 'c.location',
                'c.format', 'c.sayad_last', 'c.verified', 'c.issued', 'c.due', 'c.amount', 'c.state', 'c.account_id', 'c.recipient_id', 'c.last_date', 'c.version',
                'd.name as account_name', 'p.name as recipient_name']);
    }

    public function find(int $id): stdClass
    {
        $ch = $this->query()->where('c.id', $id)->first();
        abort_unless($ch, 404);

        return $ch;
    }

    public function history(int $id): Collection
    {
        $this->find($id);

        return DB::table('accounting_cheque_events as e')->join('users as u', 'u.id', '=', 'e.user_id')->leftJoin('accounting_journals as j', 'j.id', '=', 'e.journal_id')
            ->where('e.cheque_id', $id)->orderByDesc('e.id')->get(['e.id', 'e.operation', 'e.date', 'e.state', 'e.holder', 'e.note', 'e.reference', 'e.created_at', 'u.name', 'e.journal_id', 'j.number']);
    }

    public function reveal(int $id): string
    {
        self::access(true);
        $ch = $this->find($id);
        abort_unless($ch->format === 'sayad', 404);
        DB::table('accounting_cheque_access')->insert(['cheque_id' => $id, 'user_id' => auth()->id(), 'created_at' => now()]);

        return Crypt::decryptString(DB::table('accounting_cheques')->where('id', $id)->value('sayad_secret'));
    }

    private function ensure(bool $success, string $message): void
    {
        if (! $success) {
            throw ValidationException::withMessages(['cheque' => $message]);
        }
    }

    private function hash(array $data): string
    {
        return hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function replay(string $token, string $fingerprint): ?stdClass
    {
        $this->ensure(Str::isUuid($token), 'شناسهٔ درخواست معتبر نیست.');
        $old = DB::table('accounting_cheque_events')->where('token', $token)->first();
        if (! $old) {
            return null;
        }
        $this->ensure($old->user_id === auth()->id() && hash_equals($old->fingerprint, $fingerprint), 'این درخواست با مشخصات دیگری ثبت شده است.');

        return $this->find($old->cheque_id);
    }

    private function event(object $ch, string $op, string $token, string $fingerprint, string $holder, ?string $note, ?string $reference, ?int $journalId, ?array $prior): void
    {
        ExpenseSettlement::onCheque($ch);
        PurchaseSettlement::syncCheque($ch);
        CollectionSources::syncCheque($ch);
        DB::table('accounting_cheque_events')->insert(['cheque_id' => $ch->id, 'operation' => $op, 'user_id' => auth()->id(), 'state' => $ch->state,
            'date' => $ch->last_date, 'token' => $token, 'fingerprint' => $fingerprint, 'holder' => $holder, 'note' => $note, 'reference' => $reference, 'journal_id' => $journalId,
            'prior' => $prior ? json_encode($prior, JSON_THROW_ON_ERROR) : null, 'created_at' => now()]);
    }

    public function registration(array $input): array
    {
        self::access(true);
        $data = Validator::make($input, [
            'kind' => 'required|in:in,out', 'purpose' => 'required|in:trade,guarantee', 'party' => 'required|integer|min:1', 'issuer' => 'required|string|max:150',
            'bank' => 'required|string|max:100', 'branch' => 'required|string|max:100', 'series' => 'required|string|max:16', 'serial' => 'required|string|max:20',
            'format' => 'required|in:sayad,classic', 'sayad' => 'nullable|string|max:16', 'date' => 'required|string|max:10', 'issued' => 'required|string|max:10', 'due' => 'required|string|max:10',
            'location' => 'required|string|max:120', 'account' => 'nullable|integer|min:1', 'note' => 'nullable|string|max:400', 'amount' => 'required',
        ], [], ['kind' => 'جهت چک', 'purpose' => 'کاربرد', 'party' => 'طرف‌حساب', 'issuer' => 'صادرکننده', 'bank' => 'بانک', 'branch' => 'شعبه', 'series' => 'سری', 'serial' => 'شماره چک',
            'format' => 'نوع برگه', 'sayad' => 'شناسهٔ صیاد', 'date' => 'تاریخ ثبت', 'issued' => 'تاریخ صدور', 'due' => 'سررسید', 'location' => 'محل نگهداری', 'account' => 'حساب بانکی', 'note' => 'شرح', 'amount' => 'مبلغ'])->validate();
        $amount = $this->ledger->amount($data['amount'], 'amount');
        $this->ensure($amount > 0 && (bool) preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:[,٬][0-9]{3})+)$/uD', WorkspaceAccess::digits((string) $data['amount'])), 'مبلغ را به تومان و به صورت عدد صحیح مثبت وارد کنید.');
        foreach (['date', 'issued', 'due'] as $name) {
            $data[$name] = Ledger::parseDate($data[$name], $name);
        }
        $this->ensure($data['issued'] <= $data['due'] && $data['issued'] <= $data['date'], 'تاریخ صدور نباید بعد از سررسید یا ثبت باشد.');
        $this->ensure($data['date'] <= now('Asia/Tehran')->toDateString(), 'تاریخ ثبت نمی‌تواند در آینده باشد.');
        $data['serial'] = WorkspaceAccess::digits(trim($data['serial']));
        $data['series'] = WorkspaceAccess::digits(trim($data['series']));
        $this->ensure(ctype_digit($data['serial']), 'شماره چک را فقط با رقم وارد کنید.');
        $sayad = $data['format'] === 'sayad' ? WorkspaceAccess::digits($data['sayad'] ?? '') : null;
        $this->ensure($sayad === null || preg_match('/^\d{16}$/D', $sayad) === 1, 'شناسهٔ صیاد باید ۱۶ رقم باشد.');

        return compact('data', 'amount', 'sayad');
    }

    public function checkNewSayad(string $sayad): void
    {
        self::access(true);
        $this->ensure(! DB::table('accounting_cheques')->where('identity_hash', $this->hash(['sayad', $sayad]))->exists(), 'این چک قبلاً ثبت شده است. پروندهٔ قبلی را باز کنید.');
    }

    public function register(array $input, string $token): stdClass
    {
        ['data' => $data, 'amount' => $amount,'sayad' => $sayad] = $this->registration($input);

        return DB::transaction(function () use ($data, $amount, $token, $sayad) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $fingerprint = $this->hash(['register', $data]);
            if ($old = $this->replay($token, $fingerprint)) {
                return $old;
            }
            $party = $this->people('', (int) $data['party'])->first();
            $this->ensure((bool) $party, 'طرف‌حساب فعال را انتخاب کنید.');
            $account = $data['kind'] === 'out' ? (int) ($data['account'] ?? 0) : null;
            $this->ensure($account === null || self::banks()->has($account), 'برای چک پرداختی حساب بانکی معتبر انتخاب کنید.');
            $identity = $this->hash($sayad !== null ? ['sayad', $sayad] : ['classic', trim($data['bank']), trim($data['branch']), $data['series'], $data['serial'], $account ?? trim($data['issuer'])]);
            $this->ensure(! DB::table('accounting_cheques')->where('identity_hash', $identity)->exists(), 'این چک قبلاً ثبت شده است. پروندهٔ قبلی را باز کنید.');
            $id = DB::table('accounting_cheques')->insertGetId([
                'book_id' => 1, 'kind' => $data['kind'], 'purpose' => $data['purpose'], 'party_id' => $party->id, 'party_name' => $party->name,
                'issuer' => trim($data['issuer']), 'bank' => trim($data['bank']), 'branch' => trim($data['branch']), 'serial' => $data['serial'], 'series' => $data['series'],
                'location' => trim($data['location']), 'format' => $data['format'], 'identity_hash' => $identity, 'sayad_secret' => $sayad !== null ? Crypt::encryptString($sayad) : null,
                'sayad_last' => $sayad !== null ? substr($sayad, -4) : null, 'issued' => $data['issued'], 'due' => $data['due'], 'amount' => $amount,
                'account_id' => $account, 'state' => 'pending', 'last_date' => $data['date'], 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ch = $this->find($id);
            $this->event($ch, 'register', $token, $fingerprint, $ch->location, $data['note'] ?? null, null, null, null);

            return $ch;
        }, 5);
    }

    public function plan(int $id, int $version, string $op, array $input): stdClass
    {
        self::access(true, $op !== 'cancel');
        $ch = $this->find($id);
        $this->ensure($ch->version === $version && in_array($op, self::allowed($ch), true), 'وضعیت چک تغییر کرده یا این عملیات مجاز نیست. پرونده را دوباره باز کنید.');
        $data = Validator::make($input, [
            'date' => 'required|string|max:10', 'note' => 'nullable|string|max:400', 'reference' => 'nullable|string|max:100',
            'recipient' => 'nullable|integer|min:1', 'account' => 'nullable|integer|min:1', 'verified' => 'nullable|boolean',
        ], [], ['date' => 'تاریخ رویداد', 'note' => 'توضیحات', 'reference' => 'مرجع پیگیری', 'recipient' => 'گیرنده', 'account' => 'حساب بانکی', 'verified' => 'تأیید صیاد'])->validate();
        $date = Ledger::parseDate($data['date'], 'date');
        $this->ensure($date >= $ch->last_date && $date <= now('Asia/Tehran')->toDateString(), 'تاریخ عملیات باید از آخرین رویداد تا امروز باشد.');
        $this->ensure(! in_array($op, ['clear', 'bounce'], true) || $date >= $ch->due, 'پیش از سررسید امکان ثبت نتیجهٔ بانک وجود ندارد.');
        $note = trim($data['note'] ?? '');
        $reference = trim($data['reference'] ?? '');
        $this->ensure($op === 'cancel' || $reference !== '', 'شماره یا مرجع مدرک عملیات را وارد کنید.');
        $this->ensure(! in_array($op, ['cancel', 'bounce', 'return', 'withdraw', 'reclaim'], true) || $note !== '', 'علت این عملیات را بنویسید.');
        $in = $ch->kind === 'in';
        $this->ensure($op !== 'approve' || $ch->format === 'classic' || ! empty($data['verified']), 'ابتدا ثبت و تأیید چک در صیاد را مستقلاً بررسی کنید.');
        $next = match ($op) {
            'approve' => $in ? 'held' : 'issued', 'cancel' => 'cancelled','deposit' => 'collecting','clear' => 'cleared','bounce' => 'bounced',
            'retry' => $in ? 'collecting' : 'issued','endorse' => 'endorsed','return' => 'returned','withdraw','reclaim' => 'held',
        };
        $account = $in ? null : $ch->account_id;
        $recipient = null;
        if (self::needsBank($ch, $op)) {
            $account = (int) ($data['account'] ?? 0);
            $this->ensure(self::banks()->has($account), 'حساب بانکی را از فهرست انتخاب کنید.');
        } elseif ($ch->state === 'collecting' && $op === 'clear') {
            $account = $ch->account_id;
        }
        if ($op === 'endorse') {
            $recipient = (int) ($data['recipient'] ?? 0);
            $this->ensure($recipient !== $ch->party_id && $this->people('', $recipient)->isNotEmpty(), 'یک گیرندهٔ فعال و متفاوت از طرف‌حساب اولیه انتخاب کنید.');
        } elseif ($ch->state === 'endorsed' && $op === 'clear') {
            $recipient = $ch->recipient_id;
        }
        $party = $ch->party_id;
        $bank = $account ? self::banks()->get($account) : null;
        $recipientName = $recipient ? Party::query()->whereKey($recipient)->value('name') : null;
        $holder = match ($next) {
            'held','cancelled' => $ch->location,
            'issued' => $ch->party_name,
            'collecting' => $bank['name'],
            'endorsed' => $recipientName,
            'bounced','returned' => $in ? ($next === 'returned' ? $ch->party_name : $ch->location) : ($next === 'returned' ? $ch->location : $ch->party_name),
            'cleared' => $recipientName ?? $bank['name'] ?? 'تسویه',
        };
        $change = ['state' => $next, 'account_id' => $account, 'recipient_id' => $recipient, 'last_date' => $date, 'version' => $version + 1,
            'verified' => $ch->verified || ($op === 'approve' && $ch->format === 'sayad')];
        if ($op === 'cancel') {
            $change['identity_hash'] = null;
        }
        $caption = self::OPS[$op].' · چک '.self::number($id).' · '.$ch->party_name;
        $jalali = Ledger::jalali($date);
        $rows = $lines = [];
        // Each pair identifies the debit and credit. Documentary events have no book effect.
        $pair = $ch->purpose === 'guarantee' ? [] : match ($op) {
            'approve' => $in ? ['1202', '1201'] : ['2101', '2102'],
            'deposit' => ['1204', '1202'],
            'withdraw' => ['1202', '1204'],
            'endorse' => ['2101', '1202'],
            'reclaim' => ['1202', '2101'],
            'retry' => $in ? ['1204', '1201'] : ['2101', '2102'],
            'clear' => match ($ch->state) {
                'issued' => ['2102', 'bank'],'held' => ['bank', '1202'],'collecting' => ['bank', '1204'],'endorsed' => [],
            },
            'bounce' => match ($ch->state) {
                'issued' => ['2102', '2101'],'collecting' => ['1201', '1204'],'endorsed' => ['1201', '2101'],
            },
            'return' => match ($ch->state) {
                'issued' => ['2102', '2101'],'held' => ['1201', '1202'],'bounced' => [],
            },
            'cancel' => [],
        };
        $rule = null;
        if ($pair) {
            if ($op === 'clear') {
                $rule = app(PostingRules::class)->resolve($in ? 'clear_in' : 'clear_out');
                $caption = $rule->prefix.$caption;
            }
            $defaults = $rule?->codes ?? json_decode(DB::table('accounting_books')->where('id', 1)->value('account_defaults') ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $this->ensure((! in_array('1201', $pair, true) || ($defaults['customer'] ?? '1201') === '1201') && (! in_array('2101', $pair, true) || ($defaults['supplier'] ?? '2101') === '2101'), 'تنظیمات حساب تجاری با گردش اشخاص سازگار نیست.');
            $names = [];
            foreach ($pair as $i => $role) {
                $isBank = $role === 'bank';
                $code = $isBank ? ($defaults['bank'] ?? '1102') : $role;
                $leaf = DB::table('accounting_accounts')->where('book_id', 1)->where('code', $code)->where('active', true)->where('level', 3)->first();
                $this->ensure($leaf && $leaf->kind === (str_starts_with($role, '21') ? 'liability' : 'asset') && ($code !== '1204' || $leaf->name === 'اسناد در جریان وصول'), 'معین فعال و سازگار برای عملیات چک پیدا نشد. کدینگ را بررسی کنید.');
                if ($isBank) {
                    $this->ensure($bank && in_array('bank', ChartRules::account($leaf)['groups'], true), 'حساب بانکی با کدینگ سازگار نیست.');
                }
                $side = $in && $role === '2101' ? ($recipient ?? $ch->recipient_id) : $party;
                $rows[] = ['account_id' => $leaf->id, $isBank ? 'detail_id' : 'party_id' => $isBank ? $account : $side, $i === 0 ? 'debit' : 'credit' => $ch->amount];
                $names[] = $leaf->code.' · '.$leaf->name;
            }
            $lines = $this->ledger->review($jalali, $caption, $rows, self::number($id));
            foreach ($lines as $k => &$line) {
                $line['name'] = $names[$k];
            }
            unset($line);
        }
        $digest = $this->hash([$rule?->id, $id, $version, $op, $change, $holder, $note, $reference, $lines]);

        return (object) compact('rule', 'ch', 'change', 'holder', 'date', 'note', 'reference', 'lines', 'rows', 'caption', 'jalali', 'digest');
    }

    public function commit(int $id, int $version, string $op, array $input, string $token, string $digest): stdClass
    {
        self::access(true, $op !== 'cancel');

        return DB::transaction(function () use ($id, $version, $op, $input, $token, $digest) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $fingerprint = $this->hash([$id, $version, $op, $input, $digest]);
            if ($old = $this->replay($token, $fingerprint)) {
                return $old;
            }
            $plan = $this->plan($id, $version, $op, $input);
            $this->ensure(hash_equals($plan->digest, $digest), 'اطلاعات عملیات تغییر کرد. پیش‌نمایش را دوباره بررسی کنید.');
            $journalId = null;
            if ($plan->rows) {
                $draft = $this->ledger->save(null, (string) Str::uuid(), 0, $plan->jalali, $plan->caption, $plan->rows, self::number($id));
                DB::table('accounting_journals')->where('id', $draft->id)->update(['treasury_kind' => 'cheque', 'rule_version_id' => $plan->rule?->id]);
                $journalId = $this->ledger->post($draft->id, $draft->version)->id;
            }
            DB::table('accounting_cheques')->where('id', $id)->update($plan->change + ['updated_at' => now()]);
            $current = $this->find($id);
            $this->event($current, $op, $token, $fingerprint, $plan->holder, $plan->note, $plan->reference, $journalId, array_intersect_key((array) $plan->ch, array_flip(self::SNAPSHOT)));

            return $current;
        }, 5);
    }

    // Invoked only inside the book lock after Ledger has created the linked reversal.
    public function reverseLast(int $journalId, object $reversal): void
    {
        self::access(true, true);
        $this->ensure(DB::transactionLevel() > 0 && DB::table('accounting_journals')->where('id', $reversal->id)->where('status', 'posted')->where('reverses_id', $journalId)->exists(), 'سند معکوس معتبر نیست.');
        $event = DB::table('accounting_cheque_events')->where('journal_id', $journalId)->first();
        $this->ensure($event && DB::table('accounting_cheque_events')->where('cheque_id', $event->cheque_id)->max('id') === $event->id, 'فقط آخرین عملیات مالی چک را می‌توان معکوس کرد.');
        $prior = json_decode($event->prior, true, flags: JSON_THROW_ON_ERROR);
        $ch = $this->find($event->cheque_id);
        $holder = DB::table('accounting_cheque_events')->where('cheque_id', $ch->id)->where('id', '<', $event->id)->orderByDesc('id')->value('holder');
        DB::table('accounting_cheques')->where('id', $ch->id)->update($prior + ['last_date' => $reversal->document_date, 'version' => $ch->version + 1, 'updated_at' => now()]);
        $this->event($this->find($ch->id), 'reverse', (string) Str::uuid(), $this->hash([$reversal->id]), $holder, null, 'سند '.$reversal->number, $reversal->id, null);
    }
}
