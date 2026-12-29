<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PeriodController
{
    public function index(Request $request)
    {
        return view('accounting.periods', ['branches' => $request->user()->accessibleBranches()->get()]);
    }

    public function update(Request $request)
    {
        $id = $request->user()->accessibleBranches()->findOrFail($request->integer('branch_id'))->id;
        $data = $request->validate(['closed_through' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']]);
        $date = $data['closed_through'] ?? null;

        DB::transaction(function () use ($id, $date) {
            $branch = Branch::query()->lockForUpdate()->findOrFail($id);
            $drafts = $date ? JournalEntry::withoutGlobalScope('branch')->where('branch_id', $id)->where('status', 'draft')->where('date', '<=', $date)->count() : 0;
            if ($drafts) {
                throw ValidationException::withMessages(['closed_through' => __('في هذه الفترة مسودات لم تُرحَّل، وعددها :v1. رحّلها أو احذفها أولًا.', ['v1' => $drafts])]);
            }
            $branch->update(['closed_through' => $date]);
        });

        return back()->with('ok', $date ? __('أُقفلت الفترة حتى :v1.', ['v1' => $date]) : 'فُتحت كل الفترات.');
    }
}
