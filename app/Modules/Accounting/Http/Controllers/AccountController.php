<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController
{
    public function index()
    {
        $byParent = Account::orderBy('code')->get()->groupBy(fn ($a) => $a->parent_id ?? 0);
        $tree = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$tree, $byParent) {
            foreach ($byParent[$parent] ?? [] as $account) {
                $tree[] = [$account, $depth];
                $walk($account->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return view('accounting.accounts', ['tree' => $tree]);
    }

    public function create(Request $request)
    {
        return $this->form(new Account(['parent_id' => $request->integer('parent') ?: null, 'is_active' => true, 'is_group' => false]));
    }

    public function store(Request $request)
    {
        return $this->save($request, new Account);
    }

    public function edit(Account $account)
    {
        return $this->form($account);
    }

    public function update(Request $request, Account $account)
    {
        return $this->save($request, $account);
    }

    private function form(Account $account)
    {
        return view('accounting.account-form', [
            'account' => $account,
            'parents' => Account::where('is_group', true)->when($account->exists, fn ($q) => $q->whereKeyNot($account->id))->orderBy('code')->get(),
            'locked' => $account->exists && ($account->hasMovements() || $account->system_key || $account->parent_id === null),
        ]);
    }

    private function save(Request $request, Account $account)
    {
        // حساب عليه حركة أو يعتمد عليه النظام: يتغير اسمه فقط، ولا يتغير موضعه أو نوعه.
        $locked = $account->exists && ($account->hasMovements() || $account->system_key || $account->parent_id === null);
        $rules = ['name' => ['required', 'string', 'max:120']];
        if (! $locked) {
            $rules += [
                'code' => ['required', 'string', 'max:20', 'regex:/^[0-9]+$/', Rule::unique('accounts')->ignore($account)],
                'parent_id' => ['required', Rule::exists('accounts', 'id')->where('is_group', true)],
            ];
        }
        $data = $request->validate($rules);

        if (! $locked) {
            $parent = Account::findOrFail($data['parent_id']);
            for ($up = $parent; $up; $up = $up->parent) {
                if ($account->exists && $up->is($account)) {
                    throw ValidationException::withMessages(['parent_id' => __('لا يكون الحساب تابعًا لنفسه أو لأحد فروعه.')]);
                }
            }
            $data['type'] = $parent->type;
            $data['is_group'] = $request->boolean('is_group');
            if ($account->exists && $account->children()->exists() && (! $data['is_group'] || $data['type'] !== $account->type)) {
                throw ValidationException::withMessages(['is_group' => __('تحت هذا الحساب حسابات فرعية. انقلها أولًا.')]);
            }
        }
        if (! $account->system_key && $account->parent_id !== null || ! $account->exists) {
            $data['is_active'] = $request->boolean('is_active');
        }
        $account->fill($data)->save();

        return redirect()->route('accounts.index')->with('ok', __('حُفظ حساب :v1.', ['v1' => $account->name]));
    }
}
