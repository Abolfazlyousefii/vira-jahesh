<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BackfillParties extends Command
{
    protected $signature = 'vira:parties:backfill {--apply : ثبت پیوندها پس از بررسی پیش‌نمایش و پشتیبان‌گیری}';

    protected $description = 'پیش‌نمایش یا ساخت هویت مستقل برای مشتریان و تأمین‌کنندگان قبلی';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $tables = array_filter(['customers', 'suppliers'], fn ($table) => Schema::hasTable($table));
        if ($apply && (! Schema::hasTable('parties') || array_filter($tables, fn ($table) => ! Schema::hasColumn($table, 'party_id')))) {
            $this->error('ابتدا مهاجرت ساختار اشخاص را اجرا کنید.');

            return self::FAILURE;
        }

        $rows = [];
        foreach ($tables as $table) {
            $all = DB::table($table)->count();
            $linked = Schema::hasColumn($table, 'party_id') ? DB::table($table)->whereNotNull('party_id')->count() : 0;
            $rows[] = [$table === 'customers' ? 'مشتریان' : 'تأمین‌کنندگان', $all, $linked, $all - $linked];
        }
        $this->table(['پرونده', 'کل', 'متصل', 'در انتظار اتصال'], $rows);

        if (count($tables) === 2) {
            $candidates = DB::table('suppliers')->whereExists(fn ($q) => $q->selectRaw('1')->from('customers')
                ->where(fn ($match) => $match->whereColumn('customers.name', 'suppliers.name')
                    ->orWhereColumn('customers.mobile', 'suppliers.phone')))->count();
            $this->line("برخورد احتمالی با تطابق دقیق نام یا شماره: {$candidates} تأمین‌کننده. این گزارش ادغام انجام نمی‌دهد.");
        }

        if (! $apply) {
            $this->info('پیش‌نمایش کامل شد. هیچ پیوندی ثبت نشد.');

            return self::SUCCESS;
        }

        foreach ($tables as $table) {
            $count = 0;
            DB::table($table)->whereNull('party_id')->select('id')->chunkById(100, function ($batch) use ($table, &$count): void {
                $count += DB::transaction(function () use ($batch, $table): int {
                    $profiles = DB::table($table)->whereIn('id', $batch->pluck('id'))->whereNull('party_id')->orderBy('id')->lockForUpdate()->get();
                    foreach ($profiles as $profile) {
                        $id = DB::table('parties')->insertGetId([
                            'name' => $profile->name,
                            'kind' => $table === 'customers' && in_array($profile->customer_type, ['person', 'business'], true) ? $profile->customer_type : null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        DB::table($table)->where('id', $profile->id)->update(['party_id' => $id]);
                    }

                    return $profiles->count();
                }, 3);
            });
            $this->info(($table === 'customers' ? 'مشتریان' : 'تأمین‌کنندگان')." · {$count} پیوند ثبت شد.");
        }

        return self::SUCCESS;
    }
}
