<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Core\Models\Currency;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Reports\Services\FinancialStatements;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StatementController
{
    public function __construct(private FinancialStatements $statements, private CurrentBranch $current) {}

    public function income(Request $request)
    {
        $s = $this->scope($request);

        return view('reports.income', $s + ['r' => $this->statements->income($s['branches'], $s['from'], $s['to'], $s['into'])]);
    }

    public function balance(Request $request)
    {
        $s = $this->scope($request);

        return view('reports.balance', $s + ['r' => $this->statements->balance($s['branches'], $s['to'], $s['into'], $s['into'] !== null)]);
    }

    /** أعمار الديون اليوم. مجموع الأعمدة يساوي رصيد الحساب دائمًا، وما ليس فاتورة يظهر في عمود «أخرى». */
    public function aging(Request $request, string $party)
    {
        [$model, $table, $account, $sign] = $party === 'customers' ? [SalesInvoice::class, 'customers', 'receivable', 1] : [PurchaseInvoice::class, 'suppliers', 'payable', -1];
        $key = $party === 'customers' ? 'customer_id' : 'supplier_id';
        $branches = $this->current->branch() ? [$this->current->id()] : $this->current->available()->modelKeys();
        $today = now()->format('Y-m-d');
        $name = (new $model)->getTable();
        $days = 'DATEDIFF(?, d.due_date)';
        $due = 'ROUND((d.total - d.returned - d.paid) * d.exchange_rate, 2)';
        $buckets = ['b0' => "$days <= 0", 'b30' => "$days BETWEEN 1 AND 30", 'b60' => "$days BETWEEN 31 AND 60", 'b90' => "$days BETWEEN 61 AND 90", 'b91' => "$days > 90"];
        $open = DB::table("$name as d")->join('branches as b', 'b.id', '=', 'd.branch_id')->whereIn('d.branch_id', $branches)->whereRaw('d.total - d.returned - d.paid <> 0')
            ->groupBy("d.$key", 'b.currency_code')->selectRaw("d.$key as party_id, b.currency_code, ".implode(', ', array_map(fn ($k, $c) => "SUM(CASE WHEN $c THEN $due ELSE 0 END) as $k", array_keys($buckets), $buckets)), array_fill(0, 5, $today))
            ->get()->keyBy(fn ($r) => $r->party_id.$r->currency_code);
        $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('branches as b', 'b.id', '=', 'l.branch_id')->leftJoin("$table as p", 'p.id', '=', 'l.party_id')
            ->where('e.status', 'posted')->whereIn('l.branch_id', $branches)->where('l.account_id', Account::system($account)->id)
            ->groupBy('l.party_id', 'p.name', 'b.currency_code')->selectRaw("l.party_id, p.name, b.currency_code, SUM(l.debit - l.credit) * $sign as balance")->orderBy('b.currency_code')->orderByDesc('balance')->get()
            ->each(function ($r) use ($open, $buckets) {
                $o = $open->get($r->party_id.$r->currency_code);
                foreach (array_keys($buckets) as $k) {
                    $r->$k = (float) ($o->$k ?? 0);
                }
                $r->other = round($r->balance - $r->b0 - $r->b30 - $r->b60 - $r->b90 - $r->b91, 2);
            })->filter(fn ($r) => abs($r->balance) >= 0.005 || abs($r->other) >= 0.005)->values();

        return view('reports.aging', ['party' => $party, 'groups' => $rows->groupBy('currency_code'), 'branch' => $this->current->branch()]);
    }

    /** إقرار الضريبة: من سطور المستندات، ومقارنة بحسابي الضريبة في الأستاذ. */
    public function tax(Request $request)
    {
        $d = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        [$from, $to] = [$d['from'] ?? now()->startOfQuarter()->format('Y-m-d'), $d['to'] ?? now()->format('Y-m-d')];
        $branches = $this->current->branch() ? [$this->current->id()] : $this->current->available()->modelKeys();
        $part = fn (string $lines, string $docs, string $fk, string $rate) => DB::table("$lines as l")->join("$docs as d", 'd.id', '=', "l.$fk")->join('branches as b', 'b.id', '=', 'd.branch_id')
            ->when($rate === 's.tax_rate', fn ($q) => $q->join($docs === 'sales_returns' ? 'sales_invoice_lines as s' : 'purchase_invoice_lines as s', 's.id', '=', $docs === 'sales_returns' ? 'l.sales_invoice_line_id' : 'l.purchase_invoice_line_id'))
            ->whereIn('d.branch_id', $branches)->whereBetween('d.date', [$from, $to])->groupBy('b.currency_code', DB::raw($rate))
            ->selectRaw("b.currency_code, $rate as rate, SUM(ROUND(l.net * d.exchange_rate, 2)) as net, SUM(ROUND(l.tax * d.exchange_rate, 2)) as tax")->get();
        $sections = [
            'sales' => $part('sales_invoice_lines', 'sales_invoices', 'sales_invoice_id', 'l.tax_rate'), 'sales_returns' => $part('sales_return_lines', 'sales_returns', 'sales_return_id', 's.tax_rate'),
            'purchases' => $part('purchase_invoice_lines', 'purchase_invoices', 'purchase_invoice_id', 'l.tax_rate'), 'purchase_returns' => $part('purchase_return_lines', 'purchase_returns', 'purchase_return_id', 's.tax_rate'),
            'costs' => DB::table('landed_costs as d')->join('branches as b', 'b.id', '=', 'd.branch_id')->whereIn('d.branch_id', $branches)->whereBetween('d.date', [$from, $to])->where('d.tax', '<>', 0)
                ->groupBy('b.currency_code')->selectRaw('b.currency_code, NULL as rate, SUM(d.amount) as net, SUM(d.tax) as tax')->get(),
        ];
        $ledger = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('branches as b', 'b.id', '=', 'l.branch_id')
            ->where('e.status', 'posted')->whereIn('l.branch_id', $branches)->whereBetween('e.date', [$from, $to])->whereIn('a.system_key', ['vat_output', 'vat_input'])
            ->groupBy('b.currency_code')->selectRaw("b.currency_code, SUM(CASE WHEN a.system_key = 'vat_output' THEN l.credit - l.debit ELSE 0 END) as output, SUM(CASE WHEN a.system_key = 'vat_input' THEN l.debit - l.credit ELSE 0 END) as input")->get()->keyBy('currency_code');

        return view('reports.tax', ['from' => $from, 'to' => $to, 'sections' => $sections, 'ledger' => $ledger, 'branch' => $this->current->branch()]);
    }

    private function scope(Request $request): array
    {
        $available = $this->current->available();
        $codes = $available->pluck('currency_code')->unique()->values()->all();
        $d = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'view' => ['nullable', 'string', 'max:10']]);
        $report = Setting::get('reporting_currency', 'SAR');
        // من يصل إلى كل الفروع يختار: القوائم المجمعة، أو فروع عملة واحدة
        $view = $this->current->branch() ? $this->current->branch()->currency_code : ((in_array($d['view'] ?? null, $codes, true)) ? $d['view'] : 'all');
        $branches = $this->current->branch() ? $available->where('id', $this->current->id())->values() : ($view === 'all' ? $available : $available->where('currency_code', $view)->values());

        return [
            'from' => $d['from'] ?? now()->startOfYear()->format('Y-m-d'), 'to' => $d['to'] ?? now()->format('Y-m-d'), 'branches' => $branches, 'view' => $view, 'codes' => $this->current->branch() ? [] : $codes,
            'into' => $view === 'all' ? $report : null, 'currency' => Currency::find($view === 'all' ? $report : $view), 'branch' => $this->current->branch(),
        ];
    }
}
