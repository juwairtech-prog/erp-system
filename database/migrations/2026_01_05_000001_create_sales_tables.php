<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // أقصى خصم يعطيه صاحب الدور عن السعر المسجل. مدير النظام بلا حد.
        Schema::table('roles', fn (Blueprint $t) => $t->decimal('max_discount', 5, 2)->default(0));

        // السعر بعملة الفرع وقبل الضريبة
        Schema::create('item_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->decimal('retail', 18, 4)->nullable();
            $t->decimal('wholesale', 18, 4)->nullable();
            $t->timestamps();
            $t->unique(['branch_id', 'item_id']);
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150)->unique();
            $t->string('phone', 30)->nullable();
            $t->string('tax_number', 30)->nullable();
            $t->string('address')->nullable();
            $t->string('price_type', 10)->default('retail');
            $t->unsignedSmallInteger('credit_days')->default(0);
            $t->decimal('credit_limit', 18, 2)->nullable();
            $t->char('credit_currency', 3)->nullable();
            $t->string('notes')->nullable();
            // العميل النقدي: يدفع كامل الفاتورة عند البيع
            $t->boolean('is_cash')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->foreign('credit_currency')->references('code')->on('currencies');
        });
        DB::table('customers')->insert(['name' => 'عميل نقدي', 'is_cash' => true, 'created_at' => now(), 'updated_at' => now()]);

        $header = function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('customer_id')->constrained()->restrictOnDelete();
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

        // عرض السعر وطلب البيع مستند واحد، يتحول من عرض إلى طلب عند الاعتماد
        Schema::create('sales_orders', function (Blueprint $t) use ($header) {
            $header($t);
            $t->string('status', 10)->default('quote');
            $t->date('valid_until')->nullable();
            $t->decimal('total', 18, 2)->default(0);
            $t->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
        });
        Schema::create('sales_order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('unit_price', 18, 4);
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->decimal('delivered_quantity', 18, 3)->default(0);
        });

        Schema::create('deliveries', function (Blueprint $t) use ($header) {
            $header($t);
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('sales_order_id')->nullable()->constrained()->restrictOnDelete();
            $t->decimal('value', 18, 2)->default(0);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
        });
        Schema::create('delivery_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('delivery_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sales_order_line_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('unit_price', 18, 4);
            $t->decimal('discount_percent', 5, 2)->default(0);
            // التكلفة بعملة الفرع وقت خروج البضاعة
            $t->decimal('value', 18, 2)->default(0);
            $t->decimal('invoiced_quantity', 18, 3)->default(0);
            $t->decimal('invoiced_value', 18, 2)->default(0);
        });

        Schema::create('sales_invoices', function (Blueprint $t) use ($header) {
            $header($t);
            $t->date('due_date');
            $t->decimal('subtotal', 18, 2);
            $t->decimal('discount', 18, 2)->default(0);
            $t->decimal('tax', 18, 2)->default(0);
            $t->decimal('total', 18, 2);
            $t->decimal('returned', 18, 2)->default(0);
            $t->decimal('paid', 18, 2)->default(0);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->index(['branch_id', 'due_date']);
            $t->index(['branch_id', 'date']);
        });
        Schema::create('sales_invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('delivery_line_id')->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('unit_price', 18, 4);
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->decimal('tax_rate', 5, 2)->default(0);
            $t->decimal('net', 18, 2);
            $t->decimal('tax', 18, 2);
            // الصافي والتكلفة بعملة الفرع، لتقارير الربح
            $t->decimal('base_net', 18, 2);
            $t->decimal('cost', 18, 2);
            $t->decimal('returned_quantity', 18, 3)->default(0);
            $t->decimal('returned_net', 18, 2)->default(0);
            $t->decimal('returned_tax', 18, 2)->default(0);
            $t->decimal('returned_base_net', 18, 2)->default(0);
            $t->decimal('returned_cost', 18, 2)->default(0);
        });

        Schema::create('sales_returns', function (Blueprint $t) use ($header) {
            $header($t);
            $t->foreignId('sales_invoice_id')->constrained()->restrictOnDelete();
            $t->decimal('net', 18, 2);
            $t->decimal('tax', 18, 2);
            $t->decimal('total', 18, 2);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->index(['branch_id', 'date']);
        });
        Schema::create('sales_return_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sales_invoice_line_id')->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('net', 18, 2);
            $t->decimal('tax', 18, 2);
            $t->decimal('base_net', 18, 2);
            $t->decimal('cost', 18, 2);
        });

        Schema::create('customer_receipts', function (Blueprint $t) use ($header) {
            $header($t);
            $t->foreignId('account_id')->constrained()->restrictOnDelete();
            $t->decimal('amount', 18, 2);
            $t->string('reference', 60)->nullable();
            $t->string('status', 10)->default('posted');
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
        });
        Schema::create('customer_receipt_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_receipt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sales_invoice_id')->constrained()->restrictOnDelete();
            $t->decimal('amount', 18, 2);
        });
        // رد مبلغ زائد للعميل، مثل قيمة مرتجع سبق سدادها
        Schema::create('customer_refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('customer_receipt_id')->constrained()->restrictOnDelete();
            $t->string('number', 30);
            $t->date('date');
            $t->decimal('exchange_rate', 18, 8)->default(1);
            $t->decimal('amount', 18, 2);
            $t->foreignId('account_id')->constrained()->restrictOnDelete();
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->unique(['branch_id', 'number']);
        });
    }

    public function down(): void
    {
        foreach (['customer_refunds', 'customer_receipt_allocations', 'customer_receipts', 'sales_return_lines', 'sales_returns', 'sales_invoice_lines', 'sales_invoices', 'delivery_lines', 'deliveries', 'sales_order_lines', 'sales_orders', 'customers', 'item_prices'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('roles', fn (Blueprint $t) => $t->dropColumn('max_discount'));
    }
};
