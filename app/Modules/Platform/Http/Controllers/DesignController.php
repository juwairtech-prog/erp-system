<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Services\Companies;
use App\Modules\Platform\Support\Design;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** قوالب التصميم والخطوط، وتصميم كل شركة وحدها. */
class DesignController
{
    public function index()
    {
        $used = Company::whereNotNull('design')->get(['name', 'design'])->groupBy(fn ($c) => $c->design['font'] ?? '')->map(fn ($g) => $g->pluck('name')->join('، '));

        return view('platform.designs', ['templates' => Design::templates(), 'fonts' => DB::connection('platform')->table('platform_fonts')->orderBy('name')->selectRaw('id, name, bold_type, LENGTH(regular) + COALESCE(LENGTH(bold), 0) as size')->get(), 'used' => $used]);
    }

    public function edit(Company $company)
    {
        abort_unless($company->is_ready, 404);

        return view('platform.design', ['company' => $company, 'design' => Design::of($company), 'templates' => Design::templates()]);
    }

    public function update(Request $request, Companies $companies, Company $company)
    {
        $d = $request->validate(Design::rules() + ['save_as' => ['nullable', 'string', 'max:60', Rule::unique('platform.platform_designs', 'name')]]);
        $name = $d['save_as'] ?? null;
        unset($d['save_as']);
        $company->update(['design' => $d]);
        if ($company->wasChanged()) {
            $companies->log($company, $request->user('platform'), 'edited', ['note' => 'التصميم']);
        }
        filled($name) && DB::connection('platform')->table('platform_designs')->insert(['name' => $name, 'settings' => json_encode($d)]);

        return back()->with('ok', filled($name) ? __('حُفظ التصميم، وأُضيف إلى قوالبك باسم :v1.', ['v1' => $name]) : __('حُفظ التصميم. يظهر للشركة عند فتح أي صفحة.'));
    }

    public function destroy(int $design)
    {
        DB::connection('platform')->table('platform_designs')->where('id', $design)->delete();

        return back()->with('ok', __('حُذف القالب. الشركات التي استخدمته تبقى على تصميمها.'));
    }

    public function storeFont(Request $request)
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('platform.platform_fonts', 'name'), Rule::notIn(Design::FONTS)], 'regular' => ['required', 'file', 'max:3072'], 'bold' => ['nullable', 'file', 'max:3072'], 'allowed' => ['accepted']], ['allowed.accepted' => __('أكّد أن لديك حق استخدام الخط.')]);
        $row = ['name' => $d['name'], 'type' => $this->type($request->file('regular'), 'regular'), 'regular' => base64_encode($request->file('regular')->getContent())];
        if ($bold = $request->file('bold')) {
            $row += ['bold_type' => $this->type($bold, 'bold'), 'bold' => base64_encode($bold->getContent())];
        }
        DB::connection('platform')->table('platform_fonts')->insert($row);

        return back()->with('ok', __('أُضيف الخط :v1. اختره الآن من تصميم أي شركة.', ['v1' => $d['name']]));
    }

    public function destroyFont(int $font)
    {
        if (Company::whereNotNull('design')->get('design')->contains(fn ($c) => ($c->design['font'] ?? '') === "font-$font")) {
            throw ValidationException::withMessages(['font' => __('الخط مستخدم عند شركة. غيّر خطها أولًا.')]);
        }
        DB::connection('platform')->table('platform_fonts')->where('id', $font)->delete();

        return back()->with('ok', __('حُذف الخط.'));
    }

    /** ملف الخط لكل من يفتح النظام. رقم الخط لا يُعاد استخدامه، فيُحفظ في المتصفح طويلًا. */
    public function font(int $font, string $weight)
    {
        $row = DB::connection('platform')->table('platform_fonts')->where('id', $font)->first([$weight, $weight === 'bold' ? 'bold_type as type' : 'type']);
        abort_unless($row?->$weight, 404);

        return response(base64_decode($row->$weight), 200, ['Content-Type' => 'font/'.$row->type, 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** من محتوى الملف لا من اسمه. */
    private function type(UploadedFile $file, string $field): string
    {
        return match (substr($file->getContent(), 0, 4)) {
            'wOF2' => 'woff2', 'wOFF' => 'woff', "\0\1\0\0", 'true' => 'ttf', 'OTTO' => 'otf',
            default => throw ValidationException::withMessages([$field => __('هذا ليس ملف خط. المقبول: WOFF2 وWOFF وTTF وOTF.')]),
        };
    }
}
