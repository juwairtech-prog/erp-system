<?php

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** تصميم كل شركة: يبدأ من قالب ثم يُعدّل. يتحول إلى متغيرات CSS، وتُضبط الألوان لتبقى النصوص مقروءة. */
class Design
{
    public const DEFAULT = ['brand' => '#1d379f', 'side' => '#0a1152', 'corners' => 'normal', 'density' => 'normal', 'font' => 'plex', 'theme' => 'light', 'login' => 'split', 'card' => 'classic', 'document' => 'lines'];

    /** @var array<string, array{string, array<string, string>}> */
    public const TEMPLATES = [
        'jwertech' => ['جويرتك', []],
        'emerald' => ['زمردي', ['brand' => '#0f766e', 'side' => '#0b3b38', 'font' => 'tajawal', 'corners' => 'round', 'card' => 'cover']],
        'maroon' => ['عنابي', ['brand' => '#9b1c31', 'side' => '#3f0d18', 'font' => 'cairo', 'document' => 'color']],
        'graphite' => ['رسمي رمادي', ['brand' => '#334155', 'side' => '#1e293b', 'font' => 'almarai', 'corners' => 'sharp', 'density' => 'compact', 'document' => 'boxed', 'card' => 'wide']],
        'light' => ['أبيض بسيط', ['brand' => '#2563eb', 'side' => '#ffffff', 'font' => 'plex', 'corners' => 'round', 'login' => 'center']],
        'orange' => ['برتقالي', ['brand' => '#c2410c', 'side' => '#431407', 'font' => 'kufi', 'card' => 'cover', 'document' => 'color']],
    ];

    public const FONTS = ['plex' => 'IBM Plex Sans Arabic', 'cairo' => 'Cairo', 'tajawal' => 'Tajawal', 'almarai' => 'Almarai', 'kufi' => 'Noto Kufi Arabic'];

    public const OPTIONS = [
        'corners' => ['sharp' => 'حادة', 'normal' => 'عادية', 'round' => 'دائرية'],
        'density' => ['normal' => 'مريحة', 'compact' => 'متقاربة، لعرض صفوف أكثر'],
        'theme' => ['light' => 'فاتح', 'dark' => 'داكن', 'auto' => 'حسب جهاز المستخدم'],
        'login' => ['split' => 'لوحة جانبية', 'center' => 'في الوسط'],
        'card' => ['classic' => 'طولية هادئة', 'cover' => 'طولية بغلاف وصورة دائرية', 'wide' => 'عرضية'],
        'document' => ['lines' => 'خطوط خفيفة', 'color' => 'عناوين ملونة', 'boxed' => 'جدول بإطار كامل'],
    ];

    private const INK = '#111827';

    /** @return array<string, string> */
    public static function of(?Company $company): array
    {
        return array_intersect_key(array_filter((array) $company?->design), self::DEFAULT) + self::DEFAULT;
    }

    public static function rules(): array
    {
        $rules = ['brand' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'side' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'font' => ['required', Rule::in(array_keys(self::fonts()))]];
        foreach (self::OPTIONS as $key => $options) {
            $rules[$key] = ['required', Rule::in(array_keys($options))];
        }

        return $rules;
    }

    /** القوالب الجاهزة، ثم ما حفظه المزود. @return array<string, array{string, array<string, string>}> */
    public static function templates(): array
    {
        $own = DB::connection('platform')->table('platform_designs')->orderBy('name')->get()->mapWithKeys(fn ($d) => ["own-$d->id" => [$d->name, (array) json_decode($d->settings, true)]])->all();

        return array_map(fn ($t) => [$t[0], array_intersect_key($t[1], self::DEFAULT) + self::DEFAULT], self::TEMPLATES + $own);
    }

    /** @return array<string, string> */
    public static function fonts(): array
    {
        return self::FONTS + DB::connection('platform')->table('platform_fonts')->orderBy('name')->get(['id', 'name'])->mapWithKeys(fn ($f) => ["font-$f->id" => $f->name])->all();
    }

    public static function family(string $font): string
    {
        return preg_replace('/[^a-z0-9-]/', '', $font);
    }

    /** تعريف الخط للمتصفح. الخطوط الجاهزة معرّفة في ملف الشكل، والمرفوع يُعرّف هنا. */
    public static function face(string $font): string
    {
        if (! preg_match('/^font-(\d+)$/', $font, $m)) {
            return '';
        }
        $row = DB::connection('platform')->table('platform_fonts')->where('id', $m[1])->first(['id', 'bold_type']);
        if (! $row) {
            return '';
        }
        $face = fn (string $weight, string $file) => "@font-face{font-family:font-$row->id;font-weight:$weight;font-display:swap;src:url(/fonts/own/$row->id-$file)}";

        // خط بوزن واحد: يُترك للمتصفح أن يسمّكه في العناوين
        return $row->bold_type ? $face('100 500', 'regular').$face('600 900', 'bold') : $face('400', 'regular');
    }

    public static function css(array $d): string
    {
        [$brand, $side] = [strtolower($d['brand']), strtolower($d['side'])];
        $light = self::luminance($side) > 0.4;
        $head = $light ? self::readable($brand, '#f3f5f8', 9) : self::readable($side, '#f3f5f8', 9);
        $deep = self::mix($brand, '#ffffff', 0.14);
        $vars = [
            'color-brand' => $brand, 'color-on-brand' => self::on($brand), 'color-brand-dark' => self::mix($brand, self::on($brand) === '#ffffff' ? '#000000' : '#ffffff', 0.22), 'color-accent' => self::readable($brand, '#f3f5f8', 4.6),
            'color-heading' => $head, 'color-side' => $side, 'color-side-text' => $light ? '#1f2937' : self::readable('#eef1f8', $side, 7), 'color-side-soft' => $light ? self::mix($side, $brand, 0.12) : self::mix($side, '#ffffff', 0.16),
            'font-sans' => self::family($d['font']).', Plex, "Segoe UI", Tahoma, sans-serif',
        ] + match ($d['corners']) {
            'sharp' => ['radius-md' => '0.125rem', 'radius-lg' => '0.125rem'], 'round' => ['radius-md' => '0.75rem', 'radius-lg' => '1rem'], default => [],
        };
        $dark = ['color-brand' => $deep, 'color-on-brand' => self::on($deep), 'color-brand-dark' => self::mix($deep, '#ffffff', 0.14), 'color-accent' => self::readable($brand, '#172033', 6), 'color-side' => $light ? '#111a2c' : self::mix($side, '#000000', 0.45), 'color-side-text' => '#e2e8f5', 'color-side-soft' => $light ? self::mix('#111a2c', $deep, 0.25) : self::mix($side, '#ffffff', 0.1), 'color-heading' => '#eaf0fb'];
        $write = fn (array $v) => implode('', array_map(fn ($k, $x) => "--$k:$x;", array_keys($v), $v));

        return self::face($d['font']).':root{'.$write($vars).'}@media screen{[data-theme="dark"]{'.$write($dark).'}}'.($d['density'] === 'compact' ? '.table td,.table th{padding-block:.45rem}.card{--spacing:.22rem}' : '');
    }

    /** الأبيض أو الداكن، أيهما أوضح فوق اللون. */
    public static function on(string $color): string
    {
        return self::contrast('#ffffff', $color) >= min(4.5, self::contrast(self::INK, $color)) ? '#ffffff' : self::INK;
    }

    /** يقرّب اللون من الأسود أو الأبيض حتى يُقرأ على خلفيته. */
    public static function readable(string $color, string $on, float $ratio): string
    {
        $to = self::contrast('#000000', $on) > self::contrast('#ffffff', $on) ? '#000000' : '#ffffff';
        for ($i = 0; $i <= 20 && self::contrast($c = self::mix($color, $to, $i / 20), $on) < $ratio; $i++);

        return $c;
    }

    public static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(fn ($v) => ($v /= 255) <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, sscanf($hex, '#%02x%02x%02x'));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private static function mix(string $a, string $b, float $part): string
    {
        [$x, $y] = [sscanf($a, '#%02x%02x%02x'), sscanf($b, '#%02x%02x%02x')];

        return vsprintf('#%02x%02x%02x', array_map(fn ($i) => (int) round($x[$i] + ($y[$i] - $x[$i]) * $part), [0, 1, 2]));
    }
}
