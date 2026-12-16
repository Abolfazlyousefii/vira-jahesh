<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_feature_switches', function (Blueprint $table) {
            $table->string('feature', 40)->primary();
            $table->boolean('enabled')->default(true);
        });
        foreach (['library', 'templates', 'matrix', 'compatibility'] as $feature) {
            DB::table('catalog_feature_switches')->insert(compact('feature'));
        }
        Schema::create('catalog_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('name', 100);
            $table->unique(['kind', 'name']);
            $table->foreignId('parent_id')->nullable()->constrained('catalog_definitions')->restrictOnDelete();
            $table->string('type', 20)->nullable();
            foreach (['values', 'axes', 'specs'] as $key) {
                $table->json($key)->nullable();
            }
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
        foreach (['products', 'product_groups'] as $source) {
            Schema::table($source, function (Blueprint $table) use ($source) {
                $table->json('specs')->nullable();
                if ($source === 'products') {
                    $table->text('aliases')->nullable();
                }
            });
            foreach (['category', 'brand', 'unit'] as $kind) {
                foreach (DB::table($source)->whereNotNull($kind)->where($kind, '<>', '')->distinct()->pluck($kind) as $name) {
                    DB::table('catalog_definitions')->insertOrIgnore(['name' => $name, 'kind' => $kind, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['specs', 'aliases']));
        Schema::table('product_groups', fn (Blueprint $t) => $t->dropColumn('specs'));
        Schema::dropIfExists('catalog_definitions');
        Schema::dropIfExists('catalog_feature_switches');
    }
};
