<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OwnProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_management_users_can_open_their_profile(): void
    {
        $this->get('/account')->assertRedirect('/login');
        $this->seed();
        $user = User::factory()->create();
        $this->actingAs($user)->get('/account')->assertForbidden();
        $user->assignRole('owner');
        $this->get('/account')->assertOk()->assertSee('پروفایل من');
        config(['vira.modules.Core.enabled' => false, 'vira.modules.WebsiteAdmin.enabled' => false]);
        $this->get('/account')->assertForbidden();
    }

    public function test_website_only_operator_can_manage_own_profile_without_erp_entry(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->givePermissionTo('website.access');
        $this->actingAs($user)->get('/account')->assertOk();
        $this->get('/panel')->assertForbidden();
        $this->put('/account/name', ['name' => 'همکار سایت'])->assertRedirect('/account');
        $this->assertSame('همکار سایت', $user->fresh()->name);
    }

    public function test_name_update_only_changes_the_signed_in_user(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $other = User::factory()->create();
        $this->actingAs($owner)->put('/account/name', ['name' => 'نام تازه', 'user_id' => $other->id, 'email' => 'ignored@example.test'])->assertRedirect('/account');
        $this->assertSame('نام تازه', $owner->fresh()->name);
        $this->assertNotSame('نام تازه', $other->fresh()->name);
        $this->assertSame($owner->email, $owner->fresh()->email);
    }

    public function test_password_change_requires_current_password_and_confirmation(): void
    {
        $this->seed();
        $owner = User::factory()->create(['password' => Hash::make('Old-test-password-123')]);
        $owner->assignRole('owner');
        $this->actingAs($owner)->from('/account')->put('/account/password', ['current_password' => 'wrong', 'password' => 'New-test-password-456', 'password_confirmation' => 'New-test-password-456'])->assertSessionHasErrors('current_password', null, 'updatePassword');
        $this->assertTrue(Hash::check('Old-test-password-123', $owner->fresh()->password));
        $this->put('/account/password', ['current_password' => 'Old-test-password-123', 'password' => 'New-test-password-456', 'password_confirmation' => 'mismatch'])->assertSessionHasErrors('password', null, 'updatePassword');
        $this->put('/account/password', ['current_password' => 'Old-test-password-123', 'password' => 'New-test-password-456', 'password_confirmation' => 'New-test-password-456'])->assertRedirect('/account');
        $this->assertTrue(Hash::check('New-test-password-456', $owner->fresh()->password));
    }
}
