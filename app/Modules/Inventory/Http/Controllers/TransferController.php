<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Core\Models\User;
use App\Modules\Inventory\Http\StockLines;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\Stock;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TransferController
{
    public function __construct(private Stock $stock) {}

    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(array_keys(StockTransfer::STATUSES))]]);

        return view('inventory.transfers', ['docs' => StockTransfer::with('fromWarehouse', 'toWarehouse', 'fromBranch', 'toBranch')
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->latest('id')->paginate(25)->withQueryString()]);
    }

    public function create()
    {
        return view('inventory.transfer-form', [
            'from' => Warehouse::with('branch')->where('is_active', true)->orderBy('branch_id')->get(),
            // اسم المستودع المستلم يظهر حتى لو كان في فرع آخر، دون أرصدته.
            'to' => Warehouse::withoutGlobalScope('branch')->with('branch')->where('is_active', true)->whereRelation('branch', 'is_active', true)->orderBy('branch_id')->get(),
            'lines' => StockLines::old(),
        ]);
    }

    public function store(Request $request)
    {
        $lines = StockLines::validate($request);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'notes' => ['nullable', 'string', 'max:255'],
            'to_warehouse_id' => ['required', 'integer', 'different:warehouse_id'],
        ]);
        $from = Warehouse::findOrFail($request->integer('warehouse_id'));
        $to = Warehouse::withoutGlobalScope('branch')->with('branch')->findOrFail($data['to_warehouse_id']);
        $doc = $this->stock->send($request->user(), $from, $to, $data['date'], $data['notes'] ?? null, $lines);

        return redirect()->route('transfers.show', $doc)->with('ok', $doc->status === 'received' ? __('تم النقل بالمستند :v1.', ['v1' => $doc->number]) : __('أُرسل التحويل :v1. يدخل رصيد الفرع المستلم بعد استلامه.', ['v1' => $doc->number]));
    }

    public function show(Request $request, StockTransfer $transfer)
    {
        return view('inventory.transfer', [
            'doc' => $transfer->load('lines.item.unit', 'fromWarehouse', 'toWarehouse', 'fromBranch', 'toBranch', 'user', 'closer'),
            'canReceive' => $this->reaches($request->user(), $transfer->to_branch_id), 'canCancel' => $this->reaches($request->user(), $transfer->from_branch_id),
        ]);
    }

    public function receive(Request $request, StockTransfer $transfer)
    {
        abort_unless($this->reaches($request->user(), $transfer->to_branch_id), 403);
        $this->stock->receive($request->user(), $transfer, $this->date($request));

        return back()->with('ok', __('استُلم التحويل :v1.', ['v1' => $transfer->number]));
    }

    public function cancel(Request $request, StockTransfer $transfer)
    {
        abort_unless($this->reaches($request->user(), $transfer->from_branch_id), 403);
        $this->stock->cancel($request->user(), $transfer, $this->date($request));

        return back()->with('ok', __('أُلغي التحويل :v1 وعادت الكميات إلى المستودع المرسل.', ['v1' => $transfer->number]));
    }

    private function date(Request $request): string
    {
        return $request->validate(['date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']])['date'];
    }

    private function reaches(User $user, int $branchId): bool
    {
        return $user->accessibleBranches()->whereKey($branchId)->exists();
    }
}
