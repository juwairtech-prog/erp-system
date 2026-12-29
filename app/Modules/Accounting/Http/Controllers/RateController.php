<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\ExchangeRate;
use App\Modules\Core\Models\Currency;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\CurrentBranch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RateController
{
    public function index(CurrentBranch $current)
    {
        return view('accounting.rates', [
            'branch' => $current->branch()?->loadMissing('currency'), 'currencies' => Currency::all(),
            'rates' => ExchangeRate::with('branch.currency', 'currency')->orderByDesc('effective_date')->orderByDesc('id')->paginate(30),
        ]);
    }

    public function store(Request $request)
    {
        $branch = $request->user()->accessibleBranches()->findOrFail($request->integer('branch_id'));
        $data = $request->validate([
            'currency_code' => ['required', 'exists:currencies,code', Rule::notIn([$branch->currency_code])],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'rate' => ['required', 'numeric', 'decimal:0,8', 'gt:0', 'max:999999999'],
        ]);

        DB::transaction(function () use ($branch, $data) {
            $key = ['branch_id' => $branch->id, 'currency_code' => $data['currency_code'], 'effective_date' => $data['effective_date']];
            $old = ExchangeRate::query()->where($key)->first()?->rate;
            ExchangeRate::query()->updateOrCreate($key, ['rate' => $data['rate']]);
            $label = "{$data['currency_code']} {$data['effective_date']}";
            AuditLogger::log('rate_changed', null, ['old' => [$label => $old], 'new' => [$label => $data['rate']]], $branch->id);
        });

        return back()->with('ok', __('حُفظ سعر الصرف. القيود السابقة تحتفظ بسعرها.'));
    }
}
