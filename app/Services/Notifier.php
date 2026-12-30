<?php

namespace App\Services;

use App\Models\ForensicCase;
use App\Models\User;
use App\Notifications\SystemNotice;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Kegagalan mengirim notifikasi tidak pernah membatalkan pekerjaan utama. */
class Notifier
{
    public function permission(string $permission, string $title, string $body, ?string $url = null): void
    {
        $this->send(User::withPermission($permission)->get(), $title, $body, $url);
    }

    public function team(ForensicCase $case, string $title, string $body, ?string $url = null, ?string $role = null): void
    {
        $users = $case->assignments()->when($role, fn ($q) => $q->where('role', $role))->with('user')->get()->pluck('user')->unique('id');
        $this->send($users, $title, $body, $url ?? route('cases.show', $case, false));
    }

    /** Pemohon tanpa akun melihat perkembangan yang sama di halaman status. */
    public function applicant(ForensicCase $case, string $title, string $body): void
    {
        if ($user = $case->applicant->user) {
            $this->send([$user], $title, $body, route('status.show', $case->registration, false));
        }
    }

    public function send(iterable $users, string $title, string $body, ?string $url = null): void
    {
        foreach ($users as $u) {
            try {
                $u->notify(new SystemNotice($title, $body, $url));
            } catch (Throwable $e) {
                Log::warning('Notifikasi gagal dikirim: '.$e->getMessage());
            }
        }
    }
}
