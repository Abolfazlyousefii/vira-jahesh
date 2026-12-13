<?php

namespace Modules\Sales\Actions;

use Modules\Sales\Models\Sale;

final class InvoiceFulfillmentHistory
{
    public const EVENTS = [
        'finance' => 'صدور و ارجاع به بررسی مالی',
        'ready' => 'تأیید مالی و ارجاع به جمع‌آوری',
        'collecting' => 'شروع جمع‌آوری',
        'packing' => 'پایان جمع‌آوری و ارجاع به بسته‌بندی',
        'shipping' => 'پایان بسته‌بندی و ارجاع به ارسال',
        'shipped' => 'ثبت تحویل و ارسال',
        'stopped' => 'توقف گردش پس از ثبت مرجوعی',
    ];

    public function entries(Sale $sale, bool $showFulfillment): array
    {
        $events = $showFulfillment ? $sale->fulfillmentOrder?->history ?? [] : [];
        $history = array_map(fn (array $event): array => [
            'label' => self::EVENTS[$event['to']] ?? 'تغییر وضعیت فاکتور',
            'actor' => $event['actor'],
            'at' => $event['at'],
        ], $events);
        // Old invoices have a real issuance timestamp, but not a stored intake event.
        if (($events[0]['to'] ?? null) !== 'finance') {
            array_unshift($history, [
                'label' => 'صدور فاکتور',
                'actor' => $sale->issuer?->name,
                'at' => $sale->created_at->toISOString(),
            ]);
        }

        return array_reverse($history);
    }
}
