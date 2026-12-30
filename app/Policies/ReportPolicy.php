<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;
use App\Services\ApplicantAccess;

class ReportPolicy
{
    public function __construct(private CasePolicy $cases, private ApplicantAccess $access) {}

    public function view(User $u, Report $r): bool
    {
        return $this->cases->view($u, $r->case) || ($u->hasPermission('reports.view_approved') && in_array($r->status, ['disetujui', 'terbit', 'dicabut'], true));
    }

    /** PDF final: petugas yang berwenang, atau pemohon pemilik setelah hasil dirilis. */
    public function download(?User $u, Report $r): bool
    {
        return ($u && $u->isStaff() && $this->view($u, $r)) || ($r->status === 'terbit' && $r->case->results_released_at && $this->access->owns($u, $r->case));
    }

    public function edit(User $u, Report $r): bool
    {
        return $r->isEditable() && $u->hasPermission('reports.create') && $this->cases->examine($u, $r->case);
    }

    public function review(User $u, Report $r): bool
    {
        return $r->status === 'menunggu_review' && $this->cases->review($u, $r->case);
    }

    public function approve(User $u, Report $r): bool
    {
        return $r->status === 'disetujui' && $u->hasPermission('reports.approve');
    }

    public function revoke(User $u, Report $r): bool
    {
        return $r->status === 'terbit' && $u->hasPermission('reports.manage');
    }
}
