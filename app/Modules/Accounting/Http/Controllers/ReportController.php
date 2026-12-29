<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Core\Models\Currency;
use App\Modules\Core\Support\CurrentBranch;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController
{
    public function __construct(private LedgerReport $report, private CurrentBranch $current) {}

    public function trialBalance(Request $request)
    {
        $f = $this->filters($request);

        return view('accounting.trial-balance', $f + ['rows' => $this->report->trialBalance($f['currency'], $f['from'], $f['to'])]);
    }

    public function statement(Request $request)
    {
        $f = $this->filters($request);
        $account = $request->filled('account_id') ? Account::where('is_group', false)->findOrFail($request->integer('account_id')) : null;

        return view('accounting.statement', $f + [
            'account' => $account, 'accounts' => Account::where('is_group', false)->orderBy('code')->get(['id', 'code', 'name']),
            'result' => $account ? $this->report->statement($account, $f['currency'], $f['from'], $f['to']) : null,
        ]);
    }

    /** عند عرض كل الفروع تُجمع الفروع ذات العملة الواحدة فقط. */
    private function filters(Request $request): array
    {
        $codes = $this->current->branch() ? [$this->current->branch()->currency_code] : $this->current->available()->pluck('currency_code')->unique()->values()->all();
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', Rule::in(Currency::pluck('code'))],
        ]);
        $currency = in_array($data['currency'] ?? null, $codes, true) ? $data['currency'] : ($codes[0] ?? 'SAR');

        return [
            'from' => $data['from'] ?? now()->startOfYear()->format('Y-m-d'), 'to' => $data['to'] ?? now()->format('Y-m-d'),
            'currency' => $currency, 'currencies' => Currency::whereIn('code', $codes)->get(), 'branch' => $this->current->branch(),
        ];
    }
}
