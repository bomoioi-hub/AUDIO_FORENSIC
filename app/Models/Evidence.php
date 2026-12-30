<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Evidence extends Model
{
    use HasFactory, HasPublicId;

    protected $table = 'evidences';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_verified_at' => 'datetime', 'purged_at' => 'datetime', 'retention_until' => 'date', 'legal_hold' => 'boolean'];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ForensicCase::class, 'case_id');
    }

    public function file(): HasOne
    {
        return $this->hasOne(EvidenceFile::class);
    }

    public function metadata(): HasOne
    {
        return $this->hasOne(AudioMetadata::class);
    }

    public function derivatives(): HasMany
    {
        return $this->hasMany(EvidenceDerivative::class);
    }

    public function hashes(): HasMany
    {
        return $this->hasMany(EvidenceHash::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(AnalysisJob::class);
    }

    public function annotations(): HasMany
    {
        return $this->hasMany(AudioAnnotation::class)->whereNull('withdrawn_at')->orderBy('start_time');
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(AudioBookmark::class)->orderBy('time');
    }

    public function custodyLogs(): HasMany
    {
        return $this->hasMany(CustodyLog::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(ManipulationFinding::class)->where('is_current', true);
    }

    public function speakers(): HasMany
    {
        return $this->hasMany(Speaker::class)->where('is_current', true)->whereNull('merged_into_id')->orderBy('number');
    }

    public function transcription(): HasOne
    {
        return $this->hasOne(Transcription::class)->where('is_current', true)->latestOfMany();
    }

    public function pipeline(): HasOne
    {
        return $this->hasOne(AnalysisJob::class)->where('type', 'pipeline')->latestOfMany();
    }

    /** Data hasil terkini sebuah modul, atau null bila modul itu belum pernah dijalankan. */
    public function result(string $module): ?AnalysisResult
    {
        return AnalysisResult::where(['evidence_id' => $this->id, 'module' => $module, 'is_current' => true])->latest('id')->first();
    }
}
