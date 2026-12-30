<?php

namespace App\Policies;

use App\Models\ForensicCase;
use App\Models\User;

class CasePolicy
{
    /** Petugas melihat kasus bila berwenang atas semua kasus, ditugaskan, atau (pimpinan) laporannya sudah disetujui. */
    public function view(User $u, ForensicCase $c): bool
    {
        return $u->is_active && ($u->hasPermission('cases.view_all') || $c->isAssigned($u)
            || ($u->hasPermission('reports.view_approved') && $c->reports()->whereIn('status', ['disetujui', 'terbit'])->exists()));
    }

    public function update(User $u, ForensicCase $c): bool
    {
        return $u->hasPermission('cases.manage') && $c->status !== 'diarsipkan';
    }

    public function examine(User $u, ForensicCase $c): bool
    {
        return $u->is_active && ($u->hasRole('super_admin') || ($u->hasPermission('exam.perform') && ($c->isAssigned($u, 'utama') || $c->isAssigned($u, 'pendamping'))))
            && ! in_array($c->status, ['diarsipkan', 'ditolak'], true);
    }

    public function review(User $u, ForensicCase $c): bool
    {
        return $u->is_active && ($u->hasRole('super_admin') || ($u->hasPermission('reports.review') && $c->isAssigned($u, 'reviewer')));
    }
}
