<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustodyLog extends Model
{
    use AppendOnly, HasPublicId;

    protected $table = 'evidence_custody_logs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ForensicCase::class, 'case_id');
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function corrects(): BelongsTo
    {
        return $this->belongsTo(CustodyLog::class, 'corrects_id');
    }
}
