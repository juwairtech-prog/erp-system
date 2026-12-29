<?php

namespace App\Modules\Reports\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ExchangeRate;
use App\Modules\Core\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * قائمة الدخل والمركز المالي، بعمود لكل فرع.
 * التجميع: بنود المركز المالي بسعر الإقفال، وبنود الدخل بمتوسط سعر المدة، والفرق في بند ترجمة مستقل.
 */
class FinancialStatements
{
    /** @param Collection<int, Branch> $branches  @param ?string $into عملة التجميع، أو null دون تحويل */
    public function income(Collection $branches, string $from, string $to, ?string $into = null): array
    {
        $factors = $branches->mapWithKeys(fn ($b) => [$b->id => $this->average($b, $into, $from, $to)]);
        $rows = $this->rows($this->sums($branches, ['revenue', 'expense'], $to, $from), $factors, fn ($type) => $type === 'revenue' ? -1 : 1);
        $isCost = fn ($r) => str_starts_with($r->account->code, '51');
        $groups = [
            'revenue' => $rows->filter(fn ($r) => $r->account->type === 'revenue')->values(),
            'cost' => $rows->filter(fn ($r) => $r->account->type === 'expense' && $isCost($r))->values(),
            'expense' => $rows->filter(fn ($r) => $r->account->type === 'expense' && ! $isCost($r))->values(),
        ];
        $totals = array_map(fn ($g) => $this->total($g, $branches), $groups);
        $gross = $this->combine($branches, fn ($id) => $totals['revenue'][$id] - $totals['cost'][$id]);

        return $groups + ['totals' => $totals, 'gross' => $gross, 'net' => $this->combine($branches, fn ($id) => $gross[$id] - $totals['expense'][$id])];
    }

    /** @param bool $eliminate استبعاد الجاري بين الفروع، عند جمع كل فروع الشركة */
    public function balance(Collection $branches, string $to, ?string $into = null, bool $eliminate = false): array
    {
        $year = substr($to, 0, 4).'-01-01';
        $closing = $branches->mapWithKeys(fn ($b) => [$b->id => $this->closing($b, $into, $to)]);
        $average = $branches->mapWithKeys(fn ($b) => [$b->id => $this->average($b, $into, $year, $to)]);
        $rows = $this->rows($this->sums($branches, ['asset', 'liability', 'equity'], $to), $closing, fn ($type) => $type === 'asset' ? 1 : -1);

        $before = CarbonImmutable::parse($year)->subDay()->format('Y-m-d');
        $prior = $this->profits($branches, $before);
        $current = $this->profits($branches, $to, $year);
        $extra = [
            'prior' => $this->combine($branches, fn ($id) => round(($prior[$id] ?? 0) * $closing[$id], 2)),
            'profit' => $this->combine($branches, fn ($id) => round(($current[$id] ?? 0) * $average[$id], 2)),
        ];
        $groups = array_map(fn ($type) => $rows->filter(fn ($r) => $r->account->type === $type)->values(), ['asset' => 'asset', 'liability' => 'liability', 'equity' => 'equity']);
        $totals = array_map(fn ($g) => $this->total($g, $branches), $groups);

        // فرق ترجمة ربح السنة من المتوسط إلى سعر الإقفال، ومعه كسور التقريب
        $translation = $this->combine($branches, fn ($id) => round(($current[$id] ?? 0) * ($closing[$id] - $average[$id]), 2));
        $gap = $this->combine($branches, fn ($id) => $totals['asset'][$id] - $totals['liability'][$id] - $totals['equity'][$id] - $extra['prior'][$id] - $extra['profit'][$id] - $translation[$id]);
        $limit = 0.01 * ($rows->count() + 3);
        foreach ($gap as $id => $v) {
            if ($id !== 'total' && abs($v) <= $limit) {
                $translation[$id] = round($translation[$id] + $v, 2);
                $gap[$id] = 0.0;
            }
        }
        [$translation, $gap] = [$this->combine($branches, fn ($id) => $translation[$id]), $this->combine($branches, fn ($id) => $gap[$id])];

        return $groups + [
            'totals' => $totals, 'prior' => $extra['prior'], 'profit' => $extra['profit'], 'translation' => $translation, 'gap' => $gap['total'],
            'claims' => $this->combine($branches, fn ($id) => $totals['liability'][$id] + $totals['equity'][$id] + $extra['prior'][$id] + $extra['profit'][$id] + $translation[$id]),
            'elimination' => $eliminate ? $this->elimination($groups['asset'], $branches, $closing, $to) : null,
        ];
    }

    /** الجاري بين الفروع يُستبعد، ويحل محله ما أُرسل ولم يُستلم بعد. ما بقي بعدهما فرق يحتاج إلى مراجعة. */
    private function elimination(Collection $assets, Collection $branches, Collection $closing, string $to): array
    {
        $id = Account::system('interbranch')->id;
        $sum = $assets->first(fn ($r) => $r->account->id === $id)?->amounts['total'] ?? 0.0;
        $transit = DB::table('stock_transfers')->whereIn('from_branch_id', $branches->modelKeys())->whereColumn('from_branch_id', '!=', 'to_branch_id')->where('date', '<=', $to)
            ->where(fn ($q) => $q->where('status', 'sent')->orWhere('closed_date', '>', $to))->groupBy('from_branch_id')->selectRaw('from_branch_id, SUM(total) as total')->pluck('total', 'from_branch_id')
            ->map(fn ($v, $b) => round($v * $closing[$b], 2))->sum();

        return ['account_id' => $id, 'interbranch' => round($sum, 2), 'transit' => round($transit, 2), 'difference' => round($sum - $transit, 2)];
    }

    private function sums(Collection $branches, array $types, string $to, ?string $from = null): Collection
    {
        return DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.status', 'posted')->whereIn('l.branch_id', $branches->modelKeys())->whereIn('a.type', $types)->where('e.date', '<=', $to)->when($from, fn ($q) => $q->where('e.date', '>=', $from))
            ->groupBy('l.account_id', 'l.branch_id')->selectRaw('l.account_id, l.branch_id, SUM(l.debit - l.credit) as balance')->get();
    }

    /** @return array<int, float> ربح كل فرع بعملته */
    private function profits(Collection $branches, string $to, ?string $from = null): array
    {
        return $this->sums($branches, ['revenue', 'expense'], $to, $from)->groupBy('branch_id')->map(fn ($g) => -round($g->sum('balance'), 2))->all();
    }

    private function rows(Collection $sums, Collection $factors, callable $sign): Collection
    {
        $byAccount = $sums->groupBy('account_id');

        return Account::whereIn('id', $byAccount->keys())->orderBy('code')->get()->map(function ($account) use ($byAccount, $factors, $sign) {
            $amounts = $factors->map(fn () => 0.0)->all();
            foreach ($byAccount[$account->id] as $s) {
                $amounts[$s->branch_id] = round($s->balance * $sign($account->type) * $factors[$s->branch_id], 2) + 0.0;
            }

            return (object) ['account' => $account, 'amounts' => $amounts + ['total' => round(array_sum($amounts), 2)]];
        })->filter(fn ($r) => array_filter($r->amounts, fn ($v) => abs($v) >= 0.005))->values();
    }

    private function total(Collection $rows, Collection $branches): array
    {
        return $this->combine($branches, fn ($id) => $rows->sum(fn ($r) => $r->amounts[$id]));
    }

    private function combine(Collection $branches, callable $value): array
    {
        $amounts = $branches->mapWithKeys(fn ($b) => [$b->id => round($value($b->id), 2) + 0.0])->all();

        return $amounts + ['total' => round(array_sum($amounts), 2)];
    }

    /** قيمة وحدة من عملة الفرع بعملة التجميع في يوم الإقفال. */
    private function closing(Branch $branch, ?string $into, string $to): float
    {
        if ($into === null || $branch->currency_code === $into) {
            return 1.0;
        }
        $rate = (float) ExchangeRate::rateOn($branch->id, $into, $to);

        return $rate > 0 ? 1 / $rate : throw ValidationException::withMessages(['rate' => __('أدخل سعر صرف :v1 في فرع :v2 بتاريخ :v3 أو قبله، حتى يمكن تجميع القوائم.', ['v1' => $into, 'v2' => $branch->name, 'v3' => $to])]);
    }

    /** متوسط السعر مرجحًا بعدد الأيام التي سرى فيها كل سعر خلال المدة. */
    private function average(Branch $branch, ?string $into, string $from, string $to): float
    {
        if ($into === null || $branch->currency_code === $into) {
            return 1.0;
        }
        $changes = ExchangeRate::withoutGlobalScopes()->where('branch_id', $branch->id)->where('currency_code', $into)->where('effective_date', '<=', $to)->orderBy('effective_date')->get()
            ->mapWithKeys(fn ($r) => [$r->effective_date->format('Y-m-d') => (float) $r->rate]);
        if ($changes->isEmpty()) {
            return $this->closing($branch, $into, $to);
        }
        $end = CarbonImmutable::parse($to)->addDay();
        $dates = $changes->keys();
        $sum = $days = 0;
        foreach ($dates as $i => $date) {
            // قبل أول سعر مسجل يُستعمل أول سعر
            $start = CarbonImmutable::parse($i === 0 ? $from : max($date, $from));
            $stop = isset($dates[$i + 1]) ? CarbonImmutable::parse($dates[$i + 1]) : $end;
            $n = (int) $start->diffInDays($stop);
            if ($n > 0) {
                $sum += $n / $changes[$date];
                $days += $n;
            }
        }

        return $sum / $days;
    }
}
