<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transcription extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['parameters' => 'array', 'raw_result' => 'array', 'validated_at' => 'datetime', 'is_current' => 'boolean'];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function segments(): HasMany
    {
        return $this->hasMany(TranscriptionSegment::class)->orderBy('start_time')->orderBy('id');
    }
}
