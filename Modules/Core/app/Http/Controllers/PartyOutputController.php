<?php

namespace Modules\Core\Http\Controllers;

use App\Support\DirectoryOutput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Actions\PartyDirectory;
use Modules\Core\Actions\PartyWorkspaceAccess;
use Modules\Core\Actions\SavePartyProfile;
use Modules\Core\Models\Party;

final class PartyOutputController
{
    private const HEADERS = ['کد شخص', 'نام شخص', 'نوع', 'نقش تجاری', 'استان', 'شهر', 'مسئول فروش', 'وضعیت'];

    public function __construct(private PartyDirectory $directory, private PartyWorkspaceAccess $access) {}

    public function output(Request $request, string $format)
    {
        abort_unless(in_array($format, ['export', 'print'], true), 404);
        $filters = $request->validate([
            'q' => 'nullable|string|max:120', 'role' => 'nullable|string|max:20', 'kind' => 'nullable|in:person,business',
            'province' => 'nullable|string|max:190', 'seller' => 'nullable|integer', 'group' => 'nullable|string|max:190',
            'status' => 'nullable|in:active,archived,all', 'sort' => 'nullable|in:newest,name',
            'ids' => ['nullable', 'regex:/^[0-9]{1,18}(,[0-9]{1,18}){0,499}$/D'],
        ]);
        $search = $filters['q'] ?? '';
        $role = $filters['role'] ?? '';
        $filters['status'] ??= 'active';
        $query = $this->directory->ordered($this->directory->query($search, $role, $filters), $filters['sort'] ?? 'newest', $search);
        if (! empty($filters['ids'])) {
            $query->whereIn('parties.id', explode(',', $filters['ids']));
        }
        $max = $format === 'print' ? 500 : 10000;
        $download = $query->limit($max + 1)->get();
        abort_if($download->count() > $max, 422, 'تعداد ردیف‌ها بیشتر از ظرفیت این خروجی است. بازه فیلترها را محدودتر کنید.');
        $rows = $download->map($this->row(...));

        return app(DirectoryOutput::class)->send(
            $format, 'فهرست اشخاص و طرف‌حساب‌ها', 'vira-parties.csv', self::HEADERS, $rows,
            route('panel.parties', array_diff_key($filters, ['ids' => true])),
            (bool) array_filter($filters, fn ($value, $key) => $key !== 'sort' && ! ($key === 'status' && $value === 'active') && filled($value), ARRAY_FILTER_USE_BOTH)
        );
    }

    public function avatar(int $partyId)
    {
        $this->directory->query()->findOrFail($partyId);
        abort_unless($this->access->ready(), 404);
        $file = DB::table('party_files')->where('party_id', $partyId)->where('kind', 'avatar')->whereNull('archived_at')->latest('id')->first();
        $disk = Storage::disk('transfer_documents');
        abort_unless($file && $disk->exists($file->path), 404);

        return $disk->response($file->path, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function download(int $partyId, int $fileId)
    {
        $party = $this->directory->query()->findOrFail($partyId);
        abort_unless($this->access->ready() && $this->access->allRolesVisible($party) && $this->access->canUsePrivate('notes'), 403);
        $file = DB::table('party_files')->where('party_id', $party->id)->where('kind', 'document')->whereNull('archived_at')->find($fileId);
        $disk = Storage::disk('transfer_documents');
        abort_unless($file && $disk->exists($file->path), 404);
        app(SavePartyProfile::class)->record($partyId, 'file_downloaded', (string) $fileId);

        return $disk->download($file->path, 'document-'.$fileId.'.'.pathinfo($file->path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function row(Party $party): array
    {
        return [
            $party->code, $party->name, match ($party->kind) {
                'business' => 'حقوقی', 'person' => 'حقیقی', default => 'ثبت نشده'
            },
            implode('، ', array_filter([$party->customer_id ? 'مشتری' : '', $party->supplier_id ? 'تأمین‌کننده' : ''])),
            $party->province ?? '', $party->city ?? '', $party->seller_name ?? '', $party->archived_at ? 'بایگانی‌شده' : 'فعال',
        ];
    }
}
