<?php

namespace App\Modules\Office\Models;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

/** لا تُسجل في سجل العمليات، ومحتواها مشفر في القاعدة وفي النسخ الاحتياطية. */
class ChatMessage extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class);
    }

    /** @return array{text: string, file?: array{name: string, mime: string, size: int}}|null null إن حُذفت أو تغير مفتاح الخادم */
    public function open(): ?array
    {
        try {
            return $this->content === null ? null : json_decode(Crypt::decryptString($this->content), true);
        } catch (DecryptException) {
            return null;
        }
    }
}
