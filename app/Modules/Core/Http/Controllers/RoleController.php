<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Role;
use App\Modules\Core\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoleController
{
    public function index()
    {
        return view('roles.index', ['roles' => Role::withCount('users')->orderBy('id')->get()]);
    }

    public function create()
    {
        return view('roles.form', ['role' => new Role]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Role);
    }

    public function edit(Request $request, Role $role)
    {
        $this->authorizeEdit($request, $role);

        return view('roles.form', ['role' => $role]);
    }

    public function update(Request $request, Role $role)
    {
        $this->authorizeEdit($request, $role);

        return $this->save($request, $role);
    }

    public function destroy(Request $request, Role $role)
    {
        $this->authorizeEdit($request, $role);

        if ($role->users()->exists()) {
            return back()->withErrors(['role' => __('لا يُحذف دور مرتبط بمستخدمين. انقلهم إلى دور آخر أولًا.')]);
        }

        DB::transaction(fn () => $role->delete());

        return redirect()->route('roles.index')->with('ok', __('حُذف الدور.'));
    }

    private function save(Request $request, Role $role)
    {
        // لا يمنح المستخدم صلاحية لا يملكها.
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('roles')->ignore($role)],
            'max_discount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.($request->user()->role->is_system ? 100 : (float) $request->user()->role->max_discount)],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in($request->user()->role->permissions())],
        ]);

        DB::transaction(function () use ($role, $data) {
            $before = $role->exists ? $role->permissions() : [];
            $role->fill(['name' => $data['name'], 'max_discount' => $data['max_discount'] ?? 0])->save();
            $role->syncPermissions($data['permissions'] ?? []);
            if ($before !== $role->permissions()) {
                AuditLogger::log('permissions_changed', $role, ['old' => ['permissions' => $before], 'new' => ['permissions' => $role->permissions()]]);
            }
        });

        return redirect()->route('roles.index')->with('ok', __('حُفظ دور :v1.', ['v1' => $role->name]));
    }

    private function authorizeEdit(Request $request, Role $role): void
    {
        abort_if($role->is_system || $role->id === $request->user()->role_id || ! $request->user()->canAssignRole($role), 403);
    }
}
