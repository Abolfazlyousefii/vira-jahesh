<?php

namespace Modules\Core\Actions;

use Modules\Core\Models\PartyProfile;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Support\IranProvinces;

final class PartyAddressDirectory
{
    /** Return only fields the existing invoice visit snapshot can store. */
    public function forInvoice(int $customerId): array
    {
        $customer = app(CustomerDirectory::class)->find($customerId);
        $access = app(PartyWorkspaceAccess::class);
        $party = $customer->party_id && $access->ready()
            ? app(PartyDirectory::class)->query('', 'customer')->find($customer->party_id) : null;
        $addresses = $party && $access->allRolesVisible($party) ? PartyProfile::select(['party_id', 'addresses'])->find($party->id)?->addresses ?? [] : [];
        if ($addresses === [] && filled($customer->address)) {
            $addresses[] = ['label' => 'نشانی مشتری', 'address' => $customer->address, 'province' => $customer->province, 'city' => $customer->city];
        }
        $options = [];
        foreach ($addresses as $address) {
            $point = [(string) ($address['latitude'] ?? ''), (string) ($address['longitude'] ?? '')];
            if (! preg_match('/^-?\d{1,2}(?:\.\d{1,6})?$/D', $point[0]) || ! preg_match('/^-?\d{1,3}(?:\.\d{1,6})?$/D', $point[1]) || abs((float) $point[0]) > 85) {
                $point = ['', ''];
            }
            $snapshot = [
                'name' => mb_substr(($address['label'] ?? '') ?: 'نشانی ثبت‌شده', 0, 100),
                'address' => mb_substr($address['address'], 0, 500),
                'province' => in_array($address['province'] ?? '', IranProvinces::all(), true) ? $address['province'] : '',
                'city' => mb_substr($address['city'] ?? '', 0, 100),
                'latitude' => $point[0], 'longitude' => $point[1],
            ];
            $key = hash_hmac('sha256', json_encode([$customer->id, $snapshot], JSON_THROW_ON_ERROR), config('app.key'));
            $options[$key] = $snapshot;
        }

        return $options;
    }
}
