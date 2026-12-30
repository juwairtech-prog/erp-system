<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Country;
use App\Modules\Core\Models\Currency;
use App\Modules\Core\Models\User;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\CompanyEvent;
use App\Modules\Platform\Services\Companies;
use App\Modules\Platform\Services\Tenancy;
use App\Modules\Platform\Support\Design;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** لوحة مزود النظام: الشركات المشتركة وتجديدها وإيقافها. */
class CompanyController
{
    private const MONEY = ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'];
    private const CURRENCIES = ['SAR', 'YER', 'USD'];

    public function __construct(private Companies $companies, private Tenancy $tenancy) {}

    public function index()
    {
        $all = Company::where('is_ready', true)->orderBy('id')->get();
        $paying = $all->reject->isOwner();

        return view('platform.home', [
            'companies' => $all->sortBy(fn ($c) => [$c->isOwner() ? 0 : 1, $c->ends_on?->format('Y-m-d') ?? '9999'])->values(),
            'counts' => ['active' => $paying->filter->isOpen()->count(), 'soon' => $paying->filter(fn ($c) => $c->isOpen() && $c->daysLeft() !== null && $c->daysLeft() <= 30)->count(), 'closed' => $paying->reject->isOpen()->count()],
            'income' => CompanyEvent::whereNotNull('amount')->where('created_at', '>=', now()->startOfYear())->groupBy('currency_code')->selectRaw('currency_code, SUM(amount) as total')->pluck('total', 'currency_code'),
        ]);
    }

    public function create()
    {
        return view('platform.company-form', ['company' => new Company(['grace_days' => 7]), 'design' => Design::DEFAULT, 'templates' => Design::templates(), 'currencies' => Currency::all(), 'countries' => Country::all(), 'paid' => self::CURRENCIES]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->details() + [
            'code' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9-]{1,28}[a-z0-9]$/', Rule::unique('platform.companies', 'code')],
            'business_type' => ['required', Rule::in(array_keys(config('erp.business_types')))], 'reporting_currency' => ['required', Rule::in(Currency::pluck('code'))],
            'country_code' => ['required', Rule::in(Country::pluck('code'))], 'branch_name' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:100'], 'username' => ['required', 'string', 'alpha_dash:ascii', 'max:50'], 'password' => ['required', Password::min(8)->letters()->numbers()],
        ] + $this->period() + Design::rules());
        $data['design'] = array_intersect_key($data, Design::DEFAULT);
        set_time_limit(300);
        $company = $this->companies->create($request->user('platform'), $data);

        return redirect()->route('platform.companies.show', $company)->with('ok', __('أُنشئت شركة :v1. أرسل إليها رابط الدخول واسم المستخدم وكلمة المرور المؤقتة.', ['v1' => $company->name]));
    }

    public function show(Company $company)
    {
        abort_unless($company->is_ready, 404);

        return view('platform.company', [
            'company' => $company->load('events.admin'), 'paid' => self::CURRENCIES,
            'usage' => $this->tenancy->run($company, fn () => [
                'users' => User::where('is_active', true)->count(), 'branches' => Branch::where('is_active', true)->count(),
                'admin' => User::whereHas('role', fn ($q) => $q->where('is_system', true))->orderByDesc('is_active')->orderBy('id')->value('username'),
                'login' => AuditLog::withoutGlobalScopes()->where('action', 'login')->max('created_at'),
            ]),
        ]);
    }

    public function edit(Company $company)
    {
        return view('platform.company-form', ['company' => $company]);
    }

    public function update(Request $request, Company $company)
    {
        $data = $request->validate($this->details());
        $company->update(['name' => $data['company_name']] + collect($data)->except('company_name')->all());
        if ($company->wasChanged()) {
            $this->companies->log($company, $request->user('platform'), 'edited');
        }

        return redirect()->route('platform.companies.show', $company)->with('ok', __('حُفظت بيانات الشركة.'));
    }

    public function renew(Request $request, Company $company)
    {
        abort_if($company->isOwner(), 404);
        $d = $request->validate(['note' => ['nullable', 'string', 'max:255']] + $this->period(true));
        $company = $this->companies->renew($request->user('platform'), $company, (int) $d['months'], $d['amount'] ?? null, $d['amount_currency'] ?? null, $d['note'] ?? null);

        return back()->with('ok', __('جُدد الاشتراك حتى :v1، والنظام مفتوح للشركة الآن.', ['v1' => $company->ends_on->format('Y-m-d')]));
    }

    public function suspend(Request $request, Company $company)
    {
        abort_if($company->isOwner(), 404);
        $this->companies->suspend($request->user('platform'), $company, $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null);

        return back()->with('ok', __('أُوقف النظام عن الشركة. بياناتها محفوظة كما هي.'));
    }

    public function resume(Request $request, Company $company)
    {
        $this->companies->resume($request->user('platform'), $company);

        return back()->with('ok', $company->fresh()->isOpen() ? __('عاد النظام للعمل عند الشركة.') : __('رُفع الإيقاف، لكن الاشتراك منتهٍ. سجّل التجديد ليفتح النظام.'));
    }

    public function password(Request $request, Company $company)
    {
        abort_if($company->isOwner(), 404);
        $data = $request->validate(['password' => ['required', Password::min(8)->letters()->numbers()]]);
        $username = $this->companies->resetAdmin($request->user('platform'), $company, $data['password']);

        return back()->with('ok', __('تغيّرت كلمة مرور :v1. سيطلب منه النظام تغييرها عند الدخول.', ['v1' => $username]));
    }

    private function details(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:150'], 'contact_name' => ['nullable', 'string', 'max:100'], 'contact_phone' => ['nullable', 'string', 'max:30'], 'notes' => ['nullable', 'string', 'max:255'],
            'grace_days' => ['required', 'integer', 'between:0,90'], 'max_users' => ['nullable', 'integer', 'between:1,9999'], 'max_branches' => ['nullable', 'integer', 'between:1,999'],
        ];
    }

    private function period(bool $required = false): array
    {
        return ['months' => [$required ? 'required' : 'nullable', Rule::in(array_keys(Companies::PERIODS))], 'amount' => self::MONEY, 'amount_currency' => ['nullable', 'required_with:amount', Rule::in(self::CURRENCIES)]];
    }
}
