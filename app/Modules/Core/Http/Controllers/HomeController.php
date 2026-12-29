<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrentBranch;
use Illuminate\Http\Request;

class HomeController
{
    public function __invoke(Request $request, CurrentBranch $current)
    {
        $user = $request->user();

        return view('home', [
            'branches' => $current->available()->load('country', 'currency'),
            'usersCount' => $user->can('users.view') ? User::visibleTo($user)->where('is_active', true)->count() : null,
            'logs' => $user->can('audit.view') ? AuditLog::with('user', 'branch')->latest('id')->limit(6)->get() : null,
        ]);
    }
}
