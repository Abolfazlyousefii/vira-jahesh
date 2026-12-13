<?php

namespace Modules\Core\Actions;

use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\Party;

final class PartyWorkspaceAccess
{
    public const PRIVATE_SECTIONS = ['bank', 'official', 'notes'];

    public function __construct(private PartyDirectory $directory) {}

    public function ready(): bool
    {
        return Schema::hasTable('party_profiles');
    }

    public function allRolesVisible(Party $party): bool
    {
        return (bool) $party->shared_visible;
    }

    public function canEdit(Party $party): bool
    {
        return $this->allRolesVisible($party)
            && (! $party->customer_id || $this->directory->canManage('customer'))
            && (! $party->supplier_id || $this->directory->canManage('supplier'));
    }

    public function canUsePrivate(string $section, bool $write = false): bool
    {
        $permission = match ($section) {
            'bank' => 'parties.bank',
            'official' => 'parties.official',
            'notes' => 'parties.documents',
        };

        // Installed owners retain access without reseeding permission/role assignments.
        return auth()->user()->hasRole('owner') || auth()->user()->can($permission.($write ? '.manage' : '.view'));
    }
}
