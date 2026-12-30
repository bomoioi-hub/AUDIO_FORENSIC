<?php

namespace App\Services;

use App\Models\Applicant;
use App\Models\ForensicCase;
use App\Models\Institution;
use App\Models\Registration;
use App\Models\UploadSession;
use App\Models\User;
use App\Support\Labels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Throwable;

class RegistrationService
{
    public const CONSENTS = [
        'hak_rekaman' => 'Saya menyatakan memiliki hak atau kewenangan yang sah untuk mengunggah dan memproses rekaman audio ini.',
        'batasan_ai' => 'Saya memahami bahwa hasil analisis AI merupakan alat bantu pemeriksaan dan memerlukan validasi pemeriksa.',
        'privasi' => 'Saya menyetujui pemrosesan audio ini dan kebijakan privasi yang berlaku.',
    ];

    public function __construct(private Numbering $numbers, private EvidenceVault $vault, private Custody $custody, private Settings $settings, private Audit $audit, private Notifier $notify, private AnalysisPipeline $pipeline) {}

    /**
     * Langkah 6 sampai 12: seluruhnya berhasil atau seluruhnya dibatalkan.
     *
     * @param  Collection<int, UploadSession>  $uploads
     * @return array{Registration, string} registrasi dan kode akses (hanya tersedia sekali di sini)
     */
    public function register(array $data, Collection $uploads, ?User $account = null): array
    {
        if ($uploads->isEmpty()) {
            throw new LogicException('Registrasi memerlukan minimal satu audio yang lolos validasi.');
        }
        $code = self::newCode();
        $stored = [];
        try {
            $reg = DB::transaction(function () use ($data, $uploads, $account, $code, &$stored) {
                $inst = Institution::firstOrCreate(['name' => $data['institution']], ['type' => $data['institution_type'] ?? 'lainnya']);
                $applicant = Applicant::create(['user_id' => $account?->id, 'institution_id' => $inst->id, 'full_name' => $data['full_name'], 'institution_name' => $data['institution']]);
                $reg = Registration::create(['registration_number' => $this->numbers->next('AF'), 'applicant_id' => $applicant->id, 'examination_type' => $data['examination_type'],
                    'ip_address' => $this->settings->bool('log_ip') ? request()->ip() : null, 'submitted_at' => now(), 'is_demo' => $data['is_demo'] ?? false]);
                foreach (self::CONSENTS as $type => $text) {
                    $reg->consents()->create(['type' => $type, 'statement' => $text, 'policy_version' => config('afai.policy_version'), 'ip_address' => $reg->ip_address, 'accepted_at' => now()]);
                }
                $reg->accessToken()->create(['code_hash' => Hash::make(self::normalize($code))]);
                $case = ForensicCase::create(['case_number' => $this->numbers->next('CASE'), 'registration_id' => $reg->id, 'applicant_id' => $applicant->id,
                    'title' => ($data['title'] ?? null) ?: Labels::EXAM_TYPE[$data['examination_type']].' '.$uploads->first()->original_name,
                    'description' => $data['description'] ?? null, 'purpose' => $data['purpose'] ?? null, 'status' => 'terdaftar', 'received_at' => now()]);
                $case->histories()->create(['to_status' => 'terdaftar', 'note' => 'Registrasi diterima']);
                $this->custody->record($case, null, 'registrasi', ['actor_name' => $applicant->full_name, 'actor_institution' => $applicant->institution_name, 'purpose' => 'Permohonan pemeriksaan '.$reg->registration_number]);
                foreach ($uploads as $u) {
                    $stored[] = $this->vault->store($case, $u, $applicant->full_name, $applicant->institution_name, ['source' => $data['source'] ?? null])->file->stored_path;
                }
                foreach (['registrasi_pengguna', 'persetujuan_pemrosesan', 'upload_audio', 'pembuatan_kasus'] as $a) {
                    $this->audit->log($a, $a === 'pembuatan_kasus' ? $case : $reg, after: ['nomor' => $reg->registration_number], actor: 'Pemohon '.$reg->registration_number);
                }

                return $reg;
            }, 3);
        } catch (Throwable $e) {
            foreach ($stored as $p) { // baris database dibatalkan, jadi berkasnya juga
                @chmod(Storage::path($p), 0640);
                Storage::delete($p);
            }
            throw $e;
        }
        $case = $reg->case;
        $this->notify->permission('cases.manage', 'Kasus baru', "{$case->case_number} dari registrasi {$reg->registration_number} menunggu penugasan.", route('cases.show', $case, false));
        $this->notify->applicant($case, 'Registrasi berhasil', "Registrasi {$reg->registration_number} telah diterima beserta {$uploads->count()} berkas audio.");
        if ($this->settings->bool('auto_process')) {
            $case->evidences->each(fn ($e) => $this->pipeline->start($e));
        }

        return [$reg, $code];
    }

    /** 16 karakter dari 31 simbol yang tidak mudah tertukar, sekitar 79 bit acak. */
    public static function newCode(): string
    {
        $abc = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $s = '';
        for ($i = 0; $i < 16; $i++) {
            $s .= $abc[random_int(0, strlen($abc) - 1)];
        }

        return implode('-', str_split($s, 4));
    }

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    /** Cabut kode lama dan terbitkan yang baru. */
    public function reissue(Registration $reg): string
    {
        $code = self::newCode();
        DB::transaction(function () use ($reg, $code) {
            $reg->accessToken()->first()?->update(['revoked_at' => now()]);
            $reg->accessToken()->create(['code_hash' => Hash::make(self::normalize($code)), 'issued_by' => auth()->id()]);
            $this->audit->log('penerbitan_ulang_akses', $reg);
        });

        return $code;
    }
}
