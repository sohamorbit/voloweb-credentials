<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Credential extends Model
{
    protected $guarded = ['id', 'number', 'version', 'created_by'];

    // Some PDO drivers return numeric columns as strings. Compare the actual revision number.
    protected $casts = [
        'draft' => 'array',
        'pending' => 'boolean',
        'revision' => 'integer',
        'version' => 'integer',
    ];

    public function versions()
    {
        return $this->hasMany(CredentialVersion::class);
    }

    public function current()
    {
        return $this->hasOne(CredentialVersion::class)->latestOfMany();
    }

    public function recipient()
    {
        return $this->belongsTo(Recipient::class);
    }

    public function projects()
    {
        return $this->belongsToMany(Project::class, 'credential_projects')->withPivot('details', 'visible');
    }

    public function skills()
    {
        return $this->belongsToMany(Skill::class, 'credential_skills');
    }
}
