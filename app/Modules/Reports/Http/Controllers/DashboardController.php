<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Services\Journal;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Reports\Services\Dashboards;
use App\Modules\Reports\Services\OwnerView;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DashboardController
{
    public const PERIODS = ['month' => 'هذا الشهر', 'last_month' => 'الشهر الماضي', 'quarter' => 'هذا الربع', 'year' => 'هذه السنة', 'custom' => 'مدة أخرى'];

    /** حركات المالك: [الاسم، حساب حقوق الملكية، هل يدخل المال إلى الشركة] */
    public const MOVES = ['capital' => ['إضافة رأس مال', 'capital', true], 'drawing' => ['مسحوبات شخصية', 'owner_current', false], 'deposit' => ['إيداع من المالك', 'owner_current', true]];

    public function __construct(private CurrentBranch $current) {}

    public function show(Request $request, Dashboards $dashboards, string $section)
    {
        abort_unless($request->user()->can(Dashboards::ALL[$section][0]), 403);
        $d = $request->validate(['period' => ['nullable', Rule::in(array_keys(self::PERIODS))], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'currency' => ['nullable', 'string', 'size:3']]);
        $period = $d['period'] ?? 'month';
        $now = now()->toImmutable();
        [$from, $to] = match ($period) {
            'month' => [$now->startOfMonth(), $now], 'last_month' => [$now->startOfMonth()->subMonth(), $now->startOfMonth()->subDay()],
            'quarter' => [$now->startOfQuarter(), $now], 'year' => [$now->startOfYear(), $now],
            'custom' => [$now->parse($d['from'] ?? $now->startOfMonth()), $now->parse($d['to'] ?? $now)],
        };
        if ($to->lt($from) || $from->diffInYears($to) >= 5) {
            throw ValidationException::withMessages(['from' => __('اختر مدة صحيحة لا تزيد على خمس سنوات.')]);
        }
        // لا تُجمع عملتان في رقم واحد
        $all = $this->current->branch() ? collect([$this->current->branch()]) : $this->current->available();
        $codes = $all->pluck('currency_code')->unique()->values()->all();
        $code = in_array($d['currency'] ?? null, $codes, true) ? $d['currency'] : ($codes[0] ?? '');
        $branches = \App\Modules\Core\Models\Branch::whereIn('id', $all->where('currency_code', $code)->pluck('id'))->get();
        [$from, $to] = [$from->format('Y-m-d'), $to->format('Y-m-d')];

        return view('reports.dashboard', $dashboards->build($section, $request->user(), $branches, $from, $to) + compact('section', 'period', 'from', 'to', 'codes', 'code') + ['branch' => $this->current->branch()]);
    }

    public function owner(OwnerView $view)
    {
        $branch = $this->current->branch();
        $branches = $branch ? \App\Modules\Core\Models\Branch::whereKey($branch->id)->get() : $this->current->available();
        $into = $branch ? $branch->currency_code : Setting::get('reporting_currency', 'SAR');
        $o = $error = null;
        try {
            $o = $view->build($branches, $into, now()->format('Y-m-d'));
        } catch (ValidationException $e) {
            // غالبًا سعر صرف ناقص. الصفحة تفتح وتقول ما ينقصها
            $error = $e->getMessage();
        }

        return view('reports.owner', ['o' => $o, 'error' => $error, 'code' => $into, 'branch' => $branch, 'branches' => $this->current->available(), 'accounts' => Account::cash()->orderBy('code')->get()]);
    }

    public function move(Request $request, Journal $journal)
    {
        $d = $request->validate([
            'kind' => ['required', Rule::in(array_keys(self::MOVES))], 'branch_id' => ['required', Rule::in($request->user()->accessibleBranches()->pluck('id'))], 'account_id' => ['required', Rule::in(Account::cash()->pluck('id'))],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999'], 'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'notes' => ['nullable', 'string', 'max:150'],
        ]);
        [$name, $key, $in] = self::MOVES[$d['kind']];
        $branch = $request->user()->accessibleBranches()->findOrFail($d['branch_id']);
        [$debit, $credit] = $in ? [$d['account_id'], Account::system($key)->id] : [Account::system($key)->id, $d['account_id']];
        $entry = $journal->record($request->user(), $branch, ['date' => $d['date'], 'description' => $name.(filled($d['notes'] ?? null) ? ': '.$d['notes'] : '')], [['account_id' => $debit, 'debit' => $d['amount'], 'credit' => '0'], ['account_id' => $credit, 'debit' => '0', 'credit' => $d['amount']]]);

        return back()->with('ok', __('سُجلت الحركة بالقيد :v1.', ['v1' => $entry->number]));
    }
}
