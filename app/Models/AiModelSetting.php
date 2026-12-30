<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiModelSetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'is_default' => 'boolean'];
    }
}
