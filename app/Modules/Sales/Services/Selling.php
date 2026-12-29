<?php

namespace App\Modules\Sales\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\Amounts;
use App\Modules\Accounting\Services\Journal;
use App\Modules\Accounting\Services\PostsDocuments;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\Stock;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\CustomerReceipt;
use App\Modules\Sales\Models\CustomerRefund;
use App\Modules\Sales\Models\Delivery;
use App\Modules\Sales\Models\DeliveryLine;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Models\SalesReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * دورة البيع: تسليم ثم فاتورة ثم تحصيل.
 * التسليم: تكلفة المبيعات / المخزون. الفاتورة: العملاء / المبيعات والضريبة.
 */
class Selling
{
    use PostsDocuments;

    private const ERROR_KEY = 'sale';

    public function __construct(private Stock $stock, private Journal $journal, private DocumentNumber $numbers, private CurrentBranch $current, private PriceGuard $guard) {}

    public function saveOrder(User $user, Branch $branch, array $header, array $lines, ?SalesOrder $order = null): SalesOrder
    {
        return $this->run(function () use ($user, $branch, $header, $lines, $order) {
            $this->begin($branch->id);
            if ($order) {
                $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
                $this->ensure($order->status === 'quote', __('الطلب معتمد، ولا يمكن تعديله.'));
            }
            $isNew = ! $order;
            $order ??= new SalesOrder(['branch_id' => $branch->id, 'user_id' => $user->id, 'number' => $this->numbers->next($branch, 'sales_order', (int) substr($header['date'], 0, 4))]);
            $order->fill($header + ['total' => (string) Amounts::sum(array_map(Amounts::net(...), $lines))])->save();
            if (! $isNew) {
                $order->lines()->delete();
            }
            $order->lines()->createMany(array_map(fn ($l) => ['item_id' => $l['item_id'], 'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'], 'discount_percent' => $l['discount_percent'] ?? 0], $lines));
            AuditLogger::log($isNew ? 'created' : 'updated', $order, [], $branch->id);

            return $order;
        });
    }

    /** اعتماد العرض يحوله إلى طلب، ويثبت أسعاره وخصوماته لمن يصدر الفاتورة بعده. */
    public function setOrderStatus(User $user, SalesOrder $order, string $status): void
    {
        $this->run(function () use ($user, $order, $status) {
            $this->begin($order->branch_id);
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $allowed = ['quote' => ['approved', 'closed'], 'approved' => ['closed']][$order->status] ?? [];
            $this->ensure(in_array($status, $allowed, true), __('حالة الطلب لا تسمح بهذا الإجراء.'));
            if ($status === 'approved') {
                $rate = $this->rate($order->branch, $order->currency_code, now()->format('Y-m-d'), null);
                $costs = DB::table('stock_balances')->where('branch_id', $order->branch_id)->whereIn('item_id', $order->lines->pluck('item_id'))->where('quantity', '>', 0)
                    ->groupBy('item_id')->selectRaw('item_id, SUM(value) as value, SUM(quantity) as quantity')->get()->keyBy('item_id');
                $this->guard->check($user, $order->branch, $order->customer, $rate, $order->lines->map(fn ($l) => [
                    'item_id' => $l->item_id, 'quantity' => $l->quantity, 'net' => Amounts::net($l->only('quantity', 'unit_price', 'discount_percent')), 'approved' => null,
                    'cost' => isset($costs[$l->item_id]) ? BigDecimal::of($costs[$l->item_id]->value)->multipliedBy($l->quantity)->dividedBy($costs[$l->item_id]->quantity, 2, RoundingMode::HalfUp) : null,
                ])->all());
            }
            $order->update(['status' => $status] + ($status === 'approved' ? ['approved_by' => $user->id] : []));
            AuditLogger::log($status, $order, [], $order->branch_id);
        });
    }

    /** @param array<int, string> $quantities كمية كل سطر من الطلب */
    public function deliverOrder(User $user, SalesOrder $order, Warehouse $warehouse, string $date, ?string $notes, array $quantities): Delivery
    {
        return $this->run(function () use ($user, $order, $warehouse, $date, $notes, $quantities) {
            $this->begin($order->branch_id);
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $this->ensure($order->status === 'approved', __('لا يُسلَّم إلا طلب معتمد.'));
            $this->ensure($warehouse->branch_id === $order->branch_id, __('المستودع لا يتبع فرع الطلب.'));

            $lines = [];
            foreach ($order->lines()->with('item')->get() as $line) {
                $quantity = BigDecimal::of($quantities[$line->id] ?? 0);
                if ($quantity->isZero()) {
                    continue;
                }
                $delivered = BigDecimal::of($line->delivered_quantity)->plus($quantity);
                $this->ensure($delivered->isLessThanOrEqualTo($line->quantity), __('الكمية المسلّمة من :v1 أكبر من المتبقي في الطلب.', ['v1' => $line->item->code]));
                $line->update(['delivered_quantity' => (string) $delivered]);
                $lines[] = ['quantity' => (string) $quantity, 'sales_order_line_id' => $line->id] + $line->only('item_id', 'unit_price', 'discount_percent');
            }
            $this->ensure($lines !== [], __('أدخل كمية مسلّمة لصنف واحد على الأقل.'));
            $delivery = $this->deliver($user, $warehouse, $order->customer_id, $date, $order->currency_code, $notes, $lines, $order->id);
            if ($order->lines()->whereColumn('delivered_quantity', '<', 'quantity')->doesntExist()) {
                $order->update(['status' => 'delivered']);
            }

            return $delivery;
        });
    }

    /** فاتورة مباشرة: تخرج البضاعة وتسجل الفاتورة، والتحصيل الفوري إن وُجد، معًا. */
    public function invoiceDirect(User $user, Warehouse $warehouse, array $header, array $lines, ?array $payment = null): SalesInvoice
    {
        return $this->run(function () use ($user, $warehouse, $header, $lines, $payment) {
            $this->begin($warehouse->branch_id);
            Customer::query()->lockForUpdate()->findOrFail($header['customer_id']);
            $branch = Branch::findOrFail($warehouse->branch_id);
            $header['exchange_rate'] = $this->rate($branch, $header['currency_code'], $header['date'], $header['exchange_rate'] ?? null);
            $rows = array_map(fn ($l) => ['item_id' => $l['item_id'], 'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'], 'discount_percent' => $l['discount_percent'] ?? 0], $lines);
            $delivery = $this->deliver($user, $warehouse, $header['customer_id'], $header['date'], $header['currency_code'], null, $rows);
            $ids = $delivery->lines()->pluck('id')->all();

            return $this->invoice($user, $branch, $header, array_map(fn ($l, $id) => ['delivery_line_id' => $id] + $l, $lines, $ids), $payment);
        });
    }

    /** فاتورة على بضاعة سُلّمت من قبل. */
    public function invoiceDeliveries(User $user, Branch $branch, array $header, array $lines, ?array $payment = null): SalesInvoice
    {
        return $this->run(function () use ($user, $branch, $header, $lines, $payment) {
            $this->begin($branch->id);
            Customer::query()->lockForUpdate()->findOrFail($header['customer_id']);
            $header['exchange_rate'] = $this->rate($branch, $header['currency_code'], $header['date'], $header['exchange_rate'] ?? null);

            return $this->invoice($user, $branch, $header, $lines, $payment);
        });
    }

    private function deliver(User $user, Warehouse $warehouse, int $customerId, string $date, string $currency, ?string $notes, array $lines, ?int $orderId = null): Delivery
    {
        $branch = Branch::query()->sharedLock()->findOrFail($warehouse->branch_id);
        $this->ensure($warehouse->is_active, __('المستودع موقوف.'));
        $this->journal->ensureOpen($branch, $date);
        $delivery = Delivery::create([
            'branch_id' => $branch->id, 'customer_id' => $customerId, 'warehouse_id' => $warehouse->id, 'sales_order_id' => $orderId, 'date' => $date, 'notes' => $notes,
            'currency_code' => $currency, 'user_id' => $user->id, 'number' => $this->numbers->next($branch, 'delivery', (int) substr($date, 0, 4)),
        ]);
        $rows = array_map(fn ($l) => $delivery->lines()->create($l), $lines);
        usort($rows, fn ($a, $b) => $a->item_id <=> $b->item_id);
        $total = BigDecimal::zero();
        foreach ($rows as $row) {
            $value = $this->stock->move($user, $warehouse, $row->item_id, BigDecimal::of($row->quantity)->negated(), null, $date, 'sale', $delivery);
            $row->update(['value' => (string) $value]);
            $total = $total->plus($value);
        }
        $delivery->update(['value' => (string) $total, 'journal_entry_id' => $this->record($user, $branch, $date, "تسليم بضاعة {$delivery->number}", $delivery, [$this->side('cogs', $total), $this->side('inventory', $total->negated())])]);
        AuditLogger::log('posted', $delivery, [], $branch->id);

        return $delivery;
    }

    private function invoice(User $user, Branch $branch, array $header, array $lines, ?array $payment): SalesInvoice
    {
        $rate = $header['exchange_rate'];
        $this->journal->ensureOpen($branch, $header['date']);
        // قفل العميل يمنع فاتورتين في اللحظة نفسها من تجاوز حد الائتمان معًا
        $customer = Customer::query()->lockForUpdate()->findOrFail($header['customer_id']);

        $discount = BigDecimal::of(($header['discount'] ?? null) ?: 0);
        $sums = Amounts::invoice($lines, $discount);
        $this->ensure($discount->isLessThanOrEqualTo($sums['subtotal']), __('الخصم أكبر من إجمالي الفاتورة.'));
        $this->ensure($sums['total']->isPositive(), __('إجمالي الفاتورة يجب أن يكون أكبر من صفر.'));
        // مجموع صافي السطور بعملة الفرع = دين العميل - الضريبة تمامًا
        $total = Amounts::base($sums['total'], $rate);
        $tax = Amounts::base($sums['tax'], $rate);
        $baseNets = Amounts::allocate($total->minus($tax), array_column($sums['lines'], 'net'));

        $invoice = SalesInvoice::create($header + [
            'branch_id' => $branch->id, 'user_id' => $user->id, 'number' => $this->numbers->next($branch, 'sales_invoice', (int) substr($header['date'], 0, 4)),
            'subtotal' => (string) $sums['subtotal'], 'tax' => (string) $sums['tax'], 'total' => (string) $sums['total'],
        ]);

        $order = array_keys($lines);
        usort($order, fn ($a, $b) => $lines[$a]['delivery_line_id'] <=> $lines[$b]['delivery_line_id']);
        $checks = [];
        foreach ($order as $i) {
            $line = $lines[$i];
            $source = DeliveryLine::query()->lockForUpdate()->with('delivery', 'item')->findOrFail($line['delivery_line_id']);
            $this->ensure($source->delivery->branch_id === $branch->id && $source->delivery->customer_id === $customer->id, __('التسليم لا يخص هذا العميل أو الفرع.'));
            $quantity = BigDecimal::of($line['quantity']);
            $invoiced = BigDecimal::of($source->invoiced_quantity)->plus($quantity);
            $this->ensure($invoiced->isLessThanOrEqualTo($source->quantity), __('كمية :v1 في الفاتورة أكبر من الكمية المسلّمة غير المفوترة.', ['v1' => $source->item->code]));

            // آخر فاتورة على السطر تأخذ باقي تكلفته كاملًا
            $cost = $invoiced->isEqualTo($source->quantity) ? BigDecimal::of($source->value)->minus($source->invoiced_value)
                : BigDecimal::of($source->value)->multipliedBy($quantity)->dividedBy($source->quantity, 2, RoundingMode::HalfUp);
            $source->update(['invoiced_quantity' => (string) $invoiced, 'invoiced_value' => (string) BigDecimal::of($source->invoiced_value)->plus($cost)]);
            $approved = $source->sales_order_line_id ? SalesOrderLine::findOrFail($source->sales_order_line_id) : null;
            $checks[] = ['item_id' => $source->item_id, 'quantity' => (string) $quantity, 'net' => $sums['lines'][$i]['net'], 'cost' => $cost,
                'approved' => $approved ? Amounts::net(['quantity' => (string) $quantity] + $approved->only('unit_price', 'discount_percent')) : null];
            $invoice->lines()->create([
                'delivery_line_id' => $source->id, 'item_id' => $source->item_id, 'quantity' => (string) $quantity, 'unit_price' => $line['unit_price'],
                'discount_percent' => $line['discount_percent'] ?? 0, 'tax_rate' => $line['tax_rate'] ?? 0, 'net' => (string) $sums['lines'][$i]['net'], 'tax' => (string) $sums['lines'][$i]['tax'],
                'base_net' => (string) $baseNets[$i], 'cost' => (string) $cost,
            ]);
        }
        $this->guard->check($user, $branch, $customer, $rate, $checks);

        $invoice->update(['journal_entry_id' => $this->record($user, $branch, $header['date'], "فاتورة بيع {$invoice->number}", $invoice, [
            $this->customerSide($customer->id, $sums['total'], $header['currency_code'], $rate),
            $this->side('sales', $total->minus($tax)->negated()), $this->side('vat_output', $tax->negated()),
        ])]);
        AuditLogger::log('posted', $invoice, [], $branch->id);

        if ($payment) {
            $amount = ($payment['amount'] ?? null) ?: (string) $sums['total'];
            $this->ensure(BigDecimal::of($amount)->isLessThanOrEqualTo($sums['total']), __('المبلغ المدفوع أكبر من إجمالي الفاتورة.'));
            $this->collect($user, $branch, ['customer_id' => $customer->id, 'date' => $header['date'], 'currency_code' => $header['currency_code'], 'exchange_rate' => $rate, 'account_id' => $payment['account_id'], 'amount' => $amount], [$invoice->id => $amount]);
            $invoice->refresh();
        }
        $this->ensure(! $customer->is_cash || $invoice->due() <= 0, __('العميل النقدي يدفع كامل الفاتورة عند البيع. اختر حساب القبض، أو اختر عميلًا آجلًا.'));
        $this->checkCredit($user, $branch, $customer, $invoice);

        return $invoice;
    }

    /** حد الائتمان يخص مجموع دين العميل في الفروع التي تعمل بعملة الحد. */
    private function checkCredit(User $user, Branch $branch, Customer $customer, SalesInvoice $invoice): void
    {
        if ($customer->credit_limit === null || $customer->credit_currency !== $branch->currency_code || $invoice->due() <= 0 || $user->can('sales.credit')) {
            return;
        }
        $balance = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('branches as b', 'b.id', '=', 'l.branch_id')
            ->where('e.status', 'posted')->where('b.currency_code', $customer->credit_currency)->where('l.account_id', Account::system('receivable')->id)
            ->where('l.party_type', 'customer')->where('l.party_id', $customer->id)->sum(DB::raw('l.debit - l.credit'));
        $this->ensure(BigDecimal::of($balance)->isLessThanOrEqualTo($customer->credit_limit), __('تتجاوز الفاتورة حد ائتمان العميل، وهو :v1 :v2. حصّل جزءًا منها أو اطلب صلاحية التجاوز.', ['v1' => number_format((float) $customer->credit_limit, 2), 'v2' => $customer->credit_currency]));
    }

    /** @param array<int, string> $quantities كمية المرتجع لكل سطر في الفاتورة */
    public function returnGoods(User $user, SalesInvoice $invoice, string $date, ?string $notes, array $quantities): SalesReturn
    {
        return $this->run(function () use ($user, $invoice, $date, $notes, $quantities) {
            $this->begin($invoice->branch_id);
            $invoice = SalesInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $this->ensure($date >= $invoice->date->format('Y-m-d'), __('تاريخ المرتجع يجب ألا يسبق تاريخ الفاتورة.'));
            $branch = $invoice->branch;
            $this->journal->ensureOpen($branch, $date);
            $rate = $invoice->exchange_rate;

            $rows = [];
            $sum = array_fill_keys(['net', 'tax', 'cost'], BigDecimal::zero());
            foreach ($invoice->lines()->with('item', 'deliveryLine.delivery.warehouse')->orderBy('item_id')->get() as $line) {
                $quantity = BigDecimal::of($quantities[$line->id] ?? 0);
                if ($quantity->isZero()) {
                    continue;
                }
                $returned = BigDecimal::of($line->returned_quantity)->plus($quantity);
                $this->ensure($returned->isLessThanOrEqualTo($line->quantity), __('كمية المرتجع من :v1 أكبر من المتبقي في الفاتورة.', ['v1' => $line->item->code]));
                $last = $returned->isEqualTo($line->quantity);
                $part = [];
                foreach (['net', 'tax', 'cost'] as $f) {
                    $part[$f] = $last ? BigDecimal::of($line->$f)->minus($line->{"returned_$f"}) : BigDecimal::of($line->$f)->multipliedBy($quantity)->dividedBy($line->quantity, 2, RoundingMode::HalfUp);
                    $sum[$f] = $sum[$f]->plus($part[$f]);
                }
                $rows[] = [$line, $quantity, $part, $returned];
            }
            $this->ensure($rows !== [], __('أدخل كمية مرتجعة لصنف واحد على الأقل.'));

            $total = $sum['net']->plus($sum['tax']);
            [$receivable, $vat] = [Amounts::base($total, $rate), Amounts::base($sum['tax'], $rate)];
            $baseNets = Amounts::allocate($receivable->minus($vat), array_map(fn ($r) => $r[2]['net'], $rows));
            $doc = SalesReturn::create($invoice->only('branch_id', 'customer_id', 'currency_code', 'exchange_rate') + [
                'sales_invoice_id' => $invoice->id, 'number' => $this->numbers->next($branch, 'sales_return', (int) substr($date, 0, 4)), 'date' => $date, 'notes' => $notes,
                'user_id' => $user->id, 'net' => (string) $sum['net'], 'tax' => (string) $sum['tax'], 'total' => (string) $total,
            ]);
            foreach ($rows as $i => [$line, $quantity, $part, $returned]) {
                // البضاعة تعود بالتكلفة التي خرجت بها
                $this->stock->move($user, $line->deliveryLine->delivery->warehouse, $line->item_id, $quantity, $part['cost'], $date, 'sale_return', $doc);
                $values = array_map(strval(...), $part) + ['base_net' => (string) $baseNets[$i]];
                $doc->lines()->create(['sales_invoice_line_id' => $line->id, 'item_id' => $line->item_id, 'quantity' => (string) $quantity] + $values);
                $line->update(['returned_quantity' => (string) $returned, 'returned_base_net' => (string) BigDecimal::of($line->returned_base_net)->plus($baseNets[$i])]
                    + collect($part)->mapWithKeys(fn ($v, $f) => ["returned_$f" => (string) $v->plus($line->{"returned_$f"})])->all());
            }
            $invoice->update(['returned' => (string) $total->plus($invoice->returned)]);

            $doc->update(['journal_entry_id' => $this->record($user, $branch, $date, "مرتجع بيع {$doc->number} من الفاتورة {$invoice->number}", $doc, [
                $this->side('sales_returns', $receivable->minus($vat)), $this->side('vat_output', $vat),
                $this->customerSide($invoice->customer_id, $total->negated(), $invoice->currency_code, $rate),
                $this->side('inventory', $sum['cost']), $this->side('cogs', $sum['cost']->negated()),
            ])]);
            $this->release($user, $invoice, $date);
            AuditLogger::log('posted', $doc, [], $branch->id);

            return $doc;
        });
    }

    /** سند قبض. @param array<int, string> $allocations المبلغ المحصّل من كل فاتورة */
    public function collect(User $user, Branch $branch, array $header, array $allocations): CustomerReceipt
    {
        return $this->run(function () use ($user, $branch, $header, $allocations) {
            $this->begin($branch->id);
            $this->journal->ensureOpen($branch, $header['date']);
            $rate = $header['exchange_rate'] = $this->rate($branch, $header['currency_code'], $header['date'], $header['exchange_rate'] ?? null);
            $receipt = CustomerReceipt::create($header + ['branch_id' => $branch->id, 'user_id' => $user->id, 'number' => $this->numbers->next($branch, 'customer_receipt', (int) substr($header['date'], 0, 4))]);

            $left = BigDecimal::of($header['amount']);
            $sides = [];
            $receivable = BigDecimal::zero();
            foreach ($this->allocations($receipt, $allocations) as [$invoice, $amount]) {
                $left = $left->minus($amount);
                // الدين يُقفل بسعر الفاتورة، والنقد يدخل بسعر يوم القبض، والفرق فرق عملة.
                $sides[] = $this->customerSide($receipt->customer_id, $amount->negated(), $header['currency_code'], $invoice->exchange_rate);
                $receivable = $receivable->plus(Amounts::base($amount, $invoice->exchange_rate));
            }
            $this->ensure(! $left->isNegative(), __('مجموع المبالغ المخصصة للفواتير أكبر من مبلغ السند.'));
            if ($left->isPositive()) {
                $sides[] = $this->customerSide($receipt->customer_id, $left->negated(), $header['currency_code'], $rate);
                $receivable = $receivable->plus(Amounts::base($left, $rate));
            }
            $cash = Amounts::base($header['amount'], $rate);
            $sides[] = $this->cashSide($header['account_id'], BigDecimal::of($header['amount']), $header['currency_code'], $rate);
            $sides[] = $this->side('exchange_difference', $receivable->minus($cash));

            $receipt->update(['journal_entry_id' => $this->record($user, $branch, $header['date'], "سند قبض {$receipt->number}", $receipt, $sides)]);
            AuditLogger::log('posted', $receipt, [], $branch->id);

            return $receipt;
        });
    }

    /** توزيع الدفعة المقدمة على فواتير لاحقة. @param array<int, string> $allocations */
    public function allocate(User $user, CustomerReceipt $receipt, string $date, array $allocations): void
    {
        $this->run(function () use ($user, $receipt, $date, $allocations) {
            $this->begin($receipt->branch_id);
            $receipt = $this->openReceipt($receipt, $date);
            $left = $before = BigDecimal::of((string) $receipt->unallocated());
            foreach ($this->allocations($receipt, $allocations) as [$invoice, $amount]) {
                $left = $left->minus($amount);
                $this->shift($user, $receipt, $invoice, $amount, $date);
            }
            $this->ensure(! $left->isNegative(), __('مجموع المبالغ المخصصة للفواتير أكبر من مبلغ السند.'));
            $this->ensure($left->isLessThan($before), __('أدخل المبلغ المحصّل لفاتورة واحدة على الأقل.'));
            AuditLogger::log('allocated', $receipt, [], $receipt->branch_id);
        });
    }

    /** رد مبلغ غير موزع إلى العميل نقدًا أو من البنك. */
    public function refund(User $user, CustomerReceipt $receipt, string $date, string $amount, int $accountId, ?string $rate): CustomerRefund
    {
        return $this->run(function () use ($user, $receipt, $date, $amount, $accountId, $rate) {
            $this->begin($receipt->branch_id);
            $receipt = $this->openReceipt($receipt, $date);
            $value = BigDecimal::of($amount);
            $this->ensure($value->isLessThanOrEqualTo((string) $receipt->unallocated()), __('المبلغ أكبر من غير الموزع في السند.'));
            $rate = $this->rate($receipt->branch, $receipt->currency_code, $date, $rate);
            $doc = CustomerRefund::create([
                'branch_id' => $receipt->branch_id, 'customer_receipt_id' => $receipt->id, 'number' => $this->numbers->next($receipt->branch, 'customer_refund', (int) substr($date, 0, 4)),
                'date' => $date, 'exchange_rate' => $rate, 'amount' => $amount, 'account_id' => $accountId, 'user_id' => $user->id,
            ]);
            $doc->update(['journal_entry_id' => $this->record($user, $receipt->branch, $date, "رد مبلغ للعميل {$doc->number} من السند {$receipt->number}", $doc, [
                $this->customerSide($receipt->customer_id, $value, $receipt->currency_code, $receipt->exchange_rate),
                $this->cashSide($accountId, $value->negated(), $receipt->currency_code, $rate),
                $this->side('exchange_difference', Amounts::base($value, $rate)->minus(Amounts::base($value, $receipt->exchange_rate))),
            ])]);
            AuditLogger::log('posted', $doc, [], $receipt->branch_id);

            return $doc;
        });
    }

    public function cancelReceipt(User $user, CustomerReceipt $receipt, string $date): void
    {
        $this->run(function () use ($user, $receipt, $date) {
            $this->begin($receipt->branch_id);
            $receipt = $this->openReceipt($receipt, $date);
            $this->ensure($receipt->refunds()->doesntExist(), __('رُد جزء من هذا السند للعميل، فلا يمكن إلغاؤه.'));
            $this->ensure(! $receipt->customer->is_cash, __('لا يُلغى قبض فاتورة نقدية وحده. سجّل مرتجعًا للفاتورة، ثم رُدّ المبلغ.'));
            foreach (JournalEntry::query()->where(['source_type' => 'CustomerReceipt', 'source_id' => $receipt->id])->orderBy('id')->get() as $entry) {
                $this->journal->reverse($entry, $user, $date);
            }
            foreach ($receipt->allocations->sortBy('sales_invoice_id') as $a) {
                $invoice = SalesInvoice::query()->lockForUpdate()->findOrFail($a->sales_invoice_id);
                $invoice->update(['paid' => (string) BigDecimal::of($invoice->paid)->minus($a->amount)]);
            }
            $receipt->update(['status' => 'cancelled']);
            AuditLogger::log('cancelled', $receipt, [], $receipt->branch_id);
        });
    }

    private function openReceipt(CustomerReceipt $receipt, string $date): CustomerReceipt
    {
        $receipt = CustomerReceipt::query()->lockForUpdate()->with('branch', 'customer', 'allocations')->findOrFail($receipt->id);
        $this->ensure($receipt->status === 'posted', __('السند ملغى من قبل.'));
        $this->ensure($date >= $receipt->date->format('Y-m-d'), __('التاريخ يجب ألا يسبق تاريخ السند.'));
        $this->journal->ensureOpen($receipt->branch, $date);

        return $receipt;
    }

    /** يخصم المبالغ من الفواتير بعد فحصها. @return list<array{SalesInvoice, BigDecimal}> */
    private function allocations(CustomerReceipt $receipt, array $allocations): array
    {
        $done = [];
        foreach (SalesInvoice::query()->whereIn('id', array_keys($allocations))->orderBy('id')->lockForUpdate()->get() as $invoice) {
            $amount = BigDecimal::of($allocations[$invoice->id] ?: 0);
            if ($amount->isZero()) {
                continue;
            }
            $this->ensure($invoice->branch_id === $receipt->branch_id && $invoice->customer_id === (int) $receipt->customer_id && $invoice->currency_code === $receipt->currency_code, __('الفاتورة :v1 لا تطابق العميل أو الفرع أو عملة السند.', ['v1' => $invoice->number]));
            $this->ensure($amount->isLessThanOrEqualTo((string) $invoice->due()), __('المبلغ المخصص للفاتورة :v1 أكبر من المتبقي عليها.', ['v1' => $invoice->number]));
            $receipt->allocations()->create(['sales_invoice_id' => $invoice->id, 'amount' => (string) $amount]);
            $invoice->update(['paid' => (string) $amount->plus($invoice->paid)]);
            $done[] = [$invoice, $amount];
        }

        return $done;
    }

    /** إذا صار المحصّل أكبر من قيمة الفاتورة بعد المرتجع، يعود الزائد رصيدًا متاحًا في سند القبض. */
    private function release(User $user, SalesInvoice $invoice, string $date): void
    {
        $extra = BigDecimal::of((string) $invoice->due())->negated();
        foreach ($extra->isPositive() ? $invoice->allocations()->whereHas('receipt', fn ($q) => $q->where('status', 'posted'))->with('receipt.branch')->orderByDesc('id')->get() : [] as $a) {
            $amount = $extra->isLessThan($a->amount) ? $extra : BigDecimal::of($a->amount);
            if (! $amount->isPositive()) {
                break;
            }
            $extra = $extra->minus($amount);
            $rest = BigDecimal::of($a->amount)->minus($amount);
            $rest->isZero() ? $a->delete() : $a->update(['amount' => (string) $rest]);
            $invoice->update(['paid' => (string) BigDecimal::of($invoice->paid)->minus($amount)]);
            $this->shift($user, $a->receipt, $invoice, $amount->negated(), max($date, $a->receipt->date->format('Y-m-d')));
        }
    }

    /** نقل مبلغ من سعر السند إلى سعر الفاتورة داخل حساب العميل؛ لا قيد إن تساوى السعران. */
    private function shift(User $user, CustomerReceipt $receipt, SalesInvoice $invoice, BigDecimal $amount, string $date): void
    {
        $difference = Amounts::base($amount, $invoice->exchange_rate)->minus(Amounts::base($amount, $receipt->exchange_rate));
        if ($difference->isZero()) {
            return;
        }
        $this->record($user, $receipt->branch, $date, "فرق عملة السند {$receipt->number} على الفاتورة {$invoice->number}", $receipt, [
            $this->customerSide($receipt->customer_id, $amount->negated(), $receipt->currency_code, $invoice->exchange_rate),
            $this->customerSide($receipt->customer_id, $amount, $receipt->currency_code, $receipt->exchange_rate),
            $this->side('exchange_difference', $difference),
        ]);
    }

    private function cashSide(int $accountId, BigDecimal $amount, string $currency, string $rate): array
    {
        return ['account_id' => $accountId, 'amount' => $amount, 'currency_code' => $currency, 'exchange_rate' => $rate];
    }

    private function customerSide(int $customerId, BigDecimal $amount, string $currency, string $rate): array
    {
        return $this->side('receivable', $amount) + ['currency_code' => $currency, 'exchange_rate' => $rate, 'party_type' => 'customer', 'party_id' => $customerId];
    }
}
