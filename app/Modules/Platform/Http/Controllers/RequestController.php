<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Platform\Models\CompanyRequest;
use App\Modules\Platform\Services\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** اشتراك الشركة كما تراه هي، وطلباتها من المزود. والرد عليها من بوابة المزود. */
class RequestController
{
    public function mine(Tenancy $tenancy)
    {
        $company = $tenancy->company();
        abort_if($company->isOwner(), 404);

        return view('platform.mine', [
            'company' => $company, 'requests' => CompanyRequest::where('company_id', $company->id)->latest('id')->limit(30)->get(),
            'usage' => ['users' => User::where('is_active', true)->count(), 'branches' => Branch::where('is_active', true)->count()],
            'support' => DB::connection('platform')->table('platform_settings')->where('key', 'support')->value('value'),
        ]);
    }

    public function store(Request $request, Tenancy $tenancy)
    {
        abort_if($tenancy->company()->isOwner(), 404);
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(CompanyRequest::TYPES))], 'contact' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:2000']]);
        CompanyRequest::create($data + ['company_id' => $tenancy->company()->id]);

        return back()->with('ok', __('وصل طلبكم إلى مزود النظام. سيظهر الرد هنا.'));
    }

    public function index(Request $request)
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(array_keys(CompanyRequest::STATUSES))]])['status'] ?? null;

        return view('platform.requests', ['requests' => CompanyRequest::with('company')->when($status, fn ($q) => $q->where('status', $status))->orderByRaw("status = 'open' desc")->latest('id')->paginate(25)->withQueryString()]);
    }

    public function reply(Request $request, CompanyRequest $companyRequest)
    {
        $companyRequest->update($request->validate(['reply' => ['required', 'string', 'max:2000']]) + ['status' => 'closed']);

        return back()->with('ok', __('أُرسل الرد إلى الشركة.'));
    }
}
