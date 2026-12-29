<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Purchasing\Http\PurchaseForm;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Services\Purchasing;
use Illuminate\Http\Request;

class ReturnController
{
    public function index()
    {
        return view('purchasing.returns', ['docs' => PurchaseReturn::with('supplier', 'branch', 'invoice')->latest('id')->paginate(25)]);
    }

    public function create(Request $request)
    {
        return view('purchasing.return-form', ['invoice' => PurchaseInvoice::with('lines.item.unit', 'supplier')->findOrFail($request->integer('invoice'))]);
    }

    public function store(Request $request, Purchasing $purchasing)
    {
        $invoice = PurchaseInvoice::findOrFail($request->integer('invoice_id'));
        $data = $request->validate(['date' => PurchaseForm::DATE, 'notes' => ['nullable', 'string', 'max:255']]);
        $doc = $purchasing->returnGoods($request->user(), $invoice, $data['date'], $data['notes'] ?? null, PurchaseForm::quantities($request));

        return redirect()->route('purchase-returns.show', $doc)->with('ok', __('سُجّل المرتجع :v1 وخرجت الكميات من المخزون.', ['v1' => $doc->number]));
    }

    public function show(PurchaseReturn $purchaseReturn)
    {
        return view('purchasing.return', ['doc' => $purchaseReturn->load('lines.item.unit', 'supplier', 'branch', 'invoice', 'user', 'entry')]);
    }
}
