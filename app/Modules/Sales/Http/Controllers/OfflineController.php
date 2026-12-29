<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Core\Models\Setting;
use App\Modules\Inventory\Models\Item;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Services\Tenancy;
use App\Modules\Sales\Models\OfflineEntry;
use App\Modules\Sales\Services\OfflineSync;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OfflineController
{
    public function __construct(private OfflineSync $sync) {}

    /** هيكل الصفحة فقط، بلا بيانات، ليحفظه المتصفح ويفتحه دون اتصال. */
    public function shell(Tenancy $tenancy, string $code)
    {
        $company = Company::where('code', mb_strtolower($code))->where('is_ready', true)->firstOrFail();

        return $tenancy->run($company, fn () => response(view('sales.offline-app', ['company' => $company, 'name' => Setting::get('company_name'), 'logo' => Setting::get('logo_file')])->render()));
    }

    public function token(Request $request, Tenancy $tenancy)
    {
        return response()->json(['token' => csrf_token(), 'company' => $tenancy->company()->code, 'user' => $request->user()->id, 'branches' => $request->user()->accessibleBranches()->get(['id', 'name']), 'branch' => app(\App\Modules\Core\Support\CurrentBranch::class)->id()]);
    }

    public function data(Request $request)
    {
        return response()->json($this->sync->data($request->user(), $request->user()->accessibleBranches()->findOrFail($request->integer('branch'))), 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function store(Request $request)
    {
        $amount = ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:999999999'];
        $ops = $request->validate([
            'user' => ['required', 'integer'], 'ops' => ['required', 'array', 'max:50'], 'ops.*.uid' => ['required', 'uuid'], 'ops.*.type' => ['required', Rule::in(array_keys(OfflineEntry::TYPES))], 'ops.*.reference' => ['required', 'string', 'max:30'], 'ops.*.made_at' => ['required', 'date_format:Y-m-d H:i:s'],
            'ops.*.branch_id' => ['required', 'exists:branches,id'], 'ops.*.payload' => ['required', 'array'],
            'ops.*.payload.warehouse_id' => ['required_if:ops.*.type,sale', 'integer'], 'ops.*.payload.account_id' => ['required_if:ops.*.type,sale', 'integer'], 'ops.*.payload.customer_id' => ['required_if:ops.*.type,sale', 'integer'], 'ops.*.payload.total' => ['required_if:ops.*.type,sale', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999'],
            'ops.*.payload.lines' => ['required_if:ops.*.type,sale', 'array', 'min:1', 'max:200'], 'ops.*.payload.lines.*.item_id' => ['required', 'integer'], 'ops.*.payload.lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'], 'ops.*.payload.lines.*.unit_price' => $amount, 'ops.*.payload.lines.*.discount_percent' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'ops.*.payload.count_id' => ['required_if:ops.*.type,count', 'integer'], 'ops.*.payload.item_id' => ['required_if:ops.*.type,count', 'integer'], 'ops.*.payload.quantity' => ['required_if:ops.*.type,count', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'], 'ops.*.payload.base' => ['nullable', 'numeric'],
        ]);
        // عمليات موظف لا تُسجل باسم غيره
        abort_if((int) $ops['user'] !== $request->user()->id, 409, __('هذه العمليات سجلها موظف آخر على هذا الجهاز. يدخل بحسابه ليرسلها.'));

        return response()->json(['results' => array_map(function ($op) use ($request) {
            $op['payload'] += ['base' => null];
            $e = $this->sync->receive($request->user(), $op);

            return ['uid' => $e->uid, 'status' => $e->status, 'message' => $e->message];
        }, $ops['ops'])]);
    }

    public function index(Request $request)
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(array_keys(OfflineEntry::STATUSES))]])['status'] ?? 'review';
        $entries = OfflineEntry::with('branch', 'user')->where('status', $status)->when(! $this->reviewer($request), fn ($q) => $q->where('user_id', $request->user()->id))->latest('id')->paginate(25)->withQueryString();
        $ids = $entries->flatMap(fn ($e) => $e->type === 'sale' ? array_column($e->payload['lines'], 'item_id') : [$e->payload['item_id']])->unique();

        return view('sales.offline-entries', ['entries' => $entries, 'status' => $status, 'reviewer' => $this->reviewer($request), 'items' => Item::whereIn('id', $ids)->pluck('name', 'id')]);
    }

    public function apply(Request $request, OfflineEntry $entry)
    {
        abort_unless($this->reviewer($request), 403);
        if ($entry->type === 'count' && $request->boolean('force')) {
            $entry->update(['payload' => ['force' => true] + $entry->payload]);
        }
        $entry = $this->sync->apply($request->user(), $entry);

        return $entry->status === 'done' ? back()->with('ok', __('سُجلت العملية :v1.', ['v1' => $entry->reference])) : back()->withErrors(['offline' => $entry->message]);
    }

    public function drop(Request $request, OfflineEntry $entry)
    {
        abort_unless($this->reviewer($request), 403);
        $this->sync->drop($request->user(), $entry, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason']);

        return back()->with('ok', __('استُبعدت العملية :v1.', ['v1' => $entry->reference]));
    }

    private function reviewer(Request $request): bool
    {
        return $request->user()->can('sales.approve') || $request->user()->can('stock.count_post');
    }
}
