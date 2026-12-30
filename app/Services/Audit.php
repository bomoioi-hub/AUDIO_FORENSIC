<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    /** Kunci yang tidak boleh pernah masuk ke catatan, apa pun sumbernya. */
    private const SECRET = '/password|token|secret|code|kode_akses|remember|hash_kode/i';

    public function __construct(private Settings $settings) {}

    public function log(string $action, ?Model $subject = null, array $before = [], array $after = [], string $status = 'berhasil', ?string $actor = null): void
    {
        $user = auth()->user();
        AuditLog::record([
            'user_id' => $user?->id,
            'actor' => $actor ?? $user?->name ?? (app()->runningInConsole() && ! app()->runningUnitTests() ? 'Sistem' : 'Pengunjung'),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject ? (string) ($subject->uuid ?? $subject->getKey()) : null,
            'before' => $this->clean($before) ?: null,
            'after' => $this->clean($after) ?: null,
            'ip_address' => $this->settings->bool('log_ip') && ! app()->runningInConsole() || app()->runningUnitTests() ? request()->ip() : null,
            'status' => $status,
        ]);
    }

    private function clean(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match(self::SECRET, $k)) {
                $out[$k] = '[disembunyikan]';
            } elseif (is_array($v)) {
                $out[$k] = $this->clean($v);
            } else {
                $out[$k] = is_string($v) ? mb_strimwidth($v, 0, 500, '…') : (is_scalar($v) || $v === null ? $v : (string) $v);
            }
        }

        return $out;
    }
}
