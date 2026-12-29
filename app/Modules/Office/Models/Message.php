<?php

namespace App\Modules\Office\Models;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Message extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'message_recipients')->withPivot('read_at');
    }

    public function files(): BelongsToMany
    {
        return $this->belongsToMany(StoredFile::class, 'message_files')->select('stored_files.id', 'name', 'size', 'mime');
    }

    /** المرسل والمستلمون وحدهم. لا يقرأ مدير النظام رسائل غيره. */
    public function scopeFor(Builder $q, User $user): void
    {
        $q->where(fn ($w) => $w->where('sender_id', $user->id)->orWhereHas('recipients', fn ($r) => $r->where('users.id', $user->id)));
    }
}
