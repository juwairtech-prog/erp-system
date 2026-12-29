<?php

namespace App\Modules\Platform\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** حساب مزود النظام. منفصل عن مستخدمي الشركات. */
class PlatformAdmin extends Authenticatable
{
    protected $connection = 'platform';
    protected $fillable = ['name', 'username', 'password'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
