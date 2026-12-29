<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockController
{
    public function __invoke(Request $request)
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'warehouse_id' => ['nullable', 'integer']]);
        $balances = StockBalance::with('item.unit', 'warehouse.branch')
            ->join('items', 'items.id', '=', 'stock_balances.item_id')->select('stock_balances.*')
            ->where('quantity', '>', 0)
            ->when($f['warehouse_id'] ?? null, fn ($q, $v) => $q->where('warehouse_id', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->whereHas('item', fn ($i) => $i->search($v)))
            ->orderBy('items.code')->orderBy('warehouse_id')->paginate(50)->withQueryString();

        return view('inventory.stock', [
            'balances' => $balances, 'warehouses' => Warehouse::with('branch')->orderBy('branch_id')->get(),
            'check' => $request->user()->can('inventory.cost') ? $this->ledgerCheck() : null,
        ]);
    }

    /** قيمة المخزون في كل فرع مقابل رصيد حساب المخزون. */
    private function ledgerCheck()
    {
        $stock = StockBalance::query()->join('branches as b', 'b.id', '=', 'stock_balances.branch_id')->groupBy('b.id', 'b.name', 'b.currency_code')
            ->orderBy('b.id')->selectRaw('b.id, b.name, b.currency_code, SUM(stock_balances.value) as value')->toBase()->get();
        $ledger = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('e.status', 'posted')
            ->where('l.account_id', Account::system('inventory')->id)->whereIn('l.branch_id', $stock->pluck('id'))
            ->groupBy('l.branch_id')->selectRaw('l.branch_id, SUM(l.debit - l.credit) as balance')->pluck('balance', 'branch_id');

        return $stock->each(fn ($s) => $s->ledger = (float) ($ledger[$s->id] ?? 0));
    }
}
