<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TranscriptionWord extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['start_time' => 'float', 'end_time' => 'float', 'probability' => 'float'];
    }
}
