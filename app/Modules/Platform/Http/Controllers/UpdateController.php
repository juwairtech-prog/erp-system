<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Services\Updates;
use App\Modules\Platform\Support\Changelog;
use Illuminate\Http\Request;

class UpdateController
{
    public function __construct(private Updates $updates) {}

    /** تسأل عنه خوادم الشركات المستقلة لتعرف آخر إصدار. */
    public function version()
    {
        [$date, $notes] = Changelog::RELEASES[Changelog::current()];

        return response()->json(['version' => Changelog::current(), 'date' => $date, 'notes' => $notes], 200, ['Cache-Control' => 'public, max-age=300'], JSON_UNESCAPED_UNICODE);
    }

    public function show(Request $request)
    {
        $admin = $this->updates->selfHosted() && $request->user()->role->is_system;

        return view('updates', ['releases' => Changelog::RELEASES, 'admin' => $admin, 'status' => $admin ? $this->updates->status() : [], 'busy' => $admin && $this->updates->busy(), 'latest' => $request->session()->get('latest')]);
    }

    public function check(Request $request)
    {
        $this->allowed($request);

        return back()->with('latest', $this->updates->latest());
    }

    public function start(Request $request)
    {
        $this->allowed($request);
        $request->validate(['current_password' => ['required', 'current_password']]);
        $version = $this->updates->request($request->user()->name);

        return back()->with('ok', __('طُلب التحديث إلى :v1. تُؤخذ نسخة احتياطية أولًا، وقد يتوقف النظام دقائق.', ['v1' => $version]));
    }

    private function allowed(Request $request): void
    {
        abort_unless($this->updates->selfHosted() && $request->user()->role->is_system, 403);
    }
}
