<?php

namespace App\Modules\Core\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LocaleController
{
    public function __invoke(Request $request)
    {
        $locale = $request->validate(['locale' => ['required', Rule::in(['ar', 'en'])]])['locale'];
        $request->session()->put('locale', $locale);
        if ($request->user()) {
            DB::table('users')->where('id', $request->user()->id)->update(['locale' => $locale]);
        }

        return back();
    }
}
