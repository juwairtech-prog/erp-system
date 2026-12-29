<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ExchangeRate;
use App\Modules\Accounting\Services\Journal;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** المدخل الوحيد لتغيير المخزون. كل حركة تحفظ كميتها وقيمتها وقيدها معًا أو تُلغى معًا. */
class Stock
{
    public function __construct(private Journal $journal, private DocumentNumber $numbers, private CurrentBranch $current) {}

    /** @param list<array{item_id:int, quantity:string, unit_cost?:?string}> $lines */
    public function adjust(User $user, Warehouse $warehouse, string $type, string $date, int $accountId, ?string $notes, array $lines): StockAdjustment
    {
        return $this->run(function () use ($user, $warehouse, $type, $date, $accountId, $notes, $lines) {
            $branch = $this->openBranch($warehouse, $date);
            $doc = StockAdjustment::create([
                'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id, 'type' => $type, 'date' => $date, 'account_id' => $accountId,
                'notes' => $notes, 'user_id' => $user->id, 'number' => $this->numbers->next($branch, 'stock_'.$type, (int) substr($date, 0, 4)),
            ]);

            $total = BigDecimal::zero();
            foreach ($this->sorted($lines) as $line) {
                $quantity = BigDecimal::of($line['quantity']);
                $value = $type === 'in' ? $quantity->multipliedBy(($line['unit_cost'] ?? null) ?: 0)->toScale(2, RoundingMode::HalfUp) : null;
                $value = $this->move($user, $warehouse, $line['item_id'], $type === 'in' ? $quantity : $quantity->negated(), $value, $date, $type, $doc);
                $doc->lines()->create(['item_id' => $line['item_id'], 'quantity' => (string) $quantity, 'value' => (string) $value]);
                $total = $total->plus($value);
            }

            $inventory = Account::system('inventory')->id;
            $doc->update(['total' => (string) $total, 'journal_entry_id' => $this->record(
                $user, $branch, $date, ($type === 'in' ? 'إدخال مخزون ' : 'إخراج مخزون ').$doc->number, $doc, $total,
                $type === 'in' ? $inventory : $accountId, $type === 'in' ? $accountId : $inventory,
            )]);
            AuditLogger::log('posted', $doc, [], $branch->id);

            return $doc;
        });
    }

    public function send(User $user, Warehouse $from, Warehouse $to, string $date, ?string $notes, array $lines): StockTransfer
    {
        return $this->run(function () use ($user, $from, $to, $date, $notes, $lines) {
            $this->ensure($from->id !== $to->id, __('اختر مستودعين مختلفين.'));
            $this->ensure($to->is_active && $to->branch->is_active, __('المستودع المستلم موقوف.'));
            $branch = $this->openBranch($from, $date);
            $doc = StockTransfer::create([
                'number' => $this->numbers->next($branch, 'transfer', (int) substr($date, 0, 4)), 'date' => $date, 'notes' => $notes, 'user_id' => $user->id,
                'from_branch_id' => $from->branch_id, 'to_branch_id' => $to->branch_id, 'from_warehouse_id' => $from->id, 'to_warehouse_id' => $to->id,
            ]);

            $total = BigDecimal::zero();
            foreach ($this->sorted($lines) as $line) {
                $quantity = BigDecimal::of($line['quantity']);
                $value = $this->move($user, $from, $line['item_id'], $quantity->negated(), null, $date, 'transfer_out', $doc);
                $doc->lines()->create(['item_id' => $line['item_id'], 'quantity' => (string) $quantity, 'value' => (string) $value]);
                $total = $total->plus($value);
            }

            $entry = $from->branch_id === $to->branch_id ? null : $this->record(
                $user, $branch, $date, "تحويل {$doc->number} إلى {$to->branch->name}", $doc, $total, Account::system('interbranch')->id, Account::system('inventory')->id,
            );
            $doc->update(['total' => (string) $total, 'sent_entry_id' => $entry]);
            AuditLogger::log('sent', $doc, [], $from->branch_id);

            // بين مستودعين في الفرع نفسه: النقل فوري ولا يحتاج إلى استلام.
            return $from->branch_id === $to->branch_id ? $this->receive($user, $doc, $date) : $doc;
        });
    }

    public function receive(User $user, StockTransfer $transfer, string $date): StockTransfer
    {
        return $this->run(function () use ($user, $transfer, $date) {
            $doc = $this->pending($transfer, $date);
            $warehouse = $doc->toWarehouse;
            $branch = $this->openBranch($warehouse, $date);
            $currency = $doc->fromBranch->currency_code;

            $rate = '1';
            if ($currency !== $branch->currency_code) {
                $rate = ExchangeRate::rateOn($branch->id, $currency, $date);
                $this->ensure($rate !== null, __('أدخل سعر صرف :v1 في فرع :v2 قبل استلام هذا التحويل.', ['v1' => $currency, 'v2' => $branch->name]));
            }

            // إجمالي القيد يساوي مجموع قيم الأصناف بعد تقريبها، فيبقى المخزون مطابقًا لحسابه.
            $total = BigDecimal::zero();
            foreach ($doc->lines->sortBy('item_id') as $line) {
                $value = BigDecimal::of($line->value)->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
                $this->move($user, $warehouse, $line->item_id, BigDecimal::of($line->quantity), $value, $date, 'transfer_in', $doc);
                $total = $total->plus($value);
            }
            $entry = $doc->from_branch_id === $doc->to_branch_id ? null : $this->record(
                $user, $branch, $date, "استلام التحويل {$doc->number} من {$doc->fromBranch->name}", $doc, $total, Account::system('inventory')->id, Account::system('interbranch')->id,
            );
            $doc->update(['status' => 'received', 'closed_date' => $date, 'closed_by' => $user->id, 'received_entry_id' => $entry]);
            AuditLogger::log('received', $doc, [], $doc->to_branch_id);

            return $doc;
        });
    }

    public function cancel(User $user, StockTransfer $transfer, string $date): StockTransfer
    {
        return $this->run(function () use ($user, $transfer, $date) {
            $doc = $this->pending($transfer, $date);
            $this->openBranch($doc->fromWarehouse, $date);
            foreach ($doc->lines->sortBy('item_id') as $line) {
                $this->move($user, $doc->fromWarehouse, $line->item_id, BigDecimal::of($line->quantity), BigDecimal::of($line->value), $date, 'transfer_back', $doc);
            }
            if ($doc->sentEntry) {
                $this->journal->reverse($doc->sentEntry, $user, $date);
            }
            $doc->update(['status' => 'cancelled', 'closed_date' => $date, 'closed_by' => $user->id]);
            AuditLogger::log('cancelled', $doc, [], $doc->from_branch_id);

            return $doc;
        });
    }

    /** @return int عدد الأصناف التي حُدِّث رصيدها الدفتري */
    public function refreshCount(StockCount $count): int
    {
        return $this->run(fn () => DB::update('UPDATE stock_count_lines l
            LEFT JOIN stock_balances b ON b.item_id = l.item_id AND b.warehouse_id = ?
            SET l.system_quantity = COALESCE(b.quantity, 0)
            WHERE l.stock_count_id = ? AND l.system_quantity <> COALESCE(b.quantity, 0)', [$count->warehouse_id, $count->id]));
    }

    public function postCount(User $user, StockCount $count): StockCount
    {
        return $this->run(function () use ($user, $count) {
            $doc = StockCount::query()->lockForUpdate()->findOrFail($count->id);
            $this->ensure($doc->status === 'draft', __('الجرد مرحّل من قبل.'));
            $date = $doc->date->format('Y-m-d');
            $branch = $this->openBranch($doc->warehouse, $date);
            $lines = $doc->lines()->with('item')->whereNotNull('counted_quantity')->orderBy('item_id')->get();
            $this->ensure($lines->isNotEmpty(), __('لم تُدخل أي كمية مجرودة.'));

            $balances = DB::table('stock_balances')->where('warehouse_id', $doc->warehouse_id)->whereIn('item_id', $lines->pluck('item_id'))
                ->orderBy('item_id')->lockForUpdate()->get()->keyBy('item_id');
            $moved = $lines->filter(fn ($l) => ! BigDecimal::of($balances[$l->item_id]->quantity ?? 0)->isEqualTo($l->system_quantity));
            $this->ensure($moved->isEmpty(), __('تحركت هذه الأصناف بعد بدء الجرد: ').$moved->take(5)->map(fn ($l) => $l->item->code)->join('، ').__('. اضغط «تحديث الأرصدة الدفترية» وراجعها.'));

            $doc->forceFill(['number' => $this->numbers->next($branch, 'count', $doc->date->year), 'status' => 'posted', 'posted_by' => $user->id])->save();
            $total = BigDecimal::zero();
            foreach ($lines as $line) {
                $difference = BigDecimal::of($line->counted_quantity)->minus($line->system_quantity);
                if ($difference->isZero()) {
                    continue;
                }
                $value = null;
                if ($difference->isPositive()) {
                    $cost = $this->unitCost($branch->id, $line->item_id, $balances[$line->item_id] ?? null);
                    $this->ensure($cost !== null, __('لا توجد تكلفة سابقة للصنف :v1. أدخل كميته بمستند إدخال مخزون، ثم حدّث الأرصدة.', ['v1' => $line->item->code]));
                    $value = $cost->multipliedBy($difference)->toScale(2, RoundingMode::HalfUp);
                }
                $value = $this->move($user, $doc->warehouse, $line->item_id, $difference, $value, $date, 'count', $doc);
                $signed = $difference->isPositive() ? $value : $value->negated();
                $line->update(['value' => (string) $signed]);
                $total = $total->plus($signed);
            }

            [$inventory, $diff] = [Account::system('inventory')->id, Account::system('inventory_difference')->id];
            $doc->update(['total' => (string) $total, 'journal_entry_id' => $this->record(
                $user, $branch, $date, 'تسوية الجرد '.$doc->number, $doc, $total->abs(), $total->isPositive() ? $inventory : $diff, $total->isPositive() ? $diff : $inventory,
            )]);
            AuditLogger::log('posted', $doc, [], $branch->id);

            return $doc;
        });
    }

    /** يقفل رصيد الصنف ثم يحدّثه ويسجل الحركة. يُستدعى داخل معاملة المستند. يعيد قيمة الحركة موجبة دائمًا. */
    public function move(User $user, Warehouse $warehouse, int $itemId, BigDecimal $quantity, ?BigDecimal $value, string $date, string $type, Model $doc): BigDecimal
    {
        $key = ['warehouse_id' => $warehouse->id, 'item_id' => $itemId];
        DB::table('stock_balances')->upsert($key + ['branch_id' => $warehouse->branch_id, 'quantity' => 0, 'value' => 0], array_keys($key), ['quantity' => DB::raw('quantity')]);
        $row = DB::table('stock_balances')->where($key)->lockForUpdate()->first();
        [$oldQuantity, $oldValue] = [BigDecimal::of($row->quantity), BigDecimal::of($row->value)];
        $newQuantity = $oldQuantity->plus($quantity);

        if ($quantity->isNegative()) {
            if ($newQuantity->isNegative()) {
                $item = Item::findOrFail($itemId);
                $this->ensure(false, __('رصيد الصنف :v1 - :v2 لا يكفي. المتاح: ', ['v1' => $item->code, 'v2' => $item->name]).$oldQuantity->strippedOfTrailingZeros().'.');
            }
            // إخراج كل الكمية يخرج كل القيمة، فلا يبقى كسر على رصيد صفر.
            $value = $newQuantity->isZero() ? $oldValue : $oldValue->multipliedBy($quantity->abs())->dividedBy($oldQuantity, 2, RoundingMode::HalfUp);
            $newValue = $oldValue->minus($value);
        } else {
            $newValue = $oldValue->plus($value);
        }

        DB::table('stock_balances')->where($key)->update(['quantity' => (string) $newQuantity, 'value' => (string) $newValue]);
        StockMovement::create($key + [
            'branch_id' => $warehouse->branch_id, 'date' => $date, 'type' => $type, 'quantity' => (string) $quantity,
            'value' => (string) ($quantity->isNegative() ? $value->negated() : $value), 'balance_quantity' => (string) $newQuantity, 'balance_value' => (string) $newValue,
            'document_type' => class_basename($doc), 'document_id' => $doc->id, 'document_number' => $doc->number, 'user_id' => $user->id,
        ]);

        return $value;
    }

    /**
     * يعدّل قيمة المخزون دون كميته، مثل فرق سعر الفاتورة أو الشحن.
     * ما بيع من الكمية قبل التعديل يذهب نصيبه إلى تكلفة المبيعات.
     *
     * @return array{BigDecimal, BigDecimal} [نصيب المخزون، نصيب تكلفة المبيعات]
     */
    public function revalue(User $user, Warehouse $warehouse, int $itemId, BigDecimal $quantity, BigDecimal $difference, string $date, Model $doc): array
    {
        if ($difference->isZero()) {
            return [$difference, BigDecimal::zero()];
        }
        $key = ['warehouse_id' => $warehouse->id, 'item_id' => $itemId];
        $row = DB::table('stock_balances')->where($key)->lockForUpdate()->first();
        $onHand = BigDecimal::min($row->quantity ?? 0, $quantity);
        $part = $difference->multipliedBy($onHand)->dividedBy($quantity, 2, RoundingMode::HalfUp);
        if ($part->isNegative() && $part->abs()->isGreaterThan($row->value)) {
            $part = BigDecimal::of($row->value)->negated();
        }
        if (! $part->isZero()) {
            $value = BigDecimal::of($row->value)->plus($part);
            DB::table('stock_balances')->where($key)->update(['value' => (string) $value]);
            StockMovement::create($key + [
                'branch_id' => $warehouse->branch_id, 'date' => $date, 'type' => 'revalue', 'quantity' => 0, 'value' => (string) $part,
                'balance_quantity' => $row->quantity, 'balance_value' => (string) $value,
                'document_type' => class_basename($doc), 'document_id' => $doc->id, 'document_number' => $doc->number, 'user_id' => $user->id,
            ]);
        }

        return [$part, $difference->minus($part)];
    }

    /** متوسط المستودع، وإن كان رصيده صفرًا فآخر تكلفة للصنف في الفرع. */
    private function unitCost(int $branchId, int $itemId, ?object $balance): ?BigDecimal
    {
        if ($balance && BigDecimal::of($balance->quantity)->isPositive()) {
            return BigDecimal::of($balance->value)->dividedBy($balance->quantity, 8, RoundingMode::HalfUp);
        }
        $last = DB::table('stock_movements')->where('branch_id', $branchId)->where('item_id', $itemId)->where('value', '<>', 0)->where('quantity', '<>', 0)->orderByDesc('id')->first();

        return $last ? BigDecimal::of($last->value)->dividedBy($last->quantity, 8, RoundingMode::HalfUp) : null;
    }

    private function record(User $user, Branch $branch, string $date, string $description, Model $doc, BigDecimal $total, int $debit, int $credit): ?int
    {
        if ($total->isZero()) {
            return null;
        }

        return $this->journal->record($user, $branch, ['date' => $date, 'description' => $description, 'source_type' => class_basename($doc), 'source_id' => $doc->id], [
            ['account_id' => $debit, 'debit' => (string) $total, 'credit' => null],
            ['account_id' => $credit, 'debit' => null, 'credit' => (string) $total],
        ])->id;
    }

    private function pending(StockTransfer $transfer, string $date): StockTransfer
    {
        $doc = StockTransfer::query()->lockForUpdate()->findOrFail($transfer->id)->load('lines', 'fromBranch', 'toBranch', 'fromWarehouse.branch', 'toWarehouse.branch', 'sentEntry');
        $this->ensure($doc->status === 'sent', __('هذا التحويل مستلم أو ملغى من قبل.'));
        $this->ensure($date >= $doc->date->format('Y-m-d'), __('التاريخ يجب ألا يسبق تاريخ الإرسال.'));

        return $doc;
    }

    private function openBranch(Warehouse $warehouse, string $date): Branch
    {
        $this->ensure($warehouse->is_active, __('المستودع موقوف.'));
        $branch = Branch::query()->sharedLock()->findOrFail($warehouse->branch_id);
        $this->journal->ensureOpen($branch, $date);

        return $branch;
    }

    /** ترتيب ثابت للأقفال يمنع تعارض مستندين فيهما الأصناف نفسها. */
    private function sorted(array $lines): array
    {
        usort($lines, fn ($a, $b) => $a['item_id'] <=> $b['item_id']);

        return $lines;
    }

    private function run(callable $work): mixed
    {
        return $this->current->asSystem(fn () => DB::transaction($work, 3));
    }

    private function ensure(bool $ok, string $message): void
    {
        $ok || throw ValidationException::withMessages(['stock' => $message]);
    }
}
