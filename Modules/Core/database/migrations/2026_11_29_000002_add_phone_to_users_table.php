<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone', 20)->nullable();
        });

        $employees = Schema::hasTable('employees')
            ? DB::table('employees')->whereNotNull('user_id')->whereNotNull('phone')->get(['user_id', 'phone'])->keyBy('user_id')
            : collect();

        $used = [];
        foreach (DB::table('users')->orderBy('id')->get(['id', 'email']) as $user) {
            $candidate = null;

            if (preg_match('/^(09[0-9]{9})@vira\.local$/', (string) $user->email, $matches)) {
                $candidate = $matches[1];
            } elseif (isset($employees[$user->id])) {
                $candidate = $employees[$user->id]->phone;
            }

            if (! $candidate) {
                continue;
            }

            $digits = strtr((string) $candidate, [
                '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            ]);
            $digits = preg_replace('/\D+/', '', $digits) ?? '';

            if (str_starts_with($digits, '0098')) {
                $digits = '0'.substr($digits, 4);
            } elseif (str_starts_with($digits, '98') && strlen($digits) === 12) {
                $digits = '0'.substr($digits, 2);
            } elseif (strlen($digits) === 10 && str_starts_with($digits, '9')) {
                $digits = '0'.$digits;
            }

            if (preg_match('/^09[0-9]{9}$/', $digits) !== 1 || isset($used[$digits])) {
                continue;
            }

            DB::table('users')->where('id', $user->id)->update(['phone' => $digits]);
            $used[$digits] = true;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['phone']);
            $table->dropColumn('phone');
        });
    }
};
