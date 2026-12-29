<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Core\Support\CurrentBranch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** ربح المبيعات بعد المرتجعات، بعملة الفرع وقبل الضريبة. لا تُجمع عملتان في رقم واحد. */
class ProfitController
{
    public const GROUPS = ['item' => 'الصنف', 'customer' => 'العميل', 'branch' => 'الفرع', 'invoice' => 'الفاتورة', 'user' => 'البائع', 'month' => 'الشهر'];

    public function __invoke(Request $request, CurrentBranch $current)
    {
        $d = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'by' => ['nullable', Rule::in(array_keys(self::GROUPS))]]);
        [$from, $to, $by] = [$d['from'] ?? now()->startOfMonth()->format('Y-m-d'), $d['to'] ?? now()->format('Y-m-d'), $d['by'] ?? 'item'];
        $branches = $current->branch() ? [$current->id()] : $current->available()->modelKeys();

        $lines = DB::table('sales_invoice_lines as l')->join('sales_invoices as h', 'h.id', '=', 'l.sales_invoice_id')
            ->selectRaw('h.branch_id, h.customer_id, h.user_id, h.id as invoice_id, h.date, l.item_id, l.quantity, l.base_net as net, l.cost')
            ->unionAll(DB::table('sales_return_lines as l')->join('sales_returns as h', 'h.id', '=', 'l.sales_return_id')->join('sales_invoices as i', 'i.id', '=', 'h.sales_invoice_id')
                ->selectRaw('h.branch_id, h.customer_id, i.user_id, i.id, h.date, l.item_id, -l.quantity, -l.base_net, -l.cost'));
        [$key, $label] = [
            'item' => ['x.item_id', "CONCAT(i.code, ' - ', i.name)"], 'customer' => ['x.customer_id', 'c.name'], 'branch' => ['x.branch_id', 'b.name'],
            'invoice' => ['x.invoice_id', 's.number'], 'user' => ['x.user_id', 'u.name'], 'month' => ["DATE_FORMAT(x.date, '%Y-%m')", "DATE_FORMAT(x.date, '%Y-%m')"],
        ][$by];
        $base = fn () => DB::query()->fromSub($lines, 'x')->join('branches as b', 'b.id', '=', 'x.branch_id')->whereIn('x.branch_id', $branches)->whereBetween('x.date', [$from, $to]);
        $rows = $base()->join('items as i', 'i.id', '=', 'x.item_id')->join('customers as c', 'c.id', '=', 'x.customer_id')->join('sales_invoices as s', 's.id', '=', 'x.invoice_id')->join('users as u', 'u.id', '=', 'x.user_id')
            ->groupByRaw("$key, b.currency_code")->selectRaw("$key as id, MAX($label) as label, b.currency_code, SUM(x.quantity) as quantity, SUM(x.net) as net, SUM(x.cost) as cost, SUM(x.net - x.cost) as profit")
            ->orderBy('b.currency_code')->orderByDesc($by === 'month' ? 'id' : 'profit')->paginate(50)->withQueryString();

        return view('sales.profit', [
            'rows' => $rows, 'from' => $from, 'to' => $to, 'by' => $by,
            'totals' => $base()->groupBy('b.currency_code')->selectRaw('b.currency_code, SUM(x.net) as net, SUM(x.cost) as cost')->get(),
        ]);
    }
}
