<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\Platform\Services\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController
{
    public function index(Request $request)
    {
        $users = User::visibleTo($request->user())->with('role', 'branches', 'employee')
            ->when($request->string('q')->trim()->value(), fn ($q, $s) => $q->where(fn ($w) => $w->whereLike('name', "%$s%")->orWhereLike('username', "%$s%")))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('users.index', ['users' => $users]);
    }

    public function create(Request $request)
    {
        $employee = $request->integer('employee') ? $this->reachable($request->user())->whereNull('user_id')->findOrFail($request->integer('employee')) : null;

        return $this->form($request, new User(['is_active' => true, 'all_branches' => false, 'name' => $employee?->name]), $employee);
    }

    public function store(Request $request)
    {
        return $this->save($request, new User);
    }

    public function edit(Request $request, User $user)
    {
        abort_unless($request->user()->canManage($user), 403);

        return $this->form($request, $user);
    }

    public function update(Request $request, User $user)
    {
        abort_unless($request->user()->canManage($user), 403);

        return $this->save($request, $user);
    }

    private function save(Request $request, User $user)
    {
        $actor = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'alpha_dash:ascii', 'max:50', Rule::unique('users')->ignore($user)],
            'role_id' => ['required', Rule::in($this->assignableRoles($actor)->modelKeys())],
            'password' => [$user->exists ? 'nullable' : 'required', Password::min(8)->letters()->numbers()],
            'employee_id' => ['nullable', 'integer'],
            'branches' => ['array'],
            'branches.*' => ['integer', Rule::in($this->assignableBranches($actor)->modelKeys())],
        ]);

        $role = Role::findOrFail($data['role_id']);
        // مدير النظام يصل إلى كل الفروع دائمًا، ولا يمنح هذا الوصول إلا من يملكه.
        $all = $role->is_system || ($actor->all_branches && $request->boolean('all_branches'));
        $branchIds = array_map('intval', $data['branches'] ?? []);

        if (! $all && $branchIds === []) {
            throw ValidationException::withMessages(['branches' => __('اختر فرعًا واحدًا على الأقل.')]);
        }

        $attributes = ['name' => $data['name'], 'username' => $data['username'], 'role_id' => $role->id, 'all_branches' => $all, 'is_active' => $request->boolean('is_active')];

        if ($user->is($actor) && (! $attributes['is_active'] || $role->id !== $actor->role_id || $all !== $actor->all_branches)) {
            throw ValidationException::withMessages(['role_id' => __('لا يمكنك إيقاف حسابك أو تغيير دورك أو نطاق فروعك بنفسك.')]);
        }

        if (filled($data['password'] ?? null)) {
            // كلمة مرور يضعها المدير مؤقتة، ويغيرها صاحب الحساب عند الدخول.
            $attributes += ['password' => $data['password'], 'must_change_password' => ! $user->is($actor)];
        }

        // كل مستخدم موظف، عدا مدير النظام
        $employee = null;
        if (! $role->is_system) {
            $employee = filled($data['employee_id'] ?? null) ? $this->reachable($actor)->where(fn ($q) => $q->whereNull('user_id')->when($user->exists, fn ($w) => $w->orWhere('user_id', $user->id)))->find($data['employee_id']) : ($user->exists ? $user->employee : null);
            if (filled($data['employee_id'] ?? null) && ! $employee) {
                throw ValidationException::withMessages(['employee_id' => __('لهذا الموظف حساب دخول آخر، أو أنه في فرع لا تصل إليه.')]);
            }
            if ($user->is($actor) && $employee && $actor->employee && ! $employee->is($actor->employee)) {
                throw ValidationException::withMessages(['employee_id' => __('لا يمكنك تغيير ملف الموظف المرتبط بحسابك.')]);
            }
            $employee ??= new Employee(['number' => Employee::nextNumber(), 'branch_id' => $branchIds[0] ?? Branch::where('is_active', true)->orderBy('number')->value('id'), 'hired_on' => now()->format('Y-m-d')]);
        }

        $isNew = ! $user->exists;
        DB::transaction(function () use ($user, $attributes, $branchIds, $isNew, $employee) {
            $before = $isNew ? [] : $user->branches()->orderBy('number')->pluck('name')->all();
            $user->fill($attributes);
            if (isset($attributes['password']) && ! $isNew) {
                $user->setRememberToken(null);
                AuditLogger::log('password_reset', $user);
            }
            $user->save();
            app(Tenancy::class)->ensureRoom('max_users', User::where('is_active', true)->count());
            // الملف السابق يبقى موظفًا بلا حساب
            Employee::withoutGlobalScopes()->where('user_id', $user->id)->when($employee?->exists, fn ($q) => $q->whereKeyNot($employee->id))->get()->each->update(['user_id' => null]);
            $employee?->fill(['user_id' => $user->id, 'name' => $user->name])->save();
            $user->branches()->sync($branchIds);
            $after = $user->branches()->orderBy('number')->pluck('name')->all();
            if ($before !== $after) {
                AuditLogger::log('branches_changed', $user, ['old' => ['branches' => $before], 'new' => ['branches' => $after]], $user->auditBranchId());
            }
        });

        return redirect()->route('users.index')->with('ok', $isNew ? __('أُضيف المستخدم :v1.', ['v1' => $user->name]) : __('حُفظت بيانات :v1.', ['v1' => $user->name]));
    }

    private function form(Request $request, User $user, ?Employee $employee = null)
    {
        $employee ??= $user->exists ? $user->employee : null;

        return view('users.form', [
            'user' => $user, 'employee' => $employee,
            'employees' => $this->reachable($request->user())->working()->where(fn ($q) => $q->whereNull('user_id')->when($employee, fn ($w) => $w->orWhere('id', $employee->id)))->orderBy('name')->get(['id', 'number', 'name', 'branch_id']),
            'roles' => $this->assignableRoles($request->user()),
            'branches' => $this->assignableBranches($request->user()),
            'selected' => $user->exists ? $user->branches()->pluck('branches.id')->all() : array_filter([$employee?->branch_id]),
        ]);
    }

    /** موظفو كل الفروع التي يصل إليها، ولو كان يعرض فرعًا واحدًا الآن. */
    private function reachable(User $actor)
    {
        return Employee::withoutGlobalScopes()->whereIn('branch_id', $actor->accessibleBranches()->pluck('id'));
    }

    private function assignableRoles(User $actor)
    {
        return Role::orderBy('id')->get()->filter(fn ($role) => $actor->canAssignRole($role))->values();
    }

    private function assignableBranches(User $actor)
    {
        return $actor->all_branches ? Branch::orderBy('number')->get() : $actor->branches()->orderBy('number')->get();
    }
}
