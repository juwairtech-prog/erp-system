<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Sales\Http\SalesForm;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\Selling;
use Illuminate\Http\Request;

class ReturnController
{
    public function index()
    {
        return view('sales.returns', ['docs' => SalesReturn::with('customer', 'branch', 'invoice')->latest('id')->paginate(25)]);
    }

    public function create(Request $request)
    {
        return view('sales.return-form', ['invoice' => SalesInvoice::with('lines.item.unit', 'customer')->findOrFail($request->integer('invoice'))]);
    }

    public function store(Request $request, Selling $selling)
    {
        $invoice = SalesInvoice::findOrFail($request->integer('invoice_id'));
        $data = $request->validate(['date' => SalesForm::DATE, 'notes' => ['nullable', 'string', 'max:255']]);
        $doc = $selling->returnGoods($request->user(), $invoice, $data['date'], $data['notes'] ?? null, SalesForm::quantities($request));

        return redirect()->route('sales-returns.show', $doc)->with('ok', __('سُجّل المرتجع :v1 وعادت الكميات إلى المخزون.', ['v1' => $doc->number]));
    }

    public function show(SalesReturn $salesReturn)
    {
        return view('sales.return', ['doc' => $salesReturn->load('lines.item.unit', 'customer', 'branch', 'invoice', 'user', 'entry')]);
    }
}
