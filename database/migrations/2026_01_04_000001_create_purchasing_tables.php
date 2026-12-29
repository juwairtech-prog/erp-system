<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // نسبة الضريبة بتاريخ سريان: تغييرها لا يمس المستندات السابقة
        Schema::create('tax_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->decimal('rate', 5, 2);
            $t->date('effective_date');
            $t->timestamps();
            $t->unique(['branch_id', 'effective_date']);
        });
        foreach (DB::table('branches')->get(['id', 'tax_rate']) as $b) {
            DB::table('tax_rates')->insert(['branch_id' => $b->id, 'rate' => $b->tax_rate, 'effective_date' => '2000-01-01', 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::table('items', fn (Blueprint $t) => $t->boolean('is_taxable')->default(true));
        Schema::table('journal_lines', function (Blueprint $t) {
            $t->string('party_type', 20)->nullable();
            $t->unsignedBigInteger('party_id')->nullable();
            $t->index(['party_type', 'party_id', 'account_id']);
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150)->unique();
            $t->string('phone', 30)->nullable();
            $t->string('tax_number', 30)->nullable();
            $t->string('address')->nullable();
            $t->unsignedSmallInteger('credit_days')->default(0);
            $t->string('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        $header = function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->string('number', 30);
            $t->date('date');
            $t->char('currency_code', 3);
            $t->decimal('exchange_rate', 18, 8)->default(1);
            $t->string('notes')->nullable();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->unique(['branch_id', 'number']);
            $t->foreign('currency_code')->references('code')->on('currencies');
        };

        Schema::create('purchase_orders', function (Blueprint $t) use ($header) {
            $header($t);
            $t->string('status', 10)->default('draft');
            $t->date('expected_date')->nullable();
            $t->decimal('total', 18, 2)->default(0);
            $t->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
        });
        Schema::create('purchase_order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('unit_price', 18, 4);
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->decimal('received_quantity', 18, 3)->default(0);
        });

        Schema::create('goods_receipts', function (Blueprint $t) use ($header) {
            $header($t);
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('purchase_order_id')->nullable()->constrained()->restrictOnDelete();
            $t->decimal('value', 18, 2)->default(0);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
        });
        Schema::create('goods_receipt_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_line_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('unit_price', 18, 4);
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->decimal('value', 18, 2);
            $t->decimal('invoiced_quantity', 18, 3)->default(0);
            $t->decimal('invoiced_value', 18, 2)->default(0);
        });

        Schema::create('purchase_invoices', function (Blueprint $t) use ($header) {
            $header($t);
            $t->string('supplier_number', 60);
            $t->date('due_date');
            $t->decimal('subtotal', 18, 2);
            $t->decimal('discount', 18, 2)->default(0);
            $t->decimal('tax', 18, 2)->default(0);
            $t->decimal('total', 18, 2);
            $t->decimal('returned', 18, 2)->default(0);
            $t->decimal('paid', 18, 2)->default(0);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->unique(['supplier_id', 'supplier_number']);
            $t->index(['branch_id', 'due_date']);
        });
        Schema::create('purchase_invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('goods_receipt_line_id')->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('unit_price', 18, 4);
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->decimal('tax_rate', 5, 2)->default(0);
            $t->decimal('net', 18, 2);
            $t->decimal('tax', 18, 2);
            $t->decimal('returned_quantity', 18, 3)->default(0);
            $t->decimal('returned_net', 18, 2)->default(0);
            $t->decimal('returned_tax', 18, 2)->default(0);
        });

        Schema::create('purchase_returns', function (Blueprint $t) use ($header) {
            $header($t);
            $t->foreignId('purchase_invoice_id')->constrained()->restrictOnDelete();
            $t->decimal('net', 18, 2);
            $t->decimal('tax', 18, 2);
            $t->decimal('total', 18, 2);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
        });
        Schema::create('purchase_return_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_invoice_line_id')->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('net', 18, 2);
            $t->decimal('tax', 18, 2);
        });

        // شحن وجمارك وغيرها، تُوزَّع على أصناف الاستلام حسب قيمتها
        Schema::create('landed_costs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('goods_receipt_id')->constrained()->restrictOnDelete();
            $t->string('number', 30);
            $t->date('date');
            $t->string('description');
            $t->decimal('amount', 18, 2);
            $t->decimal('tax', 18, 2)->default(0);
            $t->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('account_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->unique(['branch_id', 'number']);
        });

        Schema::create('supplier_payments', function (Blueprint $t) use ($header) {
            $header($t);
            $t->foreignId('account_id')->constrained()->restrictOnDelete();
            $t->decimal('amount', 18, 2);
            $t->string('reference', 60)->nullable();
            $t->string('status', 10)->default('posted');
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
        });
        Schema::create('supplier_payment_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_payment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_invoice_id')->constrained()->restrictOnDelete();
            $t->decimal('amount', 18, 2);
        });
    }

    public function down(): void
    {
        foreach (['supplier_payment_allocations', 'supplier_payments', 'landed_costs', 'purchase_return_lines', 'purchase_returns', 'purchase_invoice_lines', 'purchase_invoices', 'goods_receipt_lines', 'goods_receipts', 'purchase_order_lines', 'purchase_orders', 'suppliers', 'tax_rates'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('journal_lines', function (Blueprint $t) {
            $t->dropIndex(['party_type', 'party_id', 'account_id']);
            $t->dropColumn(['party_type', 'party_id']);
        });
        Schema::table('items', fn (Blueprint $t) => $t->dropColumn('is_taxable'));
    }
};
