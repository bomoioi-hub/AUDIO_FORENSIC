<?php

namespace App\Policies;

use App\Models\Evidence;
use App\Models\User;
use App\Services\ApplicantAccess;

class EvidencePolicy
{
    public function __construct(private CasePolicy $cases, private ApplicantAccess $access) {}

    /** Pengguna boleh null: pemohon tanpa akun memakai kode akses. Hasil baru terlihat setelah diizinkan. */
    public function view(?User $u, Evidence $e): bool
    {
        return ($u && $this->cases->view($u, $e->case)) || ($e->case->results_released_at && $this->access->owns($u, $e->case));
    }

    public function staffView(User $u, Evidence $e): bool
    {
        return $this->cases->view($u, $e->case);
    }

    public function examine(User $u, Evidence $e): bool
    {
        return ! $e->purged_at && $this->cases->examine($u, $e->case);
    }

    /** Validasi transkripsi terbuka bagi pemeriksa dan reviewer kasus ini. */
    public function validateTranscript(User $u, Evidence $e): bool
    {
        return $this->cases->examine($u, $e->case) || $this->cases->review($u, $e->case);
    }

    public function downloadOriginal(User $u, Evidence $e): bool
    {
        return ! $e->purged_at && $u->hasPermission('evidence.download') && $this->cases->view($u, $e->case);
    }

    public function verify(User $u, Evidence $e): bool
    {
        return ! $e->purged_at && $this->cases->view($u, $e->case);
    }
}
