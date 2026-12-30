<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForensicCase extends Model
{
    use HasPublicId;

    protected $table = 'cases';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'examined_at' => 'datetime', 'results_released_at' => 'datetime', 'completed_at' => 'datetime', 'archived_at' => 'datetime'];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(Evidence::class, 'case_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CaseAssignment::class, 'case_id')->whereNull('ended_at');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(CaseStatusHistory::class, 'case_id');
    }

    public function custodyLogs(): HasMany
    {
        return $this->hasMany(CustodyLog::class, 'case_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'case_id');
    }

    public function reviewNotes(): HasMany
    {
        return $this->hasMany(ReviewNote::class, 'case_id');
    }

    public function isAssigned(User $user, ?string $role = null): bool
    {
        return $this->assignments->contains(fn ($a) => $a->user_id === $user->id && ($role === null || $a->role === $role));
    }

    /** Satu-satunya jalan mengubah status, sehingga timeline selalu lengkap. */
    public function moveTo(string $status, ?string $note = null, ?int $userId = null): void
    {
        if ($this->status === $status) {
            return;
        }
        $from = $this->status;
        // Tanggal mulai diisi saat kasus pertama kali masuk pemeriksaan atau langsung diajukan ke reviewer.
        $this->update(['status' => $status] + (in_array($status, ['pemeriksaan', 'menunggu_review'], true) && ! $this->examined_at ? ['examined_at' => now()] : []));
        $this->histories()->create(['from_status' => $from, 'to_status' => $status, 'note' => $note, 'user_id' => $userId ?? auth()->id()]);
    }
}
