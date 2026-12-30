<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegistrationAccessToken extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['locked_until' => 'datetime', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
