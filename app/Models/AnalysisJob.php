<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnalysisJob extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stages' => 'array', 'options' => 'array', 'progress' => 'float', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AudioProcessingLog::class);
    }

    public function parameters(): HasMany
    {
        return $this->hasMany(AnalysisParameter::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }

    public function setStage(string $key, string $status, ?float $progress = null): void
    {
        $stages = $this->stages;
        foreach ($stages as &$s) {
            if ($s['key'] === $key) {
                $s['status'] = $status;
                $s['progress'] = $progress;
                if ($status === 'running' && empty($s['started_at'])) {
                    $s['started_at'] = now()->toIso8601String();
                }
                if (in_array($status, ['completed', 'failed', 'skipped'], true)) {
                    $s['finished_at'] = now()->toIso8601String();
                }
            }
        }
        unset($s);
        $this->stages = $stages;
    }
}
