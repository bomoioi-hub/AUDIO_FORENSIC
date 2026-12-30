<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TranscriptionSegment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['start_time' => 'float', 'end_time' => 'float', 'is_edited' => 'boolean'];
    }

    public function transcription(): BelongsTo
    {
        return $this->belongsTo(Transcription::class);
    }

    public function speaker(): BelongsTo
    {
        return $this->belongsTo(Speaker::class);
    }

    public function words(): HasMany
    {
        return $this->hasMany(TranscriptionWord::class, 'segment_id')->orderBy('start_time');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(TranscriptionRevision::class, 'segment_id');
    }
}
