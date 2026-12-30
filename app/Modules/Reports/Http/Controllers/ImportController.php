<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Modules\Purchasing\Http\PurchaseForm;
use App\Modules\Reports\Services\Importer;
use App\Modules\Reports\Services\ImportTemplate;
use App\Modules\Reports\Services\SheetReader;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ImportController
{
    public function show()
    {
        return view('reports.import', ['branch' => PurchaseForm::branch()]);
    }

    public function template(ImportTemplate $template, string $type)
    {
        return response($template->build($type), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => "attachment; filename=\"$type-template.xlsx\"", 'Cache-Control' => 'no-store']);
    }

    public function store(Request $request, SheetReader $reader, Importer $importer)
    {
        $branch = PurchaseForm::posted($request);
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(Importer::COLUMNS))], 'date' => PurchaseForm::DATE, 'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv']]);
        set_time_limit(300);
        $file = $request->file('file');
        $r = $importer->import($request->user(), $data['type'], $reader->rows($file->getRealPath(), strtolower($file->getClientOriginalExtension())), $branch, $data['date']);

        return back()->with('ok', __('اكتمل الاستيراد: :v1 جديد، و:v2 محدّث.', ['v1' => $r['created'], 'v2' => $r['updated']]));
    }
}
