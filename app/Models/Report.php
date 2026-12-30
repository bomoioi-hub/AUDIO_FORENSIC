<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Report extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['content' => 'array', 'conclusion_confirmed_at' => 'datetime', 'submitted_at' => 'datetime', 'published_at' => 'datetime', 'revoked_at' => 'datetime', 'issue_date' => 'date'];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ForensicCase::class, 'case_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ReportVersion::class)->orderByDesc('version');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ReportApproval::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(ReportSignature::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ReviewNote::class);
    }

    public function verification(): HasOne
    {
        return $this->hasOne(ReportVerification::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draf', 'revisi'], true);
    }

    public function finalVersion(): ?ReportVersion
    {
        return in_array($this->status, ['terbit', 'dicabut'], true) ? $this->versions()->first() : null;
    }
}
