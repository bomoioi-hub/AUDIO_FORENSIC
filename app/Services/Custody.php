<?php

namespace App\Services;

use App\Models\CustodyLog;
use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Models\InstitutionSetting;

class Custody
{
    public function record(ForensicCase $case, ?Evidence $evidence, string $activity, array $data = []): CustodyLog
    {
        $user = auth()->user();
        $hash = $evidence?->file?->sha256;

        return CustodyLog::append($data + [
            'case_id' => $case->id, 'evidence_id' => $evidence?->id, 'user_id' => $user?->id, 'activity' => $activity,
            'actor_name' => $user?->name ?? 'Sistem', 'actor_institution' => $user ? InstitutionSetting::current()->name : null,
            'hash_before' => $hash, 'hash_after' => $hash,
        ]);
    }
}
