<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AudioMetadata extends Model
{
    protected $table = 'audio_metadata';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['device' => 'array', 'application' => 'array', 'tags' => 'array', 'raw' => 'array', 'duration' => 'float'];
    }
}
