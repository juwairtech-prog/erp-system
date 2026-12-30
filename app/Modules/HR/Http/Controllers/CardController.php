<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Storage;
use App\Modules\HR\Models\Employee;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Services\Tenancy;
use App\Modules\Platform\Support\Design;
use Com\Tecnick\Barcode\Barcode;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** بطاقة الموظف. رمزها يفتح صفحة تحقق عامة، ويتوقف بانتهاء خدمة الموظف أو بإصدار بطاقة بديلة. */
class CardController
{
    public function __construct(private Tenancy $tenancy) {}

    /** يجهز البطاقات المطلوبة ثم يفتح صفحة الطباعة. من له بطاقة تبقى كما هي، إلا إن طُلبت بديلة. */
    public function store(Request $request)
    {
        $d = $request->validate(['ids' => ['required', 'array', 'max:60'], 'ids.*' => ['integer'], 'replace' => ['nullable', 'boolean']], ['ids.required' => __('اختر موظفًا واحدًا على الأقل.')]);
        $employees = Employee::working()->whereKey($d['ids'])->get();
        abort_if($employees->isEmpty(), 404);
        foreach ($employees as $e) {
            if ($e->card_token === null || ($d['replace'] ?? false)) {
                $e->update(['card_token' => Str::random(20), 'card_issued_on' => now()->format('Y-m-d')]);
                AuditLogger::log('card_issued', $e, [], $e->branch_id);
            }
        }

        return redirect()->route('employees.cards', ['ids' => $employees->modelKeys()]);
    }

    public function index(Request $request)
    {
        $d = $request->validate(['ids' => ['required', 'array', 'max:60'], 'ids.*' => ['integer'], 'paper' => ['nullable', Rule::in(['a4', 'card'])]]);
        $employees = Employee::with('branch')->working()->whereKey($d['ids'])->whereNotNull('card_token')->orderBy('number')->get();
        abort_if($employees->isEmpty(), 404);

        return $this->page($employees, $d['paper'] ?? 'a4', route('employees.index'));
    }

    public function mine(Request $request)
    {
        $paper = $request->validate(['paper' => ['nullable', Rule::in(['a4', 'card'])]])['paper'] ?? 'a4';
        $e = $request->user()->employee;
        abort_unless($e?->card_token && $e->isWorking(), 404);

        return $this->page(collect([$e->load('branch')]), $paper, route('me'));
    }

    public function verify(Request $request, string $code, string $token)
    {
        return $this->visit($code, function () use ($token, $code) {
            $e = $this->valid($token);

            return response()->view('hr.card-verify', ['e' => $e?->load('branch'), 'code' => $code, 'token' => $token], $e ? 200 : 404)->header('X-Robots-Tag', 'noindex')->header('Referrer-Policy', 'no-referrer');
        });
    }

    public function photo(Storage $storage, string $code, string $token)
    {
        return $this->visit($code, fn () => $storage->response(StoredFile::findOrFail((int) $this->valid($token)?->photo_id), true)->header('Cache-Control', 'private, no-store'));
    }

    private function valid(string $token): ?Employee
    {
        return Employee::working()->where('hired_on', '<=', now()->format('Y-m-d'))->where('card_token', $token)->first();
    }

    private function visit(string $code, callable $work)
    {
        return $this->tenancy->run(Company::where('code', mb_strtolower($code))->where('is_ready', true)->firstOrFail(), $work);
    }

    private function page($employees, string $paper, string $back)
    {
        $brand = Setting::whereIn('key', ['company_name', 'company_name_en', 'company_phone', 'company_address', 'company_website', 'brand_color', 'logo_file'])->pluck('value', 'key')->all();
        $color = preg_match('/^#[0-9a-f]{6}$/i', $brand['brand_color'] ?? '') ? $brand['brand_color'] : '#16324f';
        [$r, $g, $b] = sscanf($color, '#%02x%02x%02x');
        $code = $this->tenancy->company()->code;
        $style = Design::of($this->tenancy->company())['card'];

        return view('hr.cards', ['employees' => $employees, 'paper' => $paper, 'style' => $style, 'back' => $back, 'brand' => $brand, 'color' => $color,
            // لون الشركة قد يكون فاتحًا، فيُكتب عليه بالداكن
            'on' => (0.299 * $r + 0.587 * $g + 0.114 * $b) > 165 ? '#111827' : '#ffffff',
            'qr' => $employees->mapWithKeys(fn ($e) => [$e->id => 'data:image/svg+xml;base64,'.base64_encode((new Barcode)->getBarcodeObj('QRCODE,M', route('card.verify', [$code, $e->card_token]), -4, -4, 'black', [-4, -4, -4, -4])->setBackgroundColor('white')->getSvgCode())]),
        ]);
    }
}
