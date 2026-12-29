<?php

namespace App\Modules\Office\Support;

use App\Modules\Core\Models\User;
use Illuminate\Support\Str;

/** شرح كل شاشة حسب صلاحية من يفتحها. النصوص في resources/assistant/screens.php. */
class ScreenHelp
{
    /** @return array{title: string, about: string, can: list<string>, cannot: list<string>}|null */
    public static function for(?string $route, User $user): ?array
    {
        $i = app()->getLocale() === 'en' ? 1 : 0;
        foreach ($route ? require resource_path('assistant/screens.php') : [] as $patterns => [$title, $about, $lines]) {
            if (! Str::is(explode(' ', $patterns), $route)) {
                continue;
            }
            $can = $cannot = [];
            foreach ($lines as [$permission, $text]) {
                if ($permission === null || $user->can($permission)) {
                    $can[] = $text[$i];
                } else {
                    $cannot[$permission] = __(array_merge(...array_values(config('erp.permissions')))[$permission] ?? $permission);
                }
            }

            return ['title' => $title[$i], 'about' => $about[$i], 'can' => $can, 'cannot' => array_values($cannot)];
        }

        return null;
    }
}
