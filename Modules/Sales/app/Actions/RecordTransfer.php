<?php

namespace Modules\Sales\Actions;

use App\Support\ModuleAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Employee;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Actions\TransferCustomerFollowUps;
use Modules\Customers\Models\Customer;
use Modules\Sales\Models\Sale;
use Modules\Sales\Models\TransferDocument;
use Morilog\Jalali\Jalalian;
use Throwable;

final class RecordTransfer
{
    public function handle(string $type, array $ids, int $targetId, string $reason, array $files = [], ?int $sourceId = null, ?string $followUpPolicy = null, ?string $requestToken = null): TransferDocument
    {
        WorkspaceAccess::check('Customers', 'customers.view');
        abort_unless(app(SalesResponsibilityAccess::class)->canTransfer(), 403);

        $reason = trim($reason);
        Validator::make(compact('type', 'ids', 'targetId', 'reason', 'followUpPolicy', 'requestToken'), [
            'type' => 'required|in:customers,sales',
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|min:1|distinct',
            'targetId' => 'required|integer|min:1',
            'reason' => 'required|string|max:2000',
            'followUpPolicy' => 'nullable|in:transfer,retain',
            'requestToken' => 'nullable|uuid',
        ])->validate();
        abort_unless(app(SalesResponsibilityAccess::class)->canTransfer($type), 403);

        if ($type === TransferDocument::TYPE_SALES) {
            WorkspaceAccess::check('Sales', 'sales.view');
        }

        $ids = collect($ids)->map(fn ($id) => (int) $id)->sort()->values()->all();
        $fingerprints = $requestToken ? app(TransferAttachments::class)->fingerprints($files) : [];
        $hash = hash('sha256', json_encode([$type, $ids, $targetId, $reason, $sourceId, $followUpPolicy, $fingerprints]));
        if ($requestToken && ($existing = TransferDocument::where('request_token', $requestToken)->first())) {
            return $this->repeated($existing, $hash);
        }

        if ($files !== []) {
            abort_unless(app(ModuleAccess::class)->available('Sales'), 404);
        }
        $attachments = app(TransferAttachments::class);
        $metadata = $attachments->stage($files);

        try {
            return DB::transaction(function () use ($type, $ids, $targetId, $reason, $metadata, $sourceId, $followUpPolicy, $requestToken, $hash): TransferDocument {
                $access = app(SalesResponsibilityAccess::class);
                abort_unless($access->allowsEmployee($targetId), 403);
                if ($sourceId !== null) {
                    abort_unless($access->allowsEmployee($sourceId === 0 ? null : $sourceId), 403);
                }
                if (! auth()->user()->hasRole('owner')) {
                    $actor = Employee::where('user_id', auth()->id())->lockForUpdate()->first();
                    abort_unless($actor && $access->isSalesManager($actor), 403);
                }

                if ($sourceId !== null && $sourceId > 0) {
                    $source = Employee::with('manager')->lockForUpdate()->find($sourceId);
                    if (! $source) {
                        throw ValidationException::withMessages(['sourceId' => 'مسئول مبدأ معتبر نیست.']);
                    }
                }

                $target = Employee::with('user')->lockForUpdate()->find($targetId);
                if (! $target || ! $target->is_active || ! $access->isSeller($target) || ($target->user && ! $target->user->is_active)) {
                    throw ValidationException::withMessages(['targetId' => 'فروشنده مقصد فعال و معتبر نیست.']);
                }

                $customers = $type === TransferDocument::TYPE_CUSTOMERS;
                $model = $customers ? Customer::class : Sale::class;
                $records = $access->scope($model::query())->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                if ($requestToken && ($existing = TransferDocument::where('request_token', $requestToken)->lockForUpdate()->first())) {
                    app(TransferAttachments::class)->discard($metadata);

                    return $this->repeated($existing, $hash);
                }
                if ($records->count() !== count($ids)) {
                    throw ValidationException::withMessages(['ids' => 'یک یا چند مورد انتخاب‌شده دیگر در دسترس نیست.']);
                }

                if ($sourceId !== null && $records->contains(fn ($record) => $sourceId === 0
                    ? $record->assigned_employee_id !== null
                    : (int) $record->assigned_employee_id !== $sourceId)) {
                    throw ValidationException::withMessages(['sourceId' => 'مسئول مبدأ بعضی موارد تغییر کرده است؛ جست‌وجو را تازه کنید.']);
                }

                if ($records->contains(fn ($record) => $record->assigned_employee_id === $target->id)) {
                    throw ValidationException::withMessages(['ids' => 'حداقل یک مورد از قبل به فروشنده مقصد اختصاص دارد.']);
                }

                $previousNames = Employee::whereIn('id', $records->pluck('assigned_employee_id')->filter()->unique()->values())
                    ->pluck('name', 'id');

                $document = TransferDocument::create([
                    'document_number' => $this->nextNumber(),
                    'type' => $type,
                    'to_employee_id' => $target->id,
                    'to_employee_name' => $target->name,
                    'created_by' => auth()->id(),
                    'reason' => $reason,
                    'request_token' => $requestToken,
                    'request_hash' => $requestToken ? $hash : null,
                    'follow_up_policy' => $customers ? $followUpPolicy : null,
                ]);

                if ($customers) {
                    $document->update(['follow_up_count' => app(TransferCustomerFollowUps::class)->apply($ids, $target, $followUpPolicy, $document->id)]);
                }

                foreach ($records as $record) {
                    $previous = $record->assigned_employee_id;
                    $document->{$customers ? 'customers' : 'sales'}()->create([
                        ($customers ? 'customer_id' : 'sale_id') => $record->id,
                        'from_employee_id' => $previous,
                        'from_employee_name' => $previousNames->get($previous),
                    ]);

                    $record->forceFill(['assigned_employee_id' => $target->id])->save();
                }

                $document->attachments()->createMany($metadata);

                return $document;
            }, 3);
        } catch (Throwable $exception) {
            $attachments->discard($metadata);
            if ($exception instanceof UniqueConstraintViolationException && $requestToken && ($existing = TransferDocument::where('request_token', $requestToken)->first())) {
                return $this->repeated($existing, $hash);
            }
            throw $exception;
        }
    }

    private function repeated(TransferDocument $document, string $hash): TransferDocument
    {
        abort_unless((int) $document->created_by === (int) auth()->id(), 403);
        app(TransferDocumentAccess::class)->checkDownload($document);
        if (! hash_equals($document->request_hash, $hash)) {
            throw ValidationException::withMessages(['reason' => 'این درخواست قبلاً با اطلاعات دیگری ثبت شده است؛ فرم تازه باز کنید.']);
        }

        return $document;
    }

    private function nextNumber(): string
    {
        $year = Jalalian::fromCarbon(now('Asia/Tehran'))->getYear();
        DB::table('transfer_document_sequences')->insertOrIgnore(['document_year' => $year, 'last_number' => 0]);
        $sequence = DB::table('transfer_document_sequences')->where('document_year', $year);
        $sequence->increment('last_number');
        $number = (int) $sequence->value('last_number');

        return sprintf('TR-%04d-%06d', $year, $number);
    }
}
