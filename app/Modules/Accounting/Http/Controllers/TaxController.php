<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\TaxRate;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaxController
{
    public function index(Request $request)
    {
        return view('accounting.taxes', [
            'branches' => $request->user()->accessibleBranches()->with('country')->get(),
            'rates' => TaxRate::with('branch')->orderBy('branch_id')->orderByDesc('effective_date')->get()->groupBy('branch_id'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'branches' => ['required', 'array'], 'branches.*' => ['integer'],
            'rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'], 'effective_date' => ['required', 'date_format:Y-m-d', 'after:2000-01-01'],
        ]);
        $branches = $request->user()->accessibleBranches()->whereIn('id', $data['branches'])->get();
        abort_if($branches->count() !== count(array_unique($data['branches'])), 404);

        DB::transaction(function () use ($branches, $data) {
            foreach ($branches as $branch) {
                $old = TaxRate::rateOn($branch->id, $data['effective_date']);
                TaxRate::withoutGlobalScope('branch')->updateOrCreate(['branch_id' => $branch->id, 'effective_date' => $data['effective_date']], ['rate' => $data['rate']]);
                AuditLogger::log('tax_changed', null, ['old' => [$data['effective_date'] => $old], 'new' => [$data['effective_date'] => $data['rate']]], $branch->id);
            }
        });

        return back()->with('ok', __('حُفظت نسبة الضريبة. المستندات السابقة تحتفظ بنسبتها.'));
    }

    /** تُحذف النسبة المستقبلية فقط، أما السارية فتُعدَّل بنسبة جديدة. */
    public function destroy(Request $request, TaxRate $tax)
    {
        abort_unless($request->user()->accessibleBranches()->whereKey($tax->branch_id)->exists(), 404);
        if ($tax->effective_date->format('Y-m-d') <= now()->format('Y-m-d')) {
            throw ValidationException::withMessages(['tax' => __('هذه النسبة بدأ سريانها. أضف نسبة جديدة بتاريخ لاحق بدل حذفها.')]);
        }
        DB::transaction(function () use ($tax) {
            AuditLogger::log('tax_deleted', null, ['old' => [$tax->effective_date->format('Y-m-d') => $tax->rate], 'new' => [$tax->effective_date->format('Y-m-d') => null]], $tax->branch_id);
            $tax->delete();
        });

        return back()->with('ok', __('حُذفت النسبة المستقبلية.'));
    }
}
