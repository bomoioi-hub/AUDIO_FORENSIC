<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpeakerSegment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['start_time' => 'float', 'end_time' => 'float', 'is_overlap' => 'boolean'];
    }
}
