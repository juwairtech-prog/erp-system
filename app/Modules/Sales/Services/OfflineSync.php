<?php

namespace App\Modules\Sales\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\TaxRate;
use App\Modules\Accounting\Services\Amounts;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\ItemPrice;
use App\Modules\Sales\Models\OfflineEntry;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * يستقبل ما سُجل دون اتصال. كل عملية تمر بقواعد النظام نفسها، وما لا يُقبل يُحفظ للمراجعة ولا يضيع.
 */
class OfflineSync
{
    /** أقدم من ذلك يراجعه المدير قبل تسجيله */
    private const DAYS = 14;

    public function __construct(private Selling $selling, private CurrentBranch $current) {}

    /** ما يحتاج إليه الجهاز ليعمل وحده. بلا تكلفة ولا أسماء عملاء. */
    public function data(User $user, Branch $branch): array
    {
        return $this->current->asSystem(function () use ($user, $branch) {
            $sell = $user->can('sales.invoice');
            $count = $user->can('stock.count');
            $prices = ItemPrice::where('branch_id', $branch->id)->pluck('retail', 'item_id');
            $stock = $user->can('inventory.view') || $sell ? DB::table('stock_balances')->where('branch_id', $branch->id)->where('quantity', '!=', 0)->get(['item_id', 'warehouse_id', 'quantity'])->groupBy('item_id') : collect();
            $numbers = DB::table('item_numbers')->get(['item_id', 'number'])->groupBy('item_id');
            $customer = Customer::where('is_cash', true)->where('is_active', true)->orderBy('id')->first();

            return [
                'branch' => ['id' => $branch->id, 'name' => $branch->name, 'currency' => $branch->currency_code, 'phone' => $branch->phone, 'tax_number' => $branch->tax_number], 'user' => ['id' => $user->id, 'name' => $user->name],
                'sell' => $sell && $customer, 'count' => $count, 'customer' => $customer?->id, 'tax' => (float) TaxRate::rateOn($branch->id, now()->format('Y-m-d')), 'max_discount' => $user->role->is_system ? 100 : (float) $user->role->max_discount,
                'warehouses' => Warehouse::where('branch_id', $branch->id)->where('is_active', true)->get(['id', 'name']), 'accounts' => $sell ? Account::cash()->orderBy('code')->get(['id', 'name'])->map(fn ($a) => ['id' => $a->id, 'name' => __($a->name)]) : [],
                'items' => Item::where('is_active', true)->with('unit')->orderBy('code')->limit(50000)->get()->map(fn ($i) => [
                    'id' => $i->id, 'code' => $i->code, 'name' => $i->name, 'brand' => $i->brand, 'barcode' => $i->barcode, 'unit' => $i->unit?->name, 'taxable' => $i->is_taxable, 'price' => isset($prices[$i->id]) ? (float) $prices[$i->id] : null,
                    'numbers' => $numbers->get($i->id)?->pluck('number')->all() ?? [], 'stock' => $stock->get($i->id)?->mapWithKeys(fn ($s) => [$s->warehouse_id => (float) $s->quantity])->all() ?: (object) [],
                ]),
                'counts' => $count ? StockCount::with('warehouse', 'lines')->where('branch_id', $branch->id)->where('status', 'draft')->latest('id')->limit(5)->get()->map(fn ($c) => [
                    'id' => $c->id, 'name' => $c->warehouse->name.' '.$c->date->format('Y-m-d'), 'lines' => $c->lines->map(fn ($l) => ['item' => $l->item_id, 'counted' => $l->counted_quantity === null ? null : (float) $l->counted_quantity]),
                ]) : [],
                'at' => now()->format('Y-m-d H:i'),
            ];
        });
    }

    /** @param array{uid: string, type: string, branch_id: int, reference: string, made_at: string, payload: array} $op */
    public function receive(User $user, array $op): OfflineEntry
    {
        $row = ['type' => $op['type'], 'branch_id' => $op['branch_id'], 'user_id' => $user->id, 'reference' => $op['reference'], 'made_at' => $op['made_at'], 'payload' => $op['payload'], 'status' => 'review'];
        $entry = $this->current->asSystem(fn () => OfflineEntry::createOrFirst(['uid' => $op['uid']], $row));
        // وصلت من قبل: يُعاد جوابها الأول
        if (! $entry->wasRecentlyCreated) {
            return $entry;
        }
        $age = $entry->made_at->diffInHours(now(), false);

        return match (true) {
            $age < -12 => $this->hold($entry, __('تاريخ الجهاز متقدم على تاريخ الخادم. راجع ساعة الجهاز.')),
            $age > self::DAYS * 24 => $this->hold($entry, __('سُجلت قبل أكثر من :v1 يومًا.', ['v1' => self::DAYS])),
            default => $this->apply($user, $entry),
        };
    }

    /** يسجل العملية باسم صاحبها، أو باسم من اعتمدها بعد المراجعة. */
    public function apply(User $user, OfflineEntry $entry): OfflineEntry
    {
        try {
            return $this->current->asSystem(fn () => DB::transaction(function () use ($user, $entry) {
                $entry = OfflineEntry::lockForUpdate()->findOrFail($entry->id);
                if ($entry->status !== 'review') {
                    return $entry;
                }
                $this->ensure($user->accessibleBranches()->whereKey($entry->branch_id)->exists(), __('لا تصل إلى فرع هذه العملية.'));
                $id = $entry->type === 'sale' ? $this->sale($user, $entry) : $this->count($entry);
                $entry->update(['status' => 'done', 'message' => null, 'document_id' => $id, 'resolved_by' => $user->id === $entry->user_id ? null : $user->id]);

                return $entry;
            }));
        } catch (ValidationException $e) {
            return $this->hold($entry, collect($e->errors())->flatten()->join(' '));
        }
    }

    private function hold(OfflineEntry $entry, string $message): OfflineEntry
    {
        $this->current->asSystem(fn () => OfflineEntry::whereKey($entry->id)->where('status', 'review')->update(['message' => mb_substr($message, 0, 500)]));

        return $entry->forceFill(['message' => $message, 'status' => 'review']);
    }

    public function drop(User $user, OfflineEntry $entry, string $reason): void
    {
        $done = $this->current->asSystem(fn () => OfflineEntry::whereKey($entry->id)->where('status', 'review')->update(['status' => 'dropped', 'message' => $reason, 'resolved_by' => $user->id]));
        $done && AuditLogger::log('rejected', $entry, ['new' => ['notes' => $reason]], $entry->branch_id);
    }

    private function sale(User $user, OfflineEntry $entry): int
    {
        $p = $entry->payload;
        $this->ensure($user->can('sales.invoice'), __('لا تملك صلاحية تسجيل فواتير البيع.'));
        // بتاريخ يومها على الجهاز، ولا تسبق اليوم
        $date = min($entry->made_at->format('Y-m-d'), now()->format('Y-m-d'));
        $warehouse = Warehouse::where('branch_id', $entry->branch_id)->find($p['warehouse_id']) ?? $this->fail(__('المستودع غير موجود في هذا الفرع.'));
        $this->ensure(Account::cash()->whereKey($p['account_id'])->exists(), __('حساب القبض لم يعد متاحًا.'));
        $customer = Customer::where('is_cash', true)->where('is_active', true)->find($p['customer_id']) ?? $this->fail(__('العميل النقدي لم يعد متاحًا.'));
        $items = Item::whereIn('id', array_column($p['lines'], 'item_id'))->get()->keyBy('id');
        $rate = TaxRate::rateOn($entry->branch_id, $date);
        $lines = array_map(function ($l) use ($items, $rate) {
            $item = $items->get($l['item_id']) ?? $this->fail(__('أحد الأصناف لم يعد موجودًا.'));

            return ['item_id' => $item->id, 'quantity' => (string) $l['quantity'], 'unit_price' => (string) $l['unit_price'], 'discount_percent' => (string) ($l['discount_percent'] ?? 0), 'tax_rate' => $item->is_taxable ? (string) $rate : '0'];
        }, $p['lines']);
        $total = Amounts::invoice($lines, BigDecimal::zero())['total'];
        $this->ensure($total->isEqualTo((string) $p['total']), __('المبلغ المقبوض :v1، والإجمالي حسب ضريبة النظام :v2. راجع نسبة الضريبة.', ['v1' => number_format((float) $p['total'], 2), 'v2' => number_format($total->toFloat(), 2)]));
        $branch = Branch::findOrFail($entry->branch_id);

        return $this->selling->invoiceDirect($user, $warehouse, ['customer_id' => $customer->id, 'date' => $date, 'due_date' => $date, 'currency_code' => $branch->currency_code, 'discount' => '0', 'notes' => 'بيع دون اتصال '.$entry->reference.' - '.$entry->user->name], $lines, ['account_id' => (int) $p['account_id'], 'amount' => (string) $total])->id;
    }

    /** لا تُستبدل كمية غيّرها موظف آخر بعد أن غادر الجهاز الاتصال. */
    private function count(OfflineEntry $entry): int
    {
        $p = $entry->payload;
        $this->ensure($entry->user->can('stock.count'), __('لا يملك صاحبها صلاحية إدخال الجرد.'));
        $doc = StockCount::where('branch_id', $entry->branch_id)->lockForUpdate()->find($p['count_id']);
        $this->ensure($doc && $doc->status === 'draft', __('رُحّل هذا الجرد أو حُذف قبل وصول الكمية.'));
        $line = $doc->lines()->where('item_id', $p['item_id'])->first() ?? $this->fail(__('الصنف ليس في قائمة هذا الجرد.'));
        $now = $line->counted_quantity === null ? null : (float) $line->counted_quantity;
        $base = $p['base'] === null ? null : (float) $p['base'];
        $this->ensure($now === $base || $now === (float) $p['quantity'] || ($p['force'] ?? false), __('غيّر موظف آخر كمية هذا الصنف إلى :v1، وكمية الجهاز :v2.', ['v1' => $now ?? '-', 'v2' => (float) $p['quantity']]));
        $line->update(['counted_quantity' => $p['quantity']]);

        return $doc->id;
    }

    private function ensure(bool $ok, string $message): void
    {
        $ok || $this->fail($message);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['offline' => $message]);
    }
}
