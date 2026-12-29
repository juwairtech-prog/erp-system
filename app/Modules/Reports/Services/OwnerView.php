<?php

namespace App\Modules\Reports\Services;

use App\Modules\Accounting\Models\Account;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** مال المالك من أول يوم: ما وضعه، وما أضافه، وما سحبه، وما ربحته الشركة، وقيمتها الدفترية اليوم. */
class OwnerView
{
    public function __construct(private FinancialStatements $statements) {}

    public function build(Collection $branches, string $into, string $today): array
    {
        $balance = $this->statements->balance($branches, $today, $into, true);
        $factor = $branches->mapWithKeys(fn ($b) => [$b->id => $this->statements->closing($b, $into, $today)]);
        $value = fn ($r, $side) => round($r->$side * $factor[$r->branch_id], 2);
        $keys = Account::whereIn('system_key', ['capital', 'owner_current', 'opening_balance'])->pluck('id', 'system_key');

        // القيد وعكسه لا أثر لهما، فلا يظهران إضافة وسحبًا
        $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.status', 'posted')->whereIn('l.branch_id', $branches->modelKeys())->where('a.type', 'equity')->where('e.date', '<=', $today)->whereNull('e.reversal_of_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('journal_entries as r')->whereColumn('r.reversal_of_id', 'e.id')->where('r.date', '<=', $today))
            ->groupBy('l.account_id', 'l.branch_id', 'e.date')->orderBy('e.date')->selectRaw('l.account_id, l.branch_id, e.date, SUM(l.debit) as debit, SUM(l.credit) as credit')->get()->groupBy('account_id');
        $of = fn (string $key) => $rows->get($keys[$key] ?? 0, collect());
        $capital = $of('capital');
        $first = $capital->first(fn ($r) => $r->credit > 0)?->date;
        $sum = fn (Collection $c, string $side) => round($c->sum(fn ($r) => $value($r, $side)), 2);
        $opening = $of('opening_balance');
        $owner = $of('owner_current');
        $other = $rows->except($keys->values()->all())->flatten(1);

        $parts = [
            'start' => $sum($capital->where('date', $first), 'credit'), 'opening' => round($sum($opening, 'credit') - $sum($opening, 'debit'), 2),
            'added' => round($sum($capital->where('date', '!=', $first), 'credit') + $sum($owner, 'credit'), 2), 'drawn' => -round($sum($capital, 'debit') + $sum($owner, 'debit'), 2),
            'other' => round($sum($other, 'credit') - $sum($other, 'debit'), 2), 'prior' => $balance['prior']['total'], 'profit' => $balance['profit']['total'],
        ];
        $book = round($balance['totals']['asset']['total'] - $balance['totals']['liability']['total'], 2);

        $by = fn (array $match) => round($balance['asset']->filter(fn ($r) => in_array($r->account->system_key, $match, true))->sum(fn ($r) => $r->amounts['total']), 2);
        $wealth = ['نقد وبنوك' => $by(['cash', 'bank']), 'عند العملاء' => $by(['receivable']), 'المخزون' => $by(['inventory'])];
        $wealth['أصول أخرى'] = round($balance['totals']['asset']['total'] - array_sum($wealth), 2);

        return [
            'parts' => $parts + ['rounding' => round($book - array_sum($parts), 2)], 'book' => $book, 'since' => $first, 'recorded' => $capital->isNotEmpty() || $opening->isNotEmpty(),
            'earned' => round($parts['prior'] + $parts['profit'], 2), 'put' => round($parts['start'] + $parts['opening'] + $parts['added'], 2),
            'wealth' => $wealth, 'owed' => $balance['totals']['liability']['total'], 'unbalanced' => abs($balance['elimination']['difference'] ?? 0) >= 1 || abs($balance['gap']) >= 0.01,
            'months' => $this->months($branches, $into, $today, $factor), 'branches' => $branches->count() > 1 ? $branches->map(fn ($b) => ['label' => $b->name, 'value' => $balance['profit'][$b->id]])->sortByDesc('value')->values()->all() : [],
        ];
    }

    private function months(Collection $branches, string $into, string $today, Collection $factor): array
    {
        $out = ['title' => 'صافي الربح في آخر 12 شهرًا', 'keys' => [], 'series' => [['name' => 'صافي الربح', 'values' => []]]];
        $start = CarbonImmutable::parse($today)->startOfMonth()->subMonths(11);
        for ($i = 0; $i < 12; $i++) {
            $m = $start->addMonths($i);
            $out['keys'][] = $m->format('Y-m');
            $out['series'][0]['values'][] = $this->profit($branches, $m->format('Y-m-d'), min($m->endOfMonth()->format('Y-m-d'), $today), $into, $factor);
        }

        return $out;
    }

    /** شهر سبق أول سعر صرف مسجل يُحوّل بسعر اليوم بدل أن تتوقف الصفحة. */
    private function profit(Collection $branches, string $from, string $to, string $into, Collection $factor): float
    {
        try {
            return $this->statements->income($branches, $from, $to, $into)['net']['total'];
        } catch (ValidationException) {
            $net = $this->statements->income($branches, $from, $to)['net'];

            return round($branches->sum(fn ($b) => $net[$b->id] * $factor[$b->id]), 2);
        }
    }
}
