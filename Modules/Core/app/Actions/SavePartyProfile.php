<?php

namespace Modules\Core\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Party;
use Modules\Core\Models\PartyProfile;
use Modules\Core\Support\PartyFields;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Actions\SaveCustomer;
use Modules\Inventory\Actions\SaveSupplier;
use Throwable;

final class SavePartyProfile
{
    public function __construct(private PartyDirectory $directory, private PartyWorkspaceAccess $access) {}

    public function handle(array $form, string $token, ?int $partyId, ?int $version, bool $editing, array $media): int
    {
        $wantCustomer = in_array($form['role'], ['customer', 'both'], true);
        $wantSupplier = in_array($form['role'], ['supplier', 'both'], true);
        abort_unless($wantCustomer || $wantSupplier, 422);
        abort_if(($wantCustomer && ! $this->directory->canManage('customer')) || ($wantSupplier && ! $this->directory->canManage('supplier')), 403);
        if ($partyId !== null) {
            abort_unless($this->access->canEdit($this->directory->query()->findOrFail($partyId)), 403);
        }
        // Downloads and the original source paths never enter the idempotency fingerprint.
        $fingerprint = $this->hash(json_encode([$form, $partyId, $version, $editing, array_map(
            fn (UploadedFile $file) => [$file->getClientOriginalName(), hash_file('sha256', $file->getRealPath())],
            $media
        )], JSON_THROW_ON_ERROR));
        if ($this->access->ready() && ($saved = $this->replayed($token, $fingerprint))) {
            return $saved;
        }
        $stored = [];
        try {
            return DB::transaction(function () use ($form, $token, $partyId, $version, $editing, $media, &$stored, $fingerprint, $wantCustomer, $wantSupplier): int {
                if ($this->access->ready() && ($saved = $this->replayed($token, $fingerprint))) {
                    return $saved;
                }
                $visible = $partyId ? $this->directory->query()->findOrFail($partyId) : null;
                if ($visible?->customer_id) {
                    app(CustomerDirectory::class)->visible()->lockForUpdate()->findOrFail($visible->customer_id);
                }
                if ($partyId !== null) {
                    Party::lockForUpdate()->findOrFail($partyId);
                    $visible = $this->directory->query()->findOrFail($partyId);
                    abort_unless($this->access->canEdit($visible), 403);
                    abort_if(! $editing && $visible->customer_id, 409);
                }

                $profile = $partyId && $this->access->ready() ? PartyProfile::find($partyId) : null;
                if ($editing && (int) $profile?->version !== $version) {
                    throw ValidationException::withMessages(['name' => 'پرونده در این فاصله تغییر کرده است. صفحه را تازه‌سازی کنید.']);
                }
                if ($editing && (($visible?->customer_id && ! $wantCustomer) || ($visible?->supplier_id && ! $wantSupplier))) {
                    throw ValidationException::withMessages(['role' => 'نقش موجود را نمی‌توان از پرونده جدا کرد.']);
                }

                $sections = ['identity', 'contacts', 'addresses', 'related'];
                if ($wantCustomer) {
                    $sections[] = 'customer';
                }
                if ($wantSupplier) {
                    $sections[] = 'supplier';
                }
                foreach (PartyWorkspaceAccess::PRIVATE_SECTIONS as $section) {
                    if ($this->access->canUsePrivate($section, true)) {
                        $sections[] = $section;
                    } else {
                        abort_if(! empty($form['data'][$section]), 403);
                    }
                }
                if ($visible && $visible->kind !== $form['kind'] && ! $this->access->canUsePrivate('official', true)
                    && $this->access->ready() && DB::table('party_official_identifiers')->where('party_id', $partyId)->exists()) {
                    throw ValidationException::withMessages(['kind' => 'تغییر نوع شخصیت این پرونده نیازمند دسترسی ویرایش مشخصات رسمی است.']);
                }
                $details = PartyFields::validate($form['data'], $form['kind'], $sections);
                abort_if(isset($media['document']) && ! $this->access->canUsePrivate('notes', true), 403);

                $name = $form['name'];
                $phone = $form['phone'];
                if ($wantCustomer && blank($phone)) {
                    $phone = collect($details['contacts'])->firstWhere('type', 'mobile')['value'] ?? '';
                }
                if ($wantCustomer) {
                    try {
                        $customer = app(SaveCustomer::class)->handle([
                            'name' => $name, 'mobile' => $phone, 'customer_type' => $form['kind'],
                        ], $visible?->customer_id, partyId: $visible?->customer_id ? null : $partyId, initialEmployeeId: $form['seller'] ?: null);
                    } catch (ValidationException $e) {
                        if (isset($e->errors()['mobile'])) {
                            throw ValidationException::withMessages(['phone' => $e->errors()['mobile']]);
                        }
                        throw $e;
                    }
                    $id = $customer->party_id;
                    if ($wantSupplier && ! $visible?->supplier_id) {
                        app(AttachPartySupplier::class)->handle($id);
                    }
                } elseif ($visible?->supplier_id) {
                    $supplier = app(SaveSupplier::class)->updateForParty($visible->supplier_id, $name, $phone, $form['kind']);
                    $id = $supplier->party_id;
                } else {
                    $id = app(SaveSupplier::class)->handle($name, $phone, $form['kind'])->party_id;
                }

                if (! $this->access->ready()) {
                    return $id;
                }
                if ($editing || $partyId === null) {
                    $this->saveDetails($details, $id, $form['kind'], $profile);
                }
                foreach ($media as $type => $file) {
                    $stored[] = $this->storeFile($id, $type, $file, $form['document_title']);
                }
                $this->record($id, $editing ? 'updated' : ($partyId ? 'role_added' : 'created'), token: $token, fingerprint: $fingerprint);

                return $id;
            });
        } catch (Throwable $e) {
            Storage::disk('transfer_documents')->delete($stored);
            if ($e instanceof UniqueConstraintViolationException) {
                if ($saved = $this->replayed($token, $fingerprint)) {
                    return $saved;
                }
                if (str_contains(mb_strtolower((string) ($e->errorInfo[2] ?? '')), 'party_official_identifiers')) {
                    throw ValidationException::withMessages(['data.official.identifier' => 'این شناسه قابل ثبت نیست. لطفاً آن را بررسی کنید.']);
                }
            }
            throw $e;
        }
    }

    private function saveDetails(array $details, int $id, string $kind, ?PartyProfile $profile): void
    {
        if (array_key_exists('official', $details)) {
            DB::table('party_official_identifiers')->where('party_id', $id)->delete();
            if (filled($details['official']['identifier'] ?? null)) {
                DB::table('party_official_identifiers')->insert([
                    'party_id' => $id,
                    'kind' => $kind,
                    'fingerprint' => $this->hash('official:'.$kind.':'.$details['official']['identifier']),
                ]);
            }
        }
        $profile ??= new PartyProfile(['party_id' => $id]);
        $address = collect($details['addresses'])->firstWhere('billing', true) ?? $details['addresses'][0] ?? [];
        $primary = collect($details['contacts'])->firstWhere('primary', true);
        $profile->fill([
            ...$details,
            'province' => $address['province'] ?? null,
            'city' => $address['city'] ?? null,
            'primary_contact' => $primary['value'] ?? null,
            'customer_group' => $details['customer']['group'] ?? null,
            'supplier_group' => $details['supplier']['group'] ?? null,
            'search_text' => PartyFields::normalize(implode(' ', array_filter([
                ...Arr::only($details['identity'], ['trade_name', 'legal_name', 'first_name', 'last_name', 'english_name']),
                ...array_column($details['contacts'], 'value'),
                ...array_column($details['addresses'], 'city'),
                ...array_column($details['related'], 'name'),
                ...array_column($details['related'], 'phone'),
            ]))),
            'version' => (int) $profile->version + 1,
        ])->save();
    }

    private function replayed(string $token, string $fingerprint): ?int
    {
        $request = DB::table('party_changes')->where('request_token', $token)->first();
        if (! $request) {
            return null;
        }
        abort_unless($request->user_id === auth()->id() && hash_equals($request->request_fingerprint, $fingerprint), 409);

        return $this->directory->query()->findOrFail($request->party_id)->id;
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, config('app.key'));
    }

    private function storeFile(int $id, string $type, UploadedFile $file, string $title): string
    {
        $path = $file->store('parties', 'transfer_documents');
        try {
            if ($type === 'avatar') {
                DB::table('party_files')->where('party_id', $id)->where('kind', 'avatar')->whereNull('archived_at')->update(['archived_at' => now()]);
            }
            DB::table('party_files')->insert([
                'party_id' => $id, 'user_id' => auth()->id(), 'kind' => $type, 'path' => $path,
                'name' => $type === 'avatar' ? 'تصویر شخص' : $title, 'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Storage::disk('transfer_documents')->delete($path);
            throw $e;
        }

        return $path;
    }

    public function record(int $id, string $event, ?string $reason = null, ?string $token = null, ?string $fingerprint = null): void
    {
        DB::table('party_changes')->insert([
            'party_id' => $id, 'event' => $event, 'user_id' => auth()->id(), 'reason' => $reason,
            'request_token' => $token, 'request_fingerprint' => $fingerprint, 'created_at' => now(),
        ]);
    }

    public function archive(int $id, string $reason, bool $restore): void
    {
        Validator::make(['reason' => trim($reason)], ['reason' => 'required|string|max:300'], [], ['reason' => 'علت تغییر وضعیت'])->validate();
        DB::transaction(function () use ($id, $reason, $restore): void {
            Party::lockForUpdate()->findOrFail($id);
            abort_unless($this->access->ready() && $this->access->canEdit($this->directory->query()->findOrFail($id)), 403);
            $profile = PartyProfile::firstOrNew(['party_id' => $id]);
            if (filled($profile->archived_at) !== $restore) {
                return;
            }
            $profile->archived_at = $restore ? null : now();
            $profile->save();
            $this->record($id, $restore ? 'restored' : 'archived', trim($reason));
        });
    }
}
