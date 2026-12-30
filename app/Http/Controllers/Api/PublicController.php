<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InvalidAudio;
use App\Http\Controllers\Controller;
use App\Http\Controllers\RegistrationController;
use App\Services\ApplicantAccess;
use App\Services\RegistrationService;
use App\Services\Settings;
use App\Services\UploadStore;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublicController extends Controller
{
    public function register(Request $r, Settings $s, UploadStore $uploads, RegistrationService $service)
    {
        abort_unless($s->bool('registration_open'), 403, 'Registrasi sedang ditutup.');
        RegistrationController::clean($r);
        $d = $r->validate(RegistrationController::rules() + ['audio' => 'required|array|min:1|max:'.$s->int('upload_max_files'), 'audio.*' => 'required|file']);
        $owner = 'api-'.Str::random(40);
        try {
            $files = collect($r->file('audio'))->map(fn ($f) => $uploads->direct($owner, $f));
        } catch (InvalidAudio $e) {
            throw ValidationException::withMessages(['audio' => $e->getMessage()]);
        }
        [$reg, $code] = $service->register($d, $files);

        return response()->json(['registration_number' => $reg->registration_number, 'access_code' => $code, 'case_number' => $reg->case->case_number, 'evidences' => $reg->case->evidences->map(fn ($e) => ['number' => $e->evidence_number, 'sha256' => $e->file->sha256]), 'note' => 'Simpan kode akses. Kode ini tidak dapat ditampilkan kembali.'], 201);
    }

    public function status(Request $r, ApplicantAccess $access)
    {
        $d = $r->validate(['registration_number' => 'required|string|max:30', 'access_code' => 'required|string|max:40']);
        [$reg, $error] = $access->attempt($d['registration_number'], $d['access_code'], (string) $r->ip());
        abort_unless((bool) $reg, 403, (string) $error);
        $c = $reg->case;

        return ['registration_number' => $reg->registration_number, 'status' => $c->status, 'status_label' => Labels::get('CASE_STATUS', $c->status), 'results_released' => (bool) $c->results_released_at,
            'evidences' => $c->evidences->map(fn ($e) => ['number' => $e->evidence_number, 'processing' => $e->pipeline?->only('status', 'progress')])];
    }
}
