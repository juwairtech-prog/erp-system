<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->char('locale', 2)->default('ar'));

        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('name', 40)->unique();
        });
        DB::table('units')->insert(array_map(fn ($n) => ['name' => $n], ['حبة', 'طقم', 'زوج', 'علبة', 'كرتون', 'لتر', 'كيلوجرام', 'متر']));

        Schema::create('item_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
        });

        Schema::create('items', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('code_key', 40)->index();
            $t->string('name', 150)->index();
            $t->string('barcode', 40)->nullable()->unique();
            $t->string('brand', 60)->nullable();
            $t->foreignId('category_id')->nullable()->constrained('item_categories')->restrictOnDelete();
            $t->foreignId('unit_id')->constrained()->restrictOnDelete();
            $t->decimal('reorder_level', 18, 3)->default(0);
            $t->string('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('item_numbers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->string('number', 60);
            $t->string('number_key', 60)->index();
            $t->string('brand', 60)->nullable();
        });
        Schema::create('item_vehicles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->string('make', 60);
            $t->string('model', 60)->nullable();
            $t->unsignedSmallInteger('year_from')->nullable();
            $t->unsignedSmallInteger('year_to')->nullable();
            $t->index(['make', 'model']);
        });
        Schema::create('item_attributes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('value', 120);
        });
        Schema::create('item_alternatives', function (Blueprint $t) {
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('alternative_id')->constrained('items')->cascadeOnDelete();
            $t->primary(['item_id', 'alternative_id']);
        });

        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->string('name', 80);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['branch_id', 'name']);
        });
        foreach (DB::table('branches')->pluck('id') as $id) {
            DB::table('warehouses')->insert(['branch_id' => $id, 'name' => 'المستودع الرئيسي', 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::create('stock_balances', function (Blueprint $t) {
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3)->default(0);
            $t->decimal('value', 18, 2)->default(0);
            $t->primary(['warehouse_id', 'item_id']);
        });

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->date('date');
            $t->string('type', 20);
            $t->decimal('quantity', 18, 3);
            $t->decimal('value', 18, 2);
            $t->decimal('balance_quantity', 18, 3);
            $t->decimal('balance_value', 18, 2);
            $t->string('document_type', 40);
            $t->unsignedBigInteger('document_id');
            $t->string('document_number', 30);
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['item_id', 'warehouse_id', 'id']);
            $t->index(['document_type', 'document_id']);
        });

        Schema::create('stock_adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->string('number', 30);
            $t->string('type', 3);
            $t->date('date');
            $t->foreignId('account_id')->constrained()->restrictOnDelete();
            $t->string('notes')->nullable();
            $t->decimal('total', 18, 2)->default(0);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->unique(['branch_id', 'type', 'number']);
        });
        Schema::create('stock_adjustment_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('value', 18, 2);
        });

        Schema::create('stock_transfers', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
            $t->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $t->foreignId('from_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $t->foreignId('to_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $t->string('status', 10)->default('sent');
            $t->date('date');
            $t->date('closed_date')->nullable();
            $t->string('notes')->nullable();
            $t->decimal('total', 18, 2)->default(0);
            $t->foreignId('sent_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('received_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('stock_transfer_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('value', 18, 2);
        });

        Schema::create('stock_counts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->string('number', 30)->nullable();
            $t->string('status', 10)->default('draft');
            $t->date('date');
            $t->string('notes')->nullable();
            $t->decimal('total', 18, 2)->default(0);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['branch_id', 'number']);
        });
        Schema::create('stock_count_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('system_quantity', 18, 3)->default(0);
            $t->decimal('counted_quantity', 18, 3)->nullable();
            $t->decimal('value', 18, 2)->default(0);
            $t->unique(['stock_count_id', 'item_id']);
        });
    }

    public function down(): void
    {
        foreach (['stock_count_lines', 'stock_counts', 'stock_transfer_lines', 'stock_transfers', 'stock_adjustment_lines', 'stock_adjustments', 'stock_movements', 'stock_balances', 'warehouses', 'item_alternatives', 'item_attributes', 'item_vehicles', 'item_numbers', 'items', 'item_categories', 'units'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('locale'));
    }
};
