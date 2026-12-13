<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Core\Actions\PartyAddressDirectory;
use Modules\Core\Livewire\PartyEditor;
use Modules\Core\Livewire\PartyProfilePage;
use Modules\Core\Models\Employee;
use Modules\Core\Models\Party;
use Modules\Core\Models\PartyProfile;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Models\Supplier;
use Modules\Sales\Livewire\InvoiceWorkspace;
use Tests\TestCase;

class PartyWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_party_details_survive_edit_and_keep_both_role_ids(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);

        $editor = Livewire::test(PartyEditor::class)->set('role', 'both')->set('kind', 'business')
            ->set('name', 'شرکت تست پرونده')->set('phone', '۰۹۱۲۰۰۰۰۱۴۴')
            ->set('data.identity.trade_name', 'عنوان تجاری آزمایشی')
            ->call('addRow', 'addresses')->set('data.addresses.0.address', 'نشانی آزمایشی الف')
            ->call('addRow', 'related')->set('data.related.0.name', 'مخاطب آزمایشی')
            ->set('data.customer.credit_toman', '۰')->set('data.supplier.lead_days', '۴');
        $editor->call('save')->assertHasNoErrors();

        $party = Party::sole();
        $customer = Customer::sole();
        $supplier = Supplier::sole();
        Livewire::test(PartyEditor::class, ['partyId' => $party->id, 'editing' => true])
            ->assertSet('data.identity.trade_name', 'عنوان تجاری آزمایشی')
            ->assertSet('data.addresses.0.address', 'نشانی آزمایشی الف')
            ->set('data.identity.trade_name', 'عنوان جدید')->call('save')->assertHasNoErrors();

        $this->assertDatabaseCount('parties', 1);
        $this->assertSame($party->id, $customer->fresh()->party_id);
        $this->assertSame($party->id, $supplier->fresh()->party_id);
        $options = app(PartyAddressDirectory::class)->forInvoice($customer->id);
        Livewire::withQueryParams(['customer' => $customer->id])->test(InvoiceWorkspace::class)
            ->call('selectPartyVisit', array_key_first($options))
            ->assertSet('visitAddress', 'نشانی آزمایشی الف')
            ->assertSet('visitEnabled', true)
            ->call('clearCustomer')
            ->assertSet('visitAddress', '');
    }

    public function test_list_export_and_edit_require_the_same_permissions_as_the_directory(): void
    {
        $this->seed();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'customers.view']);
        $this->actingAs($viewer)->get('/panel/parties/export')->assertOk();
        $this->get('/panel/parties/create')->assertForbidden();

        config(['vira.modules.Customers.enabled' => false]);
        $this->get('/panel/parties/export')->assertForbidden();
    }

    public function test_locked_retry_and_side_effects_are_atomic_with_invalid_nested_sections(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);

        $editor = Livewire::test(PartyEditor::class)->set('name', 'آزمون ذخیره تکراری')
            ->set('phone', '09120000248')->call('addRow', 'bank')
            ->set('data.bank.0.bank', 'بانک آزمایش')->set('data.bank.0.iban', 'IR000000000000000000000000')
            ->call('save')->assertHasErrors(['data.bank.0.iban'])->assertSet('section', 'bank');
        $this->assertDatabaseCount('parties', 0);

        $editor->set('data.bank.0.iban', '')->set('data.bank.0.account', '0000001234')->call('save')->assertHasNoErrors();
        $editor->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('parties', 1);
        $this->assertDatabaseCount('party_changes', 1);
        $this->assertStringNotContainsString('0000001234', DB::table('party_profiles')->value('bank'));
        $this->assertSame('0000001234', PartyProfile::sole()->bank[0]['account']);
    }

    public function test_profile_files_bank_and_search_obey_separate_permissions_and_role_scope(): void
    {
        $this->seed();
        Storage::fake('transfer_documents');
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $editor = Livewire::test(PartyEditor::class)
            ->set('role', 'both')->set('name', '=آزمون اسناد')->set('phone', '09120000249')
            ->call('addRow', 'related')->set('data.related.0.name', 'مخاطب اختصاصی')
            ->call('addRow', 'bank')->set('data.bank.0.bank', 'بانک آزمایشی')->set('data.bank.0.account', '010000001234')
            ->set('documentTitle', 'مدرک آزمایشی')->set('document', UploadedFile::fake()->createWithContent('sample.pdf', "%PDF-1.4\n%%EOF\n"));
        $editor->call('save')->assertHasNoErrors();
        $party = Party::sole();
        $file = DB::table('party_files')->first();

        $this->get(route('panel.parties.show', ['partyId' => $party->id, 'tab' => 'bank']))
            ->assertOk()->assertSee('بانک آزمایشی')->assertDontSee('010000001234');
        $this->get(route('panel.parties.files.download', [$party->id, $file->id]))->assertDownload('document-'.$file->id.'.pdf');
        $csv = $this->get('/panel/parties/export?q=مخاطب')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=آزمون اسناد", $csv);
        $this->assertStringNotContainsString('مخاطب اختصاصی', $csv);
        $this->assertStringNotContainsString('010000001234', $csv);

        $seller = User::factory()->create();
        $seller->givePermissionTo(['panel.access', 'customers.view', 'customers.manage', 'parties.bank.view']);
        $employee = Employee::create(['name' => 'فروشنده آزمون', 'user_id' => $seller->id]);
        Customer::sole()->forceFill(['assigned_employee_id' => $employee->id])->save();
        $this->actingAs($seller)->get(route('panel.parties.show', ['partyId' => $party->id, 'tab' => 'bank']))
            ->assertOk()->assertDontSee('بانک آزمایشی')->assertDontSee('بانک و مالی');
        $this->get(route('panel.parties.edit', $party->id))->assertForbidden();
        $this->get(route('panel.parties.files.download', [$party->id, $file->id]))->assertForbidden();
        $this->get('/panel/parties?q=مخاطب')->assertOk()->assertDontSee('آزمون اسناد');
        $this->get('/panel/customers/export')->assertOk();
    }

    public function test_archiving_is_reversible_and_never_removes_party_roles(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        Livewire::test(PartyEditor::class)->set('role', 'supplier')->set('name', 'بایگانی آزمایشی')->call('save')->assertHasNoErrors();
        $party = Party::sole();
        Livewire::test(PartyProfilePage::class, ['partyId' => $party->id])->set('archiveReason', 'وقفه همکاری')->call('archive')->assertHasNoErrors();
        $this->get('/panel/parties')->assertOk()->assertDontSee('بایگانی آزمایشی');
        $this->get('/panel/parties?status=archived')->assertOk()->assertSee('بایگانی آزمایشی');
        $this->assertDatabaseCount('suppliers', 1);
        Livewire::test(PartyProfilePage::class, ['partyId' => $party->id])->set('archiveReason', 'شروع دوباره')->call('restore')->assertHasNoErrors();
        $this->get('/panel/parties')->assertOk()->assertSee('بایگانی آزمایشی');
        $this->assertSame($party->id, Supplier::sole()->party_id);
    }
}
