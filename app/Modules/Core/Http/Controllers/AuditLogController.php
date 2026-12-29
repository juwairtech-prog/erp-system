<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\User;
use Illuminate\Http\Request;

class AuditLogController
{
    public function __invoke(Request $request)
    {
        $data = $request->validate(['user_id' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $logs = AuditLog::with('user', 'branch')
            ->when($data['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($data['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->latest('id')->paginate(30)->withQueryString();

        return view('audit', ['logs' => $logs, 'users' => User::visibleTo($request->user())->orderBy('name')->get(['id', 'name'])]);
    }
}
