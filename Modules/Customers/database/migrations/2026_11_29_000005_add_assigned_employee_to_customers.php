<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->foreignId('assigned_employee_id')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();

            $table->index(
                ['assigned_employee_id', 'id'],
                'customers_assigned_employee_id_id_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropIndex('customers_assigned_employee_id_id_index');
            $table->dropForeign(['assigned_employee_id']);
            $table->dropColumn('assigned_employee_id');
        });
    }
};
