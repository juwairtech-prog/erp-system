<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ExchangeRate;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\Amounts;
use App\Modules\Accounting\Services\Journal;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\Stock;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\GoodsReceiptLine;
use App\Modules\Purchasing\Models\LandedCost;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\SupplierPayment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * دورة الشراء: استلام ثم فاتورة ثم سداد.
 * الاستلام: المخزون / بضاعة مستلمة غير مفوترة. الفاتورة: تقفل البضاعة غير المفوترة وتثبت الضريبة ودين المورد.
 */
class Purchasing
{
    public function __construct(private Stock $stock, private Journal $journal, private DocumentNumber $numbers, private CurrentBranch $current) {}

    public function saveOrder(User $user, Branch $branch, array $header, array $lines, ?PurchaseOrder $order = null): PurchaseOrder
    {
        return $this->run(function () use ($user, $branch, $header, $lines, $order) {
            if ($order) {
                $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
                $this->ensure($order->status === 'draft', __('أمر الشراء معتمد، ولا يمكن تعديله.'));
            }
            $isNew = ! $order;
            $order ??= new PurchaseOrder(['branch_id' => $branch->id, 'user_id' => $user->id, 'number' => $this->numbers->next($branch, 'purchase_order', (int) substr($header['date'], 0, 4))]);
            $order->fill($header + ['total' => (string) Amounts::sum(array_map(Amounts::net(...), $lines))])->save();
            if (! $isNew) {
                $order->lines()->delete();
            }
            $order->lines()->createMany(array_map(fn ($l) => ['item_id' => $l['item_id'], 'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'], 'discount_percent' => $l['discount_percent'] ?? 0], $lines));
            AuditLogger::log($isNew ? 'created' : 'updated', $order, [], $branch->id);

            return $order;
        });
    }

    public function setOrderStatus(User $user, PurchaseOrder $order, string $status): void
    {
        $this->run(function () use ($user, $order, $status) {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            $allowed = ['draft' => ['approved', 'closed'], 'approved' => ['closed']][$order->status] ?? [];
            $this->ensure(in_array($status, $allowed, true), __('حالة أمر الشراء لا تسمح بهذا الإجراء.'));
            $order->update(['status' => $status] + ($status === 'approved' ? ['approved_by' => $user->id] : []));
            AuditLogger::log($status, $order, [], $order->branch_id);
        });
    }

    /** @param array<int, string> $quantities كمية كل سطر من أمر الشراء */
    public function receiveOrder(User $user, PurchaseOrder $order, Warehouse $warehouse, string $date, ?string $rate, ?string $notes, array $quantities): GoodsReceipt
    {
        return $this->run(function () use ($user, $order, $warehouse, $date, $rate, $notes, $quantities) {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            $this->ensure($order->status === 'approved', __('لا يُستلم إلا أمر شراء معتمد.'));
            $this->ensure($warehouse->branch_id === $order->branch_id, __('المستودع لا يتبع فرع أمر الشراء.'));
            $rate = $this->rate($order->branch, $order->currency_code, $date, $rate);

            $lines = [];
            foreach ($order->lines()->with('item')->get() as $line) {
                $quantity = BigDecimal::of($quantities[$line->id] ?? 0);
                if ($quantity->isZero()) {
                    continue;
                }
                $received = BigDecimal::of($line->received_quantity)->plus($quantity);
                $this->ensure($received->isLessThanOrEqualTo($line->quantity), __('الكمية المستلمة من :v1 أكبر من المتبقي في أمر الشراء.', ['v1' => $line->item->code]));
                $line->update(['received_quantity' => (string) $received]);
                $row = ['quantity' => (string) $quantity] + $line->only('item_id', 'unit_price', 'discount_percent');
                $lines[] = $row + ['purchase_order_line_id' => $line->id, 'value' => Amounts::base(Amounts::net($row), $rate)];
            }
            $this->ensure($lines !== [], __('أدخل كمية مستلمة لصنف واحد على الأقل.'));
            $receipt = $this->receive($user, $warehouse, $order->supplier_id, $date, $order->currency_code, $rate, $notes, $lines, $order->id);

            if ($order->lines()->whereColumn('received_quantity', '<', 'quantity')->doesntExist()) {
                $order->update(['status' => 'received']);
            }

            return $receipt;
        });
    }

    /** فاتورة مباشرة: تستلم البضاعة في المستودع وتسجل الفاتورة معًا. */
    public function invoiceDirect(User $user, Warehouse $warehouse, array $header, array $lines): PurchaseInvoice
    {
        return $this->run(function () use ($user, $warehouse, $header, $lines) {
            $branch = Branch::findOrFail($warehouse->branch_id);
            $rate = $header['exchange_rate'] = $this->rate($branch, $header['currency_code'], $header['date'], $header['exchange_rate'] ?? null);
            $sums = $this->totals($lines, $header);
            $values = $this->goodsValues($sums, $rate);
            $rows = array_map(fn ($l, $v) => ['item_id' => $l['item_id'], 'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'], 'discount_percent' => $l['discount_percent'] ?? 0, 'value' => $v], $lines, $values);
            $receipt = $this->receive($user, $warehouse, $header['supplier_id'], $header['date'], $header['currency_code'], $rate, null, $rows);
            $ids = $receipt->lines()->pluck('id')->all();

            return $this->invoice($user, $branch, $header, array_map(fn ($l, $id) => ['receipt_line_id' => $id] + $l, $lines, $ids), $sums);
        });
    }

    /** فاتورة على بضاعة استُلمت من قبل. فرق السعر عن الاستلام يعدّل تكلفة المخزون. */
    public function invoiceReceipts(User $user, Branch $branch, array $header, array $lines): PurchaseInvoice
    {
        return $this->run(function () use ($user, $branch, $header, $lines) {
            $header['exchange_rate'] = $this->rate($branch, $header['currency_code'], $header['date'], $header['exchange_rate'] ?? null);

            return $this->invoice($user, $branch, $header, $lines, $this->totals($lines, $header));
        });
    }

    private function invoice(User $user, Branch $branch, array $header, array $lines, array $sums): PurchaseInvoice
    {
        $rate = $header['exchange_rate'];
        $this->journal->ensureOpen($branch, $header['date']);
        $invoice = PurchaseInvoice::create($header + [
            'branch_id' => $branch->id, 'user_id' => $user->id, 'number' => $this->numbers->next($branch, 'purchase_invoice', (int) substr($header['date'], 0, 4)),
            'subtotal' => (string) $sums['subtotal'], 'tax' => (string) $sums['tax'], 'total' => (string) $sums['total'],
        ]);

        $values = $this->goodsValues($sums, $rate);
        $order = array_keys($lines);
        usort($order, fn ($a, $b) => $lines[$a]['receipt_line_id'] <=> $lines[$b]['receipt_line_id']);
        $cleared = $toStock = $toCost = BigDecimal::zero();
        foreach ($order as $i) {
            $line = $lines[$i];
            $source = GoodsReceiptLine::query()->lockForUpdate()->with('receipt.warehouse', 'item')->findOrFail($line['receipt_line_id']);
            $this->ensure($source->receipt->branch_id === $branch->id && $source->receipt->supplier_id === (int) $header['supplier_id'], __('الاستلام لا يخص هذا المورد أو الفرع.'));
            $quantity = BigDecimal::of($line['quantity']);
            $invoiced = BigDecimal::of($source->invoiced_quantity)->plus($quantity);
            $this->ensure($invoiced->isLessThanOrEqualTo($source->quantity), __('كمية :v1 في الفاتورة أكبر من الكمية المستلمة غير المفوترة.', ['v1' => $source->item->code]));

            // آخر فاتورة على السطر تقفل باقي قيمته كاملًا
            $part = $invoiced->isEqualTo($source->quantity) ? BigDecimal::of($source->value)->minus($source->invoiced_value)
                : BigDecimal::of($source->value)->multipliedBy($quantity)->dividedBy($source->quantity, 2, RoundingMode::HalfUp);
            $source->update(['invoiced_quantity' => (string) $invoiced, 'invoiced_value' => (string) BigDecimal::of($source->invoiced_value)->plus($part)]);
            $cleared = $cleared->plus($part);

            [$stock, $cost] = $this->stock->revalue($user, $source->receipt->warehouse, $source->item_id, $quantity, $values[$i]->minus($part), $header['date'], $invoice);
            $toStock = $toStock->plus($stock);
            $toCost = $toCost->plus($cost);
            $invoice->lines()->create([
                'goods_receipt_line_id' => $source->id, 'item_id' => $source->item_id, 'quantity' => (string) $quantity, 'unit_price' => $line['unit_price'],
                'discount_percent' => $line['discount_percent'] ?? 0, 'tax_rate' => $line['tax_rate'] ?? 0, 'net' => (string) $sums['lines'][$i]['net'], 'tax' => (string) $sums['lines'][$i]['tax'],
            ]);
        }

        $invoice->update(['journal_entry_id' => $this->record($user, $branch, $header['date'], "فاتورة شراء {$invoice->number}، رقم المورد {$invoice->supplier_number}", $invoice, [
            $this->side('goods_received', $cleared), $this->side('inventory', $toStock), $this->side('cogs', $toCost),
            $this->side('vat_input', Amounts::base($sums['tax'], $rate)),
            $this->supplierSide($header['supplier_id'], $sums['total']->negated(), $header['currency_code'], $rate),
        ])]);
        AuditLogger::log('posted', $invoice, [], $branch->id);

        return $invoice;
    }

    /** @param array<int, string> $quantities كمية كل سطر من الفاتورة */
    public function returnGoods(User $user, PurchaseInvoice $invoice, string $date, ?string $notes, array $quantities): PurchaseReturn
    {
        return $this->run(function () use ($user, $invoice, $date, $notes, $quantities) {
            $invoice = PurchaseInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $this->ensure($date >= $invoice->date->format('Y-m-d'), __('تاريخ المرتجع يجب ألا يسبق تاريخ الفاتورة.'));
            $branch = $invoice->branch;
            $this->journal->ensureOpen($branch, $date);
            $rate = $invoice->exchange_rate;

            $rows = [];
            $net = $tax = BigDecimal::zero();
            foreach ($invoice->lines()->with('item', 'receiptLine.receipt.warehouse')->orderBy('item_id')->get() as $line) {
                $quantity = BigDecimal::of($quantities[$line->id] ?? 0);
                if ($quantity->isZero()) {
                    continue;
                }
                $returned = BigDecimal::of($line->returned_quantity)->plus($quantity);
                $this->ensure($returned->isLessThanOrEqualTo($line->quantity), __('كمية المرتجع من :v1 أكبر من المتبقي في الفاتورة.', ['v1' => $line->item->code]));
                $last = $returned->isEqualTo($line->quantity);
                $share = fn ($all, $before) => $last ? BigDecimal::of($all)->minus($before) : BigDecimal::of($all)->multipliedBy($quantity)->dividedBy($line->quantity, 2, RoundingMode::HalfUp);
                $rows[] = [$line, $quantity, $n = $share($line->net, $line->returned_net), $t = $share($line->tax, $line->returned_tax)];
                $line->update(['returned_quantity' => (string) $returned, 'returned_net' => (string) $n->plus($line->returned_net), 'returned_tax' => (string) $t->plus($line->returned_tax)]);
                $net = $net->plus($n);
                $tax = $tax->plus($t);
            }
            $this->ensure($rows !== [], __('أدخل كمية مرتجعة لصنف واحد على الأقل.'));

            $total = $net->plus($tax);
            $doc = PurchaseReturn::create($invoice->only('branch_id', 'supplier_id', 'currency_code', 'exchange_rate') + [
                'purchase_invoice_id' => $invoice->id, 'number' => $this->numbers->next($branch, 'purchase_return', (int) substr($date, 0, 4)), 'date' => $date, 'notes' => $notes,
                'user_id' => $user->id, 'net' => (string) $net, 'tax' => (string) $tax, 'total' => (string) $total,
            ]);
            $out = BigDecimal::zero();
            foreach ($rows as [$line, $quantity, $n, $t]) {
                $out = $out->plus($this->stock->move($user, $line->receiptLine->receipt->warehouse, $line->item_id, $quantity->negated(), null, $date, 'purchase_return', $doc));
                $doc->lines()->create(['purchase_invoice_line_id' => $line->id, 'item_id' => $line->item_id, 'quantity' => (string) $quantity, 'net' => (string) $n, 'tax' => (string) $t]);
            }
            $invoice->update(['returned' => (string) $total->plus($invoice->returned)]);

            // المخزون يخرج بمتوسط تكلفته، والفرق عن سعر الفاتورة يذهب إلى فروقات المخزون.
            [$payable, $vat] = [Amounts::base($total, $rate), Amounts::base($tax, $rate)];
            $doc->update(['journal_entry_id' => $this->record($user, $branch, $date, "مرتجع شراء {$doc->number} من الفاتورة {$invoice->number}", $doc, [
                $this->supplierSide($invoice->supplier_id, $total, $invoice->currency_code, $rate), $this->side('vat_input', $vat->negated()),
                $this->side('inventory', $out->negated()), $this->side('inventory_difference', $out->plus($vat)->minus($payable)),
            ])]);
            $this->release($user, $invoice, $date);
            AuditLogger::log('posted', $doc, [], $branch->id);

            return $doc;
        });
    }

    public function addCost(User $user, GoodsReceipt $receipt, array $data): LandedCost
    {
        return $this->run(function () use ($user, $receipt, $data) {
            $receipt = GoodsReceipt::query()->with('lines', 'warehouse', 'branch')->findOrFail($receipt->id);
            $branch = $receipt->branch;
            $this->ensure($data['date'] >= $receipt->date->format('Y-m-d'), __('تاريخ المصروف يجب ألا يسبق تاريخ الاستلام.'));
            $this->journal->ensureOpen($branch, $data['date']);
            $cost = LandedCost::create($data + ['branch_id' => $branch->id, 'goods_receipt_id' => $receipt->id, 'user_id' => $user->id, 'number' => $this->numbers->next($branch, 'landed_cost', (int) substr($data['date'], 0, 4))]);

            [$amount, $tax] = [BigDecimal::of($data['amount']), BigDecimal::of($data['tax'] ?? 0)];
            $lines = $receipt->lines->sortBy('item_id')->values();
            $parts = Amounts::allocate($amount, $lines->map(fn ($l) => BigDecimal::of($l->value))->all());
            $toStock = $toCost = BigDecimal::zero();
            foreach ($lines as $i => $line) {
                [$stock, $sold] = $this->stock->revalue($user, $receipt->warehouse, $line->item_id, BigDecimal::of($line->quantity), $parts[$i], $data['date'], $cost);
                $toStock = $toStock->plus($stock);
                $toCost = $toCost->plus($sold);
            }
            $total = $amount->plus($tax)->negated();
            $cost->update(['journal_entry_id' => $this->record($user, $branch, $data['date'], "{$data['description']} على الاستلام {$receipt->number}", $cost, [
                $this->side('inventory', $toStock), $this->side('cogs', $toCost), $this->side('vat_input', $tax),
                ($data['supplier_id'] ?? null) ? $this->supplierSide($data['supplier_id'], $total, $branch->currency_code, '1') : ['account_id' => $data['account_id'], 'amount' => $total],
            ])]);
            AuditLogger::log('posted', $cost, [], $branch->id);

            return $cost;
        });
    }

    /** @param array<int, string> $allocations المبلغ المسدد من كل فاتورة */
    public function pay(User $user, Branch $branch, array $header, array $allocations): SupplierPayment
    {
        return $this->run(function () use ($user, $branch, $header, $allocations) {
            $this->journal->ensureOpen($branch, $header['date']);
            $rate = $header['exchange_rate'] = $this->rate($branch, $header['currency_code'], $header['date'], $header['exchange_rate'] ?? null);
            $payment = SupplierPayment::create($header + ['branch_id' => $branch->id, 'user_id' => $user->id, 'number' => $this->numbers->next($branch, 'supplier_payment', (int) substr($header['date'], 0, 4))]);

            $left = BigDecimal::of($header['amount']);
            $sides = [];
            $payable = BigDecimal::zero();
            foreach (PurchaseInvoice::query()->whereIn('id', array_keys($allocations))->orderBy('id')->lockForUpdate()->get() as $invoice) {
                $amount = BigDecimal::of($allocations[$invoice->id] ?: 0);
                if ($amount->isZero()) {
                    continue;
                }
                $this->ensure($invoice->branch_id === $branch->id && $invoice->supplier_id === (int) $header['supplier_id'] && $invoice->currency_code === $header['currency_code'], __('الفاتورة :v1 لا تطابق المورد أو الفرع أو عملة السند.', ['v1' => $invoice->number]));
                $this->ensure($amount->isLessThanOrEqualTo((string) $invoice->due()), __('المبلغ المخصص للفاتورة :v1 أكبر من المتبقي عليها.', ['v1' => $invoice->number]));
                $left = $left->minus($amount);
                $payment->allocations()->create(['purchase_invoice_id' => $invoice->id, 'amount' => (string) $amount]);
                $invoice->update(['paid' => (string) $amount->plus($invoice->paid)]);
                // الدين يُقفل بسعر الفاتورة، والنقد يخرج بسعر يوم السداد، والفرق فرق عملة.
                $sides[] = $this->supplierSide($header['supplier_id'], $amount, $header['currency_code'], $invoice->exchange_rate);
                $payable = $payable->plus(Amounts::base($amount, $invoice->exchange_rate));
            }
            $this->ensure(! $left->isNegative(), __('مجموع المبالغ المخصصة للفواتير أكبر من مبلغ السند.'));
            if ($left->isPositive()) {
                $sides[] = $this->supplierSide($header['supplier_id'], $left, $header['currency_code'], $rate);
                $payable = $payable->plus(Amounts::base($left, $rate));
            }
            $cash = Amounts::base($header['amount'], $rate);
            $sides[] = ['account_id' => $header['account_id'], 'amount' => BigDecimal::of($header['amount'])->negated(), 'currency_code' => $header['currency_code'], 'exchange_rate' => $rate];
            $sides[] = $this->side('exchange_difference', $cash->minus($payable));

            $payment->update(['journal_entry_id' => $this->record($user, $branch, $header['date'], "سند صرف {$payment->number}", $payment, $sides)]);
            AuditLogger::log('posted', $payment, [], $branch->id);

            return $payment;
        });
    }

    /** توزيع الدفعة المقدمة (غير الموزع من السند) على فواتير لاحقة. @param array<int, string> $allocations */
    public function allocate(User $user, SupplierPayment $payment, string $date, array $allocations): void
    {
        $this->run(function () use ($user, $payment, $date, $allocations) {
            $payment = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
            $this->ensure($payment->status === 'posted', __('السند ملغى من قبل.'));
            $this->ensure($date >= $payment->date->format('Y-m-d'), __('تاريخ التوزيع يجب ألا يسبق تاريخ السند.'));
            $this->journal->ensureOpen($payment->branch, $date);
            $left = BigDecimal::of((string) $payment->unallocated());
            $before = $left;
            foreach (PurchaseInvoice::query()->whereIn('id', array_keys($allocations))->orderBy('id')->lockForUpdate()->get() as $invoice) {
                $amount = BigDecimal::of($allocations[$invoice->id] ?: 0);
                if ($amount->isZero()) {
                    continue;
                }
                $this->ensure($invoice->branch_id === $payment->branch_id && $invoice->supplier_id === $payment->supplier_id && $invoice->currency_code === $payment->currency_code, __('الفاتورة :v1 لا تطابق المورد أو الفرع أو عملة السند.', ['v1' => $invoice->number]));
                $this->ensure($amount->isLessThanOrEqualTo((string) $invoice->due()), __('المبلغ المخصص للفاتورة :v1 أكبر من المتبقي عليها.', ['v1' => $invoice->number]));
                $left = $left->minus($amount);
                $payment->allocations()->create(['purchase_invoice_id' => $invoice->id, 'amount' => (string) $amount]);
                $invoice->update(['paid' => (string) $amount->plus($invoice->paid)]);
                $this->shift($user, $payment, $invoice, $amount, $date);
            }
            $this->ensure(! $left->isNegative(), __('مجموع المبالغ المخصصة للفواتير أكبر من مبلغ السند.'));
            $this->ensure($left->isLessThan($before), __('أدخل المبلغ المسدد لفاتورة واحدة على الأقل.'));
            AuditLogger::log('allocated', $payment, [], $payment->branch_id);
        });
    }

    /** إذا صار المسدد أكبر من قيمة الفاتورة بعد المرتجع، يعود الزائد رصيدًا متاحًا في سند الصرف. */
    private function release(User $user, PurchaseInvoice $invoice, string $date): void
    {
        $extra = BigDecimal::of((string) $invoice->due())->negated();
        foreach ($extra->isPositive() ? $invoice->allocations()->whereHas('payment', fn ($q) => $q->where('status', 'posted'))->with('payment')->orderByDesc('id')->get() : [] as $a) {
            $amount = $extra->isLessThan($a->amount) ? $extra : BigDecimal::of($a->amount);
            if (! $amount->isPositive()) {
                break;
            }
            $extra = $extra->minus($amount);
            $rest = BigDecimal::of($a->amount)->minus($amount);
            $rest->isZero() ? $a->delete() : $a->update(['amount' => (string) $rest]);
            $invoice->update(['paid' => (string) BigDecimal::of($invoice->paid)->minus($amount)]);
            $this->shift($user, $a->payment, $invoice, $amount->negated(), max($date, $a->payment->date->format('Y-m-d')));
        }
    }

    /** نقل مبلغ من سعر السند إلى سعر الفاتورة داخل حساب المورد؛ لا قيد إن تساوى السعران. */
    private function shift(User $user, SupplierPayment $payment, PurchaseInvoice $invoice, BigDecimal $amount, string $date): void
    {
        $difference = Amounts::base($amount, $payment->exchange_rate)->minus(Amounts::base($amount, $invoice->exchange_rate));
        if ($difference->isZero()) {
            return;
        }
        $this->record($user, $payment->branch, $date, "فرق عملة السند {$payment->number} على الفاتورة {$invoice->number}", $payment, [
            $this->supplierSide($payment->supplier_id, $amount, $payment->currency_code, $invoice->exchange_rate),
            $this->supplierSide($payment->supplier_id, $amount->negated(), $payment->currency_code, $payment->exchange_rate),
            $this->side('exchange_difference', $difference),
        ]);
    }

    public function cancelPayment(User $user, SupplierPayment $payment, string $date): void
    {
        $this->run(function () use ($user, $payment, $date) {
            $payment = SupplierPayment::query()->lockForUpdate()->with('allocations')->findOrFail($payment->id);
            $this->ensure($payment->status === 'posted', __('السند ملغى من قبل.'));
            // قيد السند وقيود فروق العملة التي نشأت من توزيعه لاحقًا
            foreach (JournalEntry::query()->where(['source_type' => 'SupplierPayment', 'source_id' => $payment->id])->orderBy('id')->get() as $entry) {
                $this->journal->reverse($entry, $user, $date);
            }
            foreach ($payment->allocations->sortBy('purchase_invoice_id') as $a) {
                $invoice = PurchaseInvoice::query()->lockForUpdate()->findOrFail($a->purchase_invoice_id);
                $invoice->update(['paid' => (string) BigDecimal::of($invoice->paid)->minus($a->amount)]);
            }
            $payment->update(['status' => 'cancelled']);
            AuditLogger::log('cancelled', $payment, [], $payment->branch_id);
        });
    }

    private function receive(User $user, Warehouse $warehouse, int $supplierId, string $date, string $currency, string $rate, ?string $notes, array $lines, ?int $orderId = null): GoodsReceipt
    {
        $branch = Branch::query()->sharedLock()->findOrFail($warehouse->branch_id);
        $this->ensure($warehouse->is_active, __('المستودع موقوف.'));
        $this->journal->ensureOpen($branch, $date);
        $total = Amounts::sum(array_column($lines, 'value'));
        $receipt = GoodsReceipt::create([
            'branch_id' => $branch->id, 'supplier_id' => $supplierId, 'warehouse_id' => $warehouse->id, 'purchase_order_id' => $orderId, 'date' => $date, 'notes' => $notes,
            'currency_code' => $currency, 'exchange_rate' => $rate, 'user_id' => $user->id, 'value' => (string) $total, 'number' => $this->numbers->next($branch, 'goods_receipt', (int) substr($date, 0, 4)),
        ]);
        foreach ($lines as $line) {
            $receipt->lines()->create(['value' => (string) $line['value']] + $line);
        }
        usort($lines, fn ($a, $b) => $a['item_id'] <=> $b['item_id']);
        foreach ($lines as $line) {
            $this->stock->move($user, $warehouse, $line['item_id'], BigDecimal::of($line['quantity']), $line['value'], $date, 'purchase', $receipt);
        }
        $receipt->update(['journal_entry_id' => $this->record($user, $branch, $date, "استلام بضاعة {$receipt->number}", $receipt, [$this->side('inventory', $total), $this->side('goods_received', $total->negated())])]);
        AuditLogger::log('posted', $receipt, [], $branch->id);

        return $receipt;
    }

    private function totals(array $lines, array $header): array
    {
        $discount = BigDecimal::of(($header['discount'] ?? null) ?: 0);
        $sums = Amounts::invoice($lines, $discount);
        $this->ensure($discount->isLessThanOrEqualTo($sums['subtotal']), __('الخصم أكبر من إجمالي الفاتورة.'));
        $this->ensure($sums['total']->isPositive(), __('إجمالي الفاتورة يجب أن يكون أكبر من صفر.'));

        return $sums;
    }

    /** تكلفة كل سطر بعملة الفرع، ومجموعها = دين المورد - الضريبة تمامًا. @return list<BigDecimal> */
    private function goodsValues(array $sums, string $rate): array
    {
        $goods = Amounts::base($sums['total'], $rate)->minus(Amounts::base($sums['tax'], $rate));

        return Amounts::allocate($goods, array_column($sums['lines'], 'net'));
    }

    private function rate(Branch $branch, string $currency, string $date, ?string $rate): string
    {
        if ($currency === $branch->currency_code) {
            return '1';
        }
        $rate = $rate ?: ExchangeRate::rateOn($branch->id, $currency, $date);
        $this->ensure($rate !== null, __('أدخل سعر صرف العملة :v1.', ['v1' => $currency]));

        return (string) $rate;
    }

    /** موجب = مدين، سالب = دائن. */
    private function side(string $account, BigDecimal $amount): array
    {
        return ['account_id' => Account::system($account)->id, 'amount' => $amount];
    }

    private function supplierSide(int $supplierId, BigDecimal $amount, string $currency, string $rate): array
    {
        return $this->side('payable', $amount) + ['currency_code' => $currency, 'exchange_rate' => $rate, 'party_type' => 'supplier', 'party_id' => $supplierId];
    }

    private function record(User $user, Branch $branch, string $date, string $description, Model $doc, array $sides): ?int
    {
        $lines = [];
        foreach ($sides as $s) {
            if (! $s['amount']->isZero()) {
                $lines[] = ['debit' => $s['amount']->isPositive() ? (string) $s['amount'] : null, 'credit' => $s['amount']->isNegative() ? (string) $s['amount']->abs() : null] + $s;
            }
        }

        return $lines === [] ? null : $this->journal->record($user, $branch, ['date' => $date, 'description' => $description, 'source_type' => class_basename($doc), 'source_id' => $doc->id], $lines)->id;
    }

    private function run(callable $work): mixed
    {
        return $this->current->asSystem(fn () => DB::transaction($work, 3));
    }

    private function ensure(bool $ok, string $message): void
    {
        $ok || throw ValidationException::withMessages(['purchase' => $message]);
    }
}
