<?php

namespace Modules\Core\Support;

use App\Models\User;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Inventory\Support\StocktakeAccess;
use Spatie\Permission\Models\Role;

final class StaffAccess
{
    // Keep retired website accounts editable as existing staff records.
    private const BASE_ROLES = ['operator', 'website_operator', 'staff'];

    private const BASE_ROLE_PERMISSIONS = ['panel.access', 'website.access'];

    private const PARTY_PERMISSIONS = [
        'parties-bank' => 'اطلاعات بانکی اشخاص',
        'parties-official' => 'شناسه‌های رسمی اشخاص',
        'parties-documents' => 'مدارک خصوصی اشخاص',
    ];

    public const FULFILLMENT_PERMISSIONS = [
        'fulfillment-finance' => 'بررسی مالی فاکتورها',
        'fulfillment-picking' => 'جمع‌آوری فاکتور',
        'fulfillment-packing' => 'بسته‌بندی فاکتورها',
        'fulfillment-shipping' => 'ارسال فاکتورها',
    ];

    public static function ownerControlled(string $section): bool
    {
        return str_starts_with($section, 'parties-') || isset(self::FULFILLMENT_PERMISSIONS[$section]) || isset(StocktakeAccess::SECTIONS[$section]) || isset(AccountingAccess::SECTIONS[$section]);
    }

    public static function editable(User $user): bool
    {
        $roles = $user->roles->pluck('name');

        return $roles->isNotEmpty()
            && $roles->every(fn ($role) => in_array($role, self::BASE_ROLES, true))
            && $user->getPermissionsViaRoles()->every(
                fn ($permission) => in_array($permission->name, self::BASE_ROLE_PERMISSIONS, true)
            )
            && (auth()->user()?->hasRole('owner') || $user->permissions->every(
                fn ($permission) => ! str_starts_with($permission->name, 'parties.') && ! str_starts_with($permission->name, 'fulfillment-') && ! str_starts_with($permission->name, 'stocktake-')
                    && ! self::ownerControlled(strtok($permission->name, '.'))
            ));
    }

    public static function operatorRoleReady(): bool
    {
        return self::roleHasPermissions('operator', ['panel.access']);
    }

    public static function staffRoleReady(): bool
    {
        return self::roleHasPermissions('staff', []);
    }

    private static function roleHasPermissions(string $name, array $expected): bool
    {
        $actual = Role::findByName($name, 'web')->permissions->pluck('name')->sort()->values()->all();
        sort($expected);

        return $actual === $expected;
    }

    public static function sections(): array
    {
        return [
            'customers' => 'مشتریان',
            'catalog' => 'کالاها و تنوع‌ها',
            'inventory' => 'انبار و موجودی',
            'sales' => 'فروش و فاکتورها',
            'pos' => 'صندوق',
            'crm' => 'پیگیری مشتریان',
            'settings' => 'تنظیمات مجموعه',
            ...(auth()->user()?->hasRole('owner') ? [...self::PARTY_PERMISSIONS, ...self::FULFILLMENT_PERMISSIONS, ...StocktakeAccess::SECTIONS, ...AccountingAccess::SECTIONS] : []),
        ];
    }

    public static function empty(): array
    {
        return array_fill_keys(array_keys(self::sections()), 'none');
    }

    public static function permissions(array $access): array
    {
        $permissions = [];
        foreach (self::sections() as $section => $label) {
            $level = $access[$section] ?? 'none';
            if ($level === 'none') {
                continue;
            }

            $prefix = self::permissionPrefix($section);
            if ($section !== 'settings') {
                $permissions[] = $prefix.'.view';
            }
            if ($level === 'manage') {
                $permissions[] = $prefix.'.manage';
            }
        }

        return $permissions;
    }

    public static function permissionPrefix(string $section): string
    {
        return str_starts_with($section, 'parties-') ? str_replace('parties-', 'parties.', $section) : $section;
    }
}
