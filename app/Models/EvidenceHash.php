<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvidenceHash extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['matched' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'computed_by');
    }
}
