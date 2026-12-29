<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** تقارير الأستاذ من القيود المرحّلة فقط. كل تقرير بعملة واحدة، فلا تُجمع عملات مختلفة. */
class LedgerReport
{
    /** يطبق BranchScoped تلقائيًا نطاق الفرع الحالي. */
    private function lines(string $currency): Builder
    {
        return JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->join('branches as b', 'b.id', '=', 'journal_lines.branch_id')
            ->where('e.status', 'posted')->where('b.currency_code', $currency);
    }

    /** @return Collection<int, object{account: Account, opening: float, debit: float, credit: float, closing: float}> */
    public function trialBalance(string $currency, string $from, string $to): Collection
    {
        $sums = $this->lines($currency)->where('e.date', '<=', $to)
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id,
                SUM(CASE WHEN e.date < ? THEN journal_lines.debit - journal_lines.credit ELSE 0 END) as opening,
                SUM(CASE WHEN e.date >= ? THEN journal_lines.debit ELSE 0 END) as total_debit,
                SUM(CASE WHEN e.date >= ? THEN journal_lines.credit ELSE 0 END) as total_credit', [$from, $from, $from])
            ->toBase()->get()->keyBy('account_id');

        return Account::query()->whereIn('id', $sums->keys())->orderBy('code')->get()->map(function ($account) use ($sums) {
            $s = $sums[$account->id];

            return (object) [
                'account' => $account, 'opening' => (float) $s->opening, 'debit' => (float) $s->total_debit, 'credit' => (float) $s->total_credit,
                'closing' => round($s->opening + $s->total_debit - $s->total_credit, 2),
            ];
        });
    }

    /** @return array{opening: float, rows: Collection} */
    public function statement(Account $account, string $currency, string $from, string $to, ?array $party = null): array
    {
        $lines = fn () => $this->lines($currency)->when($party, fn ($q) => $q->where('party_type', $party[0])->where('party_id', $party[1]));
        $opening = (float) $lines()->where('journal_lines.account_id', $account->id)->where('e.date', '<', $from)
            ->selectRaw('COALESCE(SUM(journal_lines.debit - journal_lines.credit), 0) as balance')->toBase()->value('balance');

        $balance = $opening;
        $rows = $lines()->where('journal_lines.account_id', $account->id)->whereBetween('e.date', [$from, $to])
            ->orderBy('e.date')->orderBy('e.id')->orderBy('journal_lines.id')
            ->select('e.id as entry_id', 'e.number', 'e.date', 'e.description as entry_description', 'b.name as branch', 'journal_lines.*')
            ->toBase()->get()->each(function ($row) use (&$balance) {
                $row->balance = $balance = round($balance + $row->debit - $row->credit, 2);
            });

        return ['opening' => $opening, 'rows' => $rows, 'closing' => $balance];
    }
}
