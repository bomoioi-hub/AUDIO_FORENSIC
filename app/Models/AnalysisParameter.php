<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalysisParameter extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['parameters' => 'array', 'versions' => 'array'];
    }
}
