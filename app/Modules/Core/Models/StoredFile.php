<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;

class StoredFile extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];
    protected $hidden = ['content'];

    public function isImage(): bool
    {
        return in_array($this->mime, ['image/png', 'image/jpeg'], true);
    }
}
