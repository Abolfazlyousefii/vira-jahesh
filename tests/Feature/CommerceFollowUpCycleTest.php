<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Models\Employee;
use Modules\Crm\Actions\CompleteFollowUp;
use Modules\Crm\Actions\DailyFollowUpReminder;
use Modules\Crm\Actions\SaveFollowUp;
use Modules\Crm\Livewire\FollowUpsPage;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\RecordTransfer;
use Modules\Sales\Livewire\TransfersPage;
use Modules\Sales\Models\Sale;
use Morilog\Jalali\Jalalian;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CommerceFollowUpCycleTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed();
        $staff = function (string $title, ?Employee $manager = null): Employee {
            $user = User::factory()->create();
            $user->givePermissionTo(['panel.access', 'customers.view', 'customers.manage', 'sales.view', 'sales.manage', 'crm.view', 'crm.manage']);

            return Employee::create(['user_id' => $user->id, 'name' => $title, 'position_title' => $title, 'manager_id' => $manager?->id, 'is_active' => true]);
        };
        $manager = $staff('مدیر فروش');
        $source = $staff('فروشنده', $manager);
        $target = $staff('فروشنده', $manager);
        $outsider = $staff('فروشنده');
        $customer = Customer::create(['name' => 'مشتری چرخه', 'mobile' => '09121112233']);
        $customer->forceFill(['assigned_employee_id' => $source->id])->save();
        $this->actingAs($manager->user);

        return compact('manager', 'source', 'target', 'outsider', 'customer');
    }

    private function form(array $f): array
    {
        return ['customer_id' => $f['customer']->id, 'title' => 'تماس بعدی', 'due_date' => Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d'), 'note' => 'یادداشت', 'kind' => 'call', 'assigned_user_id' => $f['source']->user_id, 'request_token' => (string) Str::uuid()];
    }

    public function test_create_is_idempotent_and_assignment_does_not_replace_author(): void
    {
        $f = $this->fixture();
        $form = $this->form($f);
        $first = app(SaveFollowUp::class)->handle($form);
        $second = app(SaveFollowUp::class)->handle($form);
        $this->assertSame($first->id, $second->id);
        $this->assertSame($f['manager']->user_id, $first->user_id);
        $this->assertSame($f['source']->user_id, $first->assigned_user_id);
        $this->assertDatabaseCount('follow_ups', 1);
        $this->assertCount(1, $first->activities);
        $this->actingAs($f['source']->user);
        Livewire::test(FollowUpsPage::class)->assertSee('تماس بعدی');
    }

    public function test_reused_token_with_different_payload_is_rejected(): void
    {
        $f = $this->fixture();
        $form = $this->form($f);
        app(SaveFollowUp::class)->handle($form);
        $this->expectException(ValidationException::class);
        app(SaveFollowUp::class)->handle([...$form, 'title' => 'عنوان متفاوت']);
    }

    public function test_edit_records_changes_and_rejects_stale_version(): void
    {
        $f = $this->fixture();
        $form = $this->form($f);
        $task = app(SaveFollowUp::class)->handle($form);
        app(SaveFollowUp::class)->handle([...$form, 'title' => 'موضوع اصلاح‌شده', 'assigned_user_id' => $f['target']->user_id, 'version' => $task->version], $task->id);
        $this->assertSame($f['manager']->user_id, $task->fresh()->user_id);
        $this->assertCount(2, $task->fresh()->activities);
        $this->expectException(ValidationException::class);
        app(SaveFollowUp::class)->handle([...$form, 'version' => $task->version], $task->id);
    }

    public function test_completion_creates_one_linked_next_action_and_history(): void
    {
        $f = $this->fixture();
        $task = app(SaveFollowUp::class)->handle($this->form($f));
        $this->actingAs($f['source']->user);
        $result = ['outcome' => 'not_reached', 'result_note' => 'پاسخ نداد', 'next_title' => 'تماس مجدد', 'next_due_date' => Jalalian::fromCarbon(now('Asia/Tehran')->addDay())->format('Y/m/d')];
        app(CompleteFollowUp::class)->handle($task->id, null, $result);
        app(CompleteFollowUp::class)->handle($task->id, null, $result);
        $task->refresh();
        $this->assertSame('done', $task->status);
        $this->assertSame('not_reached', $task->outcome);
        $next = FollowUp::where('parent_follow_up_id', $task->id)->sole();
        $this->assertSame($f['source']->user_id, $next->assigned_user_id);
        $this->assertSame($f['source']->user_id, $next->user_id);
        $this->assertDatabaseCount('follow_ups', 2);
        $this->assertSame(1, $task->activities()->where('event', 'completed')->count());
        $this->expectException(ValidationException::class);
        app(CompleteFollowUp::class)->handle($task->id, null, ['outcome' => 'completed']);
    }

    public function test_failed_next_action_does_not_complete_original(): void
    {
        $f = $this->fixture();
        $task = app(SaveFollowUp::class)->handle($this->form($f));
        try {
            app(CompleteFollowUp::class)->handle($task->id, null, ['outcome' => 'not_reached', 'next_title' => 'تماس مجدد', 'next_due_date' => '1405/12/30']);
            $this->fail('Invalid next date was accepted');
        } catch (ValidationException) {
            $this->assertSame('open', $task->fresh()->status);
            $this->assertDatabaseCount('follow_ups', 1);
        }
    }

    public function test_transfer_requires_explicit_open_task_policy(): void
    {
        $f = $this->fixture();
        app(SaveFollowUp::class)->handle($this->form($f));
        try {
            app(RecordTransfer::class)->handle('customers', [$f['customer']->id], $f['target']->id, 'توزیع');
            $this->fail('Missing policy was accepted');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('followUpPolicy', $exception->errors());
            $this->assertSame($f['source']->id, $f['customer']->fresh()->assigned_employee_id);
            $this->assertDatabaseCount('transfer_documents', 0);
        }
    }

    public function test_transfer_moves_open_tasks_only_and_repeated_request_returns_same_document(): void
    {
        $f = $this->fixture();
        $task = app(SaveFollowUp::class)->handle($this->form($f));
        $done = FollowUp::create(['customer_id' => $f['customer']->id, 'user_id' => $f['source']->user_id, 'title' => 'گذشته', 'due_at' => now(), 'status' => 'done', 'completed_at' => now()]);
        $sale = Sale::create(['request_token' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'customer_id' => $f['customer']->id, 'customer_name' => 'مشتری چرخه', 'warehouse_id' => Warehouse::create(['name' => 'انبار'])->id, 'user_id' => $f['source']->user_id, 'channel' => 'direct', 'payment_method' => 'cash', 'total_toman' => 100]);
        $sale->forceFill(['assigned_employee_id' => $f['source']->id])->save();
        $before = $sale->fresh()->getAttributes();
        $token = (string) Str::uuid();
        $document = app(RecordTransfer::class)->handle('customers', [$f['customer']->id], $f['target']->id, 'توزیع', [], $f['source']->id, 'transfer', $token);
        $again = app(RecordTransfer::class)->handle('customers', [$f['customer']->id], $f['target']->id, 'توزیع', [], $f['source']->id, 'transfer', $token);
        $this->assertSame($document->id, $again->id);
        $this->assertSame($f['target']->user_id, $task->fresh()->assigned_user_id);
        $this->assertSame($f['manager']->user_id, $task->fresh()->user_id);
        $this->assertSame($f['source']->user_id, $done->fresh()->assigned_user_id);
        $this->assertSame($before, $sale->fresh()->getAttributes());
        $this->assertSame(1, $document->follow_up_count);
        $this->assertDatabaseCount('transfer_documents', 1);
        $this->actingAs($f['target']->user);
        Livewire::test(FollowUpsPage::class)->assertSee('تماس بعدی');
        $this->assertSame(1, app(DailyFollowUpReminder::class)->claim()['total_count']);
    }

    public function test_retained_task_has_narrow_access_without_opening_customer_profile_or_sales(): void
    {
        $f = $this->fixture();
        $task = app(SaveFollowUp::class)->handle($this->form($f));
        app(RecordTransfer::class)->handle('customers', [$f['customer']->id], $f['target']->id, 'حفظ مسئول', [], $f['source']->id, 'retain', (string) Str::uuid());
        $this->actingAs($f['source']->user);
        $this->assertTrue(FollowUp::visible()->whereKey($task->id)->exists());
        $this->assertFalse(app(CustomerDirectory::class)->visible()->whereKey($f['customer']->id)->exists());
        $this->get('/panel/customers/'.$f['customer']->id)->assertNotFound();
        Livewire::test(FollowUpsPage::class)->assertSee('تماس بعدی');
        app(CompleteFollowUp::class)->handle($task->id, null, ['outcome' => 'completed']);
        $this->assertSame('done', $task->fresh()->status);
        $this->actingAs($f['target']->user);
        $this->assertFalse(FollowUp::visible()->whereKey($task->id)->exists());
    }

    public function test_unavailable_assignee_or_outside_team_cannot_receive_followup(): void
    {
        $f = $this->fixture();
        $this->expectException(HttpException::class);
        app(SaveFollowUp::class)->handle([...$this->form($f), 'assigned_user_id' => $f['outsider']->user_id]);
    }

    public function test_disabled_crm_does_not_allow_mutation_or_silently_orphan_open_tasks(): void
    {
        $f = $this->fixture();
        $task = app(SaveFollowUp::class)->handle($this->form($f));
        config(['vira.modules.Crm.enabled' => false]);
        try {
            app(CompleteFollowUp::class)->handle($task->id);
            $this->fail('Disabled CRM accepted mutation');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
        try {
            app(RecordTransfer::class)->handle('customers', [$f['customer']->id], $f['target']->id, 'توزیع', [], null, 'transfer');
            $this->fail('Frozen tasks were silently orphaned');
        } catch (ValidationException) {
            $this->assertSame($f['source']->id, $f['customer']->fresh()->assigned_employee_id);
        }
    }

    public function test_transfer_search_understands_display_invoice_number(): void
    {
        $f = $this->fixture();
        $sale = Sale::create(['request_token' => (string) Str::uuid(), 'request_hash' => str_repeat('b', 64), 'customer_id' => $f['customer']->id, 'customer_name' => 'مشتری چرخه', 'warehouse_id' => Warehouse::create(['name' => 'انبار'])->id, 'user_id' => $f['source']->user_id, 'channel' => 'direct', 'payment_method' => 'cash', 'total_toman' => 100]);
        $sale->forceFill(['assigned_employee_id' => $f['source']->id])->save();
        Livewire::test(TransfersPage::class)->call('openTransferModal', 'sales')->set('sourceId', (string) $f['source']->id)->set('recordSearch', (string) $sale->invoice_number)->call('toggleRecord', $sale->id)->assertSet('selected', [$sale->id]);
    }

    public function test_read_only_and_foreign_users_cannot_mutate_or_open_task_history(): void
    {
        $f = $this->fixture();
        $task = app(SaveFollowUp::class)->handle($this->form($f));
        $this->actingAs($f['source']->user);
        $f['source']->user->revokePermissionTo('crm.manage');
        Livewire::test(FollowUpsPage::class)->call('showActivity', $task->id)->assertSee('سابقه و نتیجه پیگیری');
        Livewire::test(FollowUpsPage::class)->call('beginCompletion', $task->id)->assertForbidden();
        try {
            app(SaveFollowUp::class)->handle($this->form($f));
            $this->fail('Read-only user created a task');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->actingAs($f['outsider']->user);
        Livewire::test(FollowUpsPage::class)->call('showActivity', $task->id)->assertNotFound();
        Livewire::test(FollowUpsPage::class)->call('beginCompletion', $task->id)->assertNotFound();
    }

    public function test_completion_modal_preserves_invalid_next_action_then_creates_linked_task(): void
    {
        $f = $this->fixture();
        $task = app(SaveFollowUp::class)->handle($this->form($f));
        $this->actingAs($f['source']->user);
        $page = Livewire::test(FollowUpsPage::class)->call('beginCompletion', $task->id)
            ->set('completionForm.outcome', 'not_reached')->set('completionForm.next_title', 'یادآوری دوباره')
            ->call('submitCompletion')->assertHasErrors('completionForm.next_due_date')->assertSet('completingFollowUpId', $task->id);
        $page->set('completionForm.next_due_date', Jalalian::fromCarbon(now('Asia/Tehran')->addDay())->format('Y/m/d'))
            ->call('submitCompletion')->assertHasNoErrors()->assertSet('completingFollowUpId', null)->assertSee('یادآوری دوباره');
        $this->assertSame('done', $task->fresh()->status);
    }

    public function test_stale_completion_and_customer_change_are_rejected_without_overwriting_work(): void
    {
        $f = $this->fixture();
        $form = $this->form($f);
        $task = app(SaveFollowUp::class)->handle($form);
        $version = $task->version;
        app(SaveFollowUp::class)->handle([...$form, 'title' => 'موضوع جدید', 'version' => $version], $task->id);
        try {
            app(CompleteFollowUp::class)->handle($task->id, null, ['version' => $version]);
            $this->fail('Stale completion was accepted');
        } catch (ValidationException) {
            $this->assertSame('open', $task->fresh()->status);
        }
        $other = Customer::create(['name' => 'مشتری دیگر', 'mobile' => '09121112234']);
        try {
            app(SaveFollowUp::class)->handle([...$form, 'customer_id' => $other->id, 'version' => $task->fresh()->version], $task->id);
            $this->fail('Existing task customer was replaced');
        } catch (ValidationException) {
            $this->assertSame($f['customer']->id, $task->fresh()->customer_id);
            $this->assertSame('موضوع جدید', $task->fresh()->title);
        }
    }

    public function test_transfer_preview_policy_and_document_are_connected_in_livewire(): void
    {
        $f = $this->fixture();
        $task = app(SaveFollowUp::class)->handle($this->form($f));
        $page = Livewire::test(TransfersPage::class)->call('openTransferModal')->set('sourceId', (string) $f['source']->id)
            ->set('targetId', (string) $f['target']->id)->set('recordSearch', 'مشتری چرخه')->call('toggleRecord', $f['customer']->id)
            ->assertSee('1 پیگیری باز')->set('reason', 'جابجایی')->call('submitTransfer')->assertHasErrors('followUpPolicy');
        $page->set('followUpPolicy', 'retain')->call('submitTransfer')->assertHasNoErrors()->assertSee('ادامه توسط مسئول فعلی با دسترسی محدود');
        $this->assertTrue($task->fresh()->retained_access);
        $this->assertDatabaseCount('transfer_documents', 1);
    }

    public function test_transfer_request_conflict_and_missing_recipient_permissions_roll_back_everything(): void
    {
        $f = $this->fixture();
        $task = app(SaveFollowUp::class)->handle($this->form($f));
        $f['target']->user->revokePermissionTo('crm.view');
        try {
            app(RecordTransfer::class)->handle('customers', [$f['customer']->id], $f['target']->id, 'توزیع', [], $f['source']->id, 'transfer', (string) Str::uuid());
            $this->fail('Unusable destination was accepted');
        } catch (ValidationException) {
            $this->assertDatabaseCount('transfer_documents', 0);
            $this->assertSame($f['source']->id, $f['customer']->fresh()->assigned_employee_id);
        }
        $f['target']->user->givePermissionTo('crm.view');
        $token = (string) Str::uuid();
        app(RecordTransfer::class)->handle('customers', [$f['customer']->id], $f['target']->id, 'توزیع', [], $f['source']->id, 'retain', $token);
        try {
            app(RecordTransfer::class)->handle('customers', [$f['customer']->id], $f['target']->id, 'داده متفاوت', [], $f['source']->id, 'transfer', $token);
            $this->fail('Conflicting retry was accepted');
        } catch (ValidationException) {
            $this->assertDatabaseCount('transfer_documents', 1);
            $this->assertSame($f['source']->user_id, $task->fresh()->assigned_user_id);
        }
    }

    public function test_manager_cannot_reassign_outside_team_tasks_via_customer_transfer(): void
    {
        $f = $this->fixture();
        FollowUp::create(['customer_id' => $f['customer']->id, 'user_id' => $f['outsider']->user_id, 'title' => 'پیگیری بیرون تیم', 'due_at' => now()]);
        try {
            app(RecordTransfer::class)->handle('customers', [$f['customer']->id], $f['target']->id, 'توزیع', [], $f['source']->id, 'transfer');
            $this->fail('Foreign task was reassigned');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('followUpPolicy', $exception->errors());
            $this->assertDatabaseCount('transfer_documents', 0);
        }
    }

    public function test_completed_history_is_immutable_and_dates_use_tehran_midnight(): void
    {
        $f = $this->fixture();
        $form = [...$this->form($f), 'due_date' => '1405/09/20'];
        $task = app(SaveFollowUp::class)->handle($form);
        $this->assertSame('2026-12-10 20:30:00', $task->due_at->copy()->utc()->format('Y-m-d H:i:s'));
        app(CompleteFollowUp::class)->handle($task->id);
        $this->expectException(ValidationException::class);
        app(SaveFollowUp::class)->handle([...$form, 'version' => $task->fresh()->version], $task->id);
    }

    public function test_upgrade_backfills_legacy_responsibility_without_inventing_results_or_history(): void
    {
        $f = $this->fixture();
        $migration = require base_path('Modules/Crm/database/migrations/2026_12_11_000001_add_follow_up_workflow.php');
        $migration->down();
        $id = DB::table('follow_ups')->insertGetId(['customer_id' => $f['customer']->id, 'user_id' => $f['source']->user_id, 'title' => 'سابقه قدیمی', 'due_at' => now(), 'status' => 'done', 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $migration->up();
        $task = FollowUp::findOrFail($id);
        $this->assertSame($f['source']->user_id, $task->assigned_user_id);
        $this->assertSame($f['source']->user_id, $task->user_id);
        $this->assertSame('done', $task->status);
        $this->assertNull($task->outcome);
        $this->assertDatabaseCount('follow_up_activities', 0);
    }
}
