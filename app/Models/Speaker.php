<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Speaker extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_current' => 'boolean'];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function segments(): HasMany
    {
        return $this->hasMany(SpeakerSegment::class)->orderBy('start_time');
    }
}
