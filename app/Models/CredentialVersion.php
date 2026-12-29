<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CredentialVersion extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['snapshot' => 'array', 'expires' => 'date', 'issue_date' => 'date'];

    public function credential()
    {
        return $this->belongsTo(Credential::class);
    }

    public function validity(): string
    {
        return $this->state === 'valid' && $this->expires?->lt(today()) ? 'expired' : $this->state;
    }

    public function link(): string
    {
        return rtrim(config('app.url'), '/').'/c/'.$this->token;
    }

    protected static function booted()
    {
        static::updating(function ($item) {
            if (array_diff(array_keys($item->getDirty()), ['state'])) {
                throw new \LogicException('Issued content is immutable.');
            }
        });
        static::deleting(fn () => throw new \LogicException('Keep issuance history.'));
    }
}
