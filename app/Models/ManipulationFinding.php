<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManipulationFinding extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['parameters' => 'array', 'evidence' => 'array', 'reviewed_at' => 'datetime', 'is_current' => 'boolean', 'start_time' => 'float', 'end_time' => 'float'];
    }

    public function evidenceItem(): BelongsTo
    {
        return $this->belongsTo(Evidence::class, 'evidence_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
