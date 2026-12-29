<?php

namespace App\Modules\Office\Http\Controllers;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Http\Controllers\LeaveController;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Leave;
use App\Modules\Office\Models\EmployeeRequest;
use App\Modules\Office\Models\LetterTemplate;
use App\Modules\Office\Services\Assistant;
use App\Modules\Office\Services\LetterDocument;
use App\Modules\Office\Services\LetterText;
use App\Modules\Office\Services\Messenger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** طلبات الموظف من الشركة، والبت فيها. */
class RequestsController
{
    public function __construct(private Messenger $messenger) {}

    public function index(Request $request)
    {
        $e = $request->user()->employee;

        return $e ? view('office.requests', ['requests' => EmployeeRequest::withoutGlobalScopes()->where('employee_id', $e->id)->latest('id')->paginate(20)]) : view('office.me-none');
    }

    public function create(Request $request, Assistant $assistant, string $type)
    {
        abort_unless(isset(EmployeeRequest::TYPES[$type]), 404);
        $e = $request->user()->employee;
        if (! $e) {
            return view('office.me-none');
        }

        return view('office.request-form', [
            'type' => $type, 'e' => $e, 'templates' => LetterTemplate::where('type', $type)->where('is_active', true)->orderBy('id')->get(['id', 'name', 'body']), 'words' => LetterText::person($e), 'engine' => $assistant->engine(),
        ]);
    }

    public function store(Request $request, string $type)
    {
        abort_unless(isset(EmployeeRequest::TYPES[$type]), 404);
        $e = $request->user()->employee ?? abort(403);
        $money = ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'];
        $future = ['required', 'date_format:Y-m-d', 'after_or_equal:'.now()->format('Y-m-d')];
        $data = $request->validate(match ($type) {
            'leave' => ['leave_type' => ['required', Rule::in(array_keys(Leave::TYPES))], 'from_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now()->subMonth()->format('Y-m-d')], 'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date']],
            'advance' => ['amount' => $money, 'monthly' => [...$money, 'lte:amount']],
            'raise' => ['amount' => $money],
            'resignation' => ['last_day' => $future],
            'certificate' => ['purpose' => ['required', 'string', 'max:150'], 'template_id' => ['required', Rule::exists('letter_templates', 'id')->where('type', 'certificate')->where('is_active', true)]],
            'bank' => ['bank_name' => ['required', 'string', 'max:80'], 'bank_account' => ['required', 'string', 'regex:/^[A-Za-z0-9 -]{5,40}$/']],
            'other' => ['subject' => ['required', 'string', 'max:150']],
        });
        // خطاب التعريف تكتبه الشركة لا الموظف، فيُؤخذ نصه من القالب
        $body = match ($type) {
            'certificate' => LetterTemplate::findOrFail($data['template_id'])->body,
            'bank' => __('البنك').': '.$data['bank_name']."\n".__('رقم الحساب أو الآيبان').': '.$data['bank_account'],
            default => $request->validate(['body' => ['required', 'string', 'max:5000']])['body'],
        };
        $body = $type === 'bank' ? $body : LetterText::fill($body, LetterText::details($data) + LetterText::person($e));
        $subject = $type === 'other' ? $data['subject'] : ($type === 'certificate' ? LetterTemplate::findOrFail($data['template_id'])->name : EmployeeRequest::TYPES[$type]);
        $r = DB::transaction(function () use ($e, $type, $data, $body, $subject) {
            Employee::withoutGlobalScopes()->lockForUpdate()->find($e->id);
            if ($type !== 'other' && $type !== 'certificate' && EmployeeRequest::withoutGlobalScopes()->where('employee_id', $e->id)->where('type', $type)->where('status', 'pending')->count() >= ($type === 'leave' ? 5 : 1)) {
                throw ValidationException::withMessages(['type' => __('لديك طلب من النوع نفسه ينتظر الرد. ألغه إن أردت إرسال غيره.')]);
            }

            return EmployeeRequest::create(['branch_id' => $e->branch_id, 'employee_id' => $e->id, 'type' => $type, 'subject' => $subject, 'data' => collect($data)->except('template_id', 'subject')->all(), 'body' => $body]);
        });
        AuditLogger::log('created', $r->setRelation('employee', $e), [], $e->branch_id);
        $reviewers = User::with('role', 'branches')->where('is_active', true)->get()->filter(fn ($u) => $u->hasPermission('hr.requests') && ($u->all_branches || $u->branches->contains('id', $e->branch_id)))->modelKeys();
        $this->messenger->notify($reviewers, __($subject).' - '.$e->name, __('طلب جديد ينتظر ردك.'), route('requests.show', $r, false));

        return redirect()->route('requests.show', $r)->with('ok', __('أُرسل طلبك. ستصلك رسالة عند الرد عليه.'));
    }

    public function show(Request $request, int $employeeRequest)
    {
        [$r, $mine] = $this->find($request, $employeeRequest);

        return view('office.request', ['r' => $r->load('employee.branch', 'decider'), 'mine' => $mine]);
    }

    public function cancel(Request $request, int $employeeRequest)
    {
        [$r, $mine] = $this->find($request, $employeeRequest);
        abort_unless($mine, 403);
        if (! EmployeeRequest::withoutGlobalScopes()->whereKey($r->id)->where('status', 'pending')->update(['status' => 'cancelled'])) {
            throw ValidationException::withMessages(['status' => __('سبق الرد على هذا الطلب.')]);
        }

        return back()->with('ok', __('أُلغي الطلب.'));
    }

    public function export(Request $request, LetterDocument $letters, int $employeeRequest, string $format)
    {
        [$r] = $this->find($request, $employeeRequest);
        abort_if($r->type === 'bank', 404);
        $e = $r->employee;
        $official = $r->type === 'certificate';
        abort_if($official && $r->status !== 'approved', 403);

        return $letters->download([
            'title' => $r->subject, 'date' => ($official ? $r->decided_at : $r->created_at)->format('Y-m-d'), 'recipient' => $official ? 'إلى: '.$r->data['purpose'] : 'السادة إدارة '.LetterDocument::brand()['company_name'].' المحترمين', 'body' => $r->body,
            'sign' => $official ? ['إدارة الموارد البشرية', LetterDocument::brand()['company_name']] : ['مقدم الطلب', $e->name, 'الرقم الوظيفي: '.$e->number], 'stamp' => $official,
        ], $format, $r->subject.' - '.$e->name);
    }

    public function review(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(array_keys(EmployeeRequest::STATUSES))]]);

        return view('office.review', ['requests' => EmployeeRequest::with('employee')->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->orderByRaw("status = 'pending' desc")->latest('id')->paginate(25)->withQueryString()]);
    }

    /** القبول ينفذ ما لا يمس المال: الإجازة وآخر يوم عمل والحساب البنكي. السلفة والزيادة تُنفذان من شاشتيهما. */
    public function decide(Request $request, int $employeeRequest)
    {
        $d = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected'])], 'decision_note' => ['nullable', 'string', 'max:255'], 'body' => ['nullable', 'string', 'max:5000']]);
        $user = $request->user();
        $r = DB::transaction(function () use ($employeeRequest, $d, $user) {
            $r = EmployeeRequest::query()->lockForUpdate()->findOrFail($employeeRequest);
            abort_if($r->employee->user_id === $user->id, 403, __('لا تبت في طلبك بنفسك.'));
            if ($r->status !== 'pending') {
                throw ValidationException::withMessages(['status' => __('سبق الرد على هذا الطلب.')]);
            }
            if ($d['status'] === 'approved') {
                match ($r->type) {
                    'leave' => LeaveController::record($r->employee, ['type' => $r->data['leave_type'], 'from_date' => $r->data['from_date'], 'to_date' => $r->data['to_date']], $r->employee->user ?? $user, $user),
                    'resignation' => $r->employee->update(['left_on' => max($r->data['last_day'], $r->employee->hired_on->format('Y-m-d'))]),
                    'bank' => $r->employee->update(['bank_name' => $r->data['bank_name'], 'bank_account' => $r->data['bank_account']]),
                    default => null,
                };
                $r->type === 'certificate' && filled($d['body'] ?? null) && $r->body = $d['body'];
            }
            $r->fill(['status' => $d['status'], 'decision_note' => $d['decision_note'] ?? null, 'decided_by' => $user->id, 'decided_at' => now()])->save();
            AuditLogger::log($d['status'], $r, [], $r->branch_id);

            return $r;
        });
        $r->employee->user_id && $this->messenger->notify([$r->employee->user_id], ($r->status === 'approved' ? __('قُبل طلبك') : __('رُفض طلبك')).': '.__($r->subject), $r->decision_note ?: __('افتح الطلب لترى التفاصيل.'), route('requests.show', $r, false));

        return back()->with('ok', $r->status === 'approved' ? __('قُبل الطلب، وأُبلغ الموظف.') : __('رُفض الطلب، وأُبلغ الموظف.'));
    }

    /** @return array{EmployeeRequest, bool} الطلب، وهل هو لصاحب الحساب */
    private function find(Request $request, int $id): array
    {
        $r = EmployeeRequest::withoutGlobalScopes()->findOrFail($id);
        $user = $request->user();
        $mine = $user->employee && $r->employee_id === $user->employee->id;
        abort_unless($mine || ($user->can('hr.requests') && $user->accessibleBranches()->whereKey($r->branch_id)->exists()), 404);

        return [$r, $mine];
    }
}
