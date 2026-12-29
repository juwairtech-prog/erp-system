<?php

namespace App\Modules\Platform\Models;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** حساب مزود النظام. منفصل عن مستخدمي الشركات. */
class PlatformAdmin extends Authenticatable
{
    protected $connection = 'platform';
    protected $fillable = ['name', 'username', 'password'];
    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'two_factor_confirmed_at' => 'datetime', 'two_factor_recovery' => 'array', 'two_factor_last' => 'integer'];
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    public function twoFactorSecret(): ?string
    {
        // إن تغير مفتاح الخادم لا يُفتح الحساب، بل يُستعاد بمفتاح الإعداد
        return $this->two_factor_secret ? rescue(fn () => Crypt::decryptString($this->two_factor_secret)) : null;
    }

    public function clearTwoFactor(): void
    {
        $this->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery' => null, 'two_factor_last' => 0])->save();
    }
}
