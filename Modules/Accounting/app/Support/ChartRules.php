<?php

namespace Modules\Accounting\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class ChartRules
{
    public const FAMILIES = ['party' => 'اشخاص و طرف‌حساب‌ها', 'bank' => 'بانک‌ها', 'cash' => 'صندوق‌ها', 'staff' => 'کارکنان', 'terminal' => 'کارت‌خوان‌ها', 'petty' => 'تنخواه‌گردان‌ها'];

    public static function account(stdClass $account): array
    {
        $leaf = $account->level === 3;
        $default = match ($account->code) {
            '1101' => 'cash','1102' => 'bank','1103' => 'terminal',default => null,
        };
        // Existing journals accepted an optional party on any non-mandatory account.
        $groups = $account->detail_groups === null
            ? ($account->party_required ? ['party'] : ($default ? [$default] : []))
            : json_decode($account->detail_groups, true, flags: JSON_THROW_ON_ERROR);

        return [
            'id' => $account->id, 'code' => $account->code, 'name' => $account->name,
            'level' => [1 => 'group', 2 => 'parent', 3 => 'leaf'][$account->level],
            'kind' => $account->kind, 'active' => (bool) $account->active,
            'nature' => $account->nature ?? (in_array($account->kind, ['asset', 'cost', 'expense'], true) || $account->code === '4002' ? 'debit' : 'credit'),
            'groups' => $groups, 'detail' => $account->detail_rule ?? ($account->party_required ? 'required' : ($groups ? 'optional' : 'off')),
            'legacyParty' => $leaf && $account->detail_groups === null && ! $account->party_required,
            'center' => $account->center_rule ?? ($leaf && $account->kind === 'expense' ? 'optional' : 'off'), 'partyRequired' => (bool) $account->party_required,
        ];
    }

    public static function dimensions(): Collection
    {
        return DB::table('accounting_dimensions')->where('book_id', 1)->orderBy('code')->get()->map(static fn ($d) => [
            'id' => $d->id, 'type' => $d->type, 'kind' => $d->kind, 'name' => $d->name, 'code' => $d->code, 'extra' => $d->extra,
            'groups' => json_decode($d->detail_groups ?? '[]', true, flags: JSON_THROW_ON_ERROR),
        ]);
    }

    public static function validate(array $account, array $line, Collection $dimensions, int $index): array
    {
        $detail = $dimensions->get($line['detail_id'] ?? null);
        $center = $dimensions->get($line['center_id'] ?? null);
        $party = $line['party_id'] ?? null;
        $errors = [];
        if ($party && ((! $account['legacyParty'] && ! in_array('party', $account['groups'], true)) || ! empty($line['detail_id']))) {
            $errors["rows.$index.party_id"] = 'برای این ردیف فقط یک تفصیلی مجاز انتخاب کنید.';
        }
        if (! empty($line['detail_id']) && (! $detail || $detail['type'] !== 'detail' || ! array_intersect($account['groups'], $detail['groups']))) {
            $errors["rows.$index.detail_id"] = 'تفصیلی با حساب معین سازگار نیست.';
        }
        if ($account['detail'] === 'required' && ! $party && ! $detail) {
            $key = $account['groups'] === ['party'] ? 'party_id' : 'detail_id';
            $errors["rows.$index.$key"] = 'برای این حساب انتخاب تفصیلی الزامی است.';
        }
        if (! empty($line['center_id']) && (! $center || $center['type'] !== 'center' || $account['center'] === 'off')) {
            $errors["rows.$index.center_id"] = 'مرکز هزینه یا پروژه برای این ردیف معتبر نیست.';
        }
        if ($account['center'] === 'required' && ! $center) {
            $errors["rows.$index.center_id"] = 'مرکز هزینه یا پروژه را انتخاب کنید.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['detail_id' => $detail['id'] ?? null, 'detail_name' => $detail['name'] ?? null,
            'center_id' => $center['id'] ?? null, 'center_name' => $center['name'] ?? null];
    }
}
