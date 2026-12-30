<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidAudio;
use App\Models\InstitutionSetting;
use App\Models\Registration;
use App\Services\ApplicantAccess;
use App\Services\Audit;
use App\Services\Pdf;
use App\Services\Qr;
use App\Services\RegistrationService;
use App\Services\Settings;
use App\Services\UploadStore;
use App\Support\Format;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RegistrationController extends Controller
{
    public function __construct(private UploadStore $uploads, private Settings $settings, private ApplicantAccess $access) {}

    /** Aturan yang sama dipakai formulir web dan REST API. */
    public static function rules(): array
    {
        $text = 'regex:/^[^<>{}\x00-\x1F]+$/u';

        return [
            'full_name' => ['required', 'string', 'min:3', 'max:150', $text, 'regex:/\p{L}{2,}/u'],
            'institution' => ['required', 'string', 'min:2', 'max:200', $text, 'regex:/\p{L}/u'],
            'institution_type' => ['nullable', Rule::in(array_keys(Labels::INSTITUTION_TYPE))],
            'examination_type' => ['required', Rule::in(array_keys(Labels::EXAM_TYPE))],
            'title' => ['nullable', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:5000'], 'purpose' => ['nullable', 'string', 'max:2000'], 'source' => ['nullable', 'string', 'max:300'],
            'consent_hak_rekaman' => ['accepted'], 'consent_batasan_ai' => ['accepted'], 'consent_privasi' => ['accepted'],
        ];
    }

    public static function clean(Request $r): void
    {
        $r->merge(array_map(fn ($v) => is_string($v) ? trim(preg_replace('/\s+/u', ' ', $v)) : $v, $r->only(['full_name', 'institution', 'title', 'source'])));
    }

    public function create()
    {
        return view('public.register');
    }

    public function store(Request $r, RegistrationService $service)
    {
        abort_unless($this->settings->bool('registration_open'), 403, 'Registrasi sedang ditutup.');
        self::clean($r);
        $max = $this->settings->int('upload_max_files');
        $data = $r->validate(self::rules() + ['uploads' => ['required_without:audio', 'array', 'min:1', "max:$max"], 'uploads.*' => ['uuid', 'distinct'], 'audio' => ['required_without:uploads', 'array', 'min:1', "max:$max"], 'audio.*' => ['file']]);
        $owner = $this->owner();
        $files = collect($data['uploads'] ?? [])->map(fn ($id) => $this->uploads->find($owner, $id));
        if ($files->contains(fn ($u) => $u?->status !== 'ready')) {
            throw ValidationException::withMessages(['uploads' => 'Ada berkas yang belum selesai diunggah atau tidak lolos validasi.']);
        }
        try {
            foreach ($r->file('audio', []) as $f) { // jalur tanpa JavaScript
                $files->push($this->uploads->direct($owner, $f));
            }
        } catch (InvalidAudio $e) {
            throw ValidationException::withMessages(['audio' => $e->getMessage()]);
        }
        $user = $r->user()?->hasRole('applicant') ? $r->user() : null;
        [$reg, $code] = $service->register($data, $files, $user);
        $this->access->grant($reg);
        session()->flash('access_code_once', $code);

        return $r->expectsJson() ? response()->json(['redirect' => route('register.receipt', $reg)], 201) : redirect()->route('register.receipt', $reg);
    }

    public function uploadStart(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:255', 'size' => 'required|integer|min:1']);
        abort_unless($this->settings->bool('registration_open') || $r->user()?->isStaff(), 403);

        return $this->guard(function () use ($d) {
            $u = $this->uploads->start($this->owner(), $d['name'], (int) $d['size']);

            return response()->json(['id' => $u->uuid, 'chunk_size' => config('afai.chunk_size'), 'chunks' => $u->chunk_count], 201);
        });
    }

    public function uploadChunk(Request $r, string $uuid)
    {
        $r->validate(['index' => 'required|integer|min:0', 'chunk' => 'required|file']);
        $u = $this->uploads->find($this->owner(), $uuid) ?? abort(404);

        return $this->guard(fn () => response()->json(['received' => $this->uploads->chunk($u, (int) $r->input('index'), $r->file('chunk'))->received_chunks]));
    }

    public function uploadFinish(string $uuid, Audit $audit)
    {
        $u = $this->uploads->find($this->owner(), $uuid) ?? abort(404);
        set_time_limit(1000);

        return $this->guard(function () use ($u, $audit) {
            try {
                $p = $this->uploads->finish($u)->probe;
            } catch (InvalidAudio $e) {
                $audit->log('validasi_file', $u, after: ['berkas' => $u->original_name, 'alasan' => $e->getMessage()], status: 'gagal');
                throw $e;
            }
            $audit->log('validasi_file', $u, after: ['berkas' => $u->original_name]);

            return response()->json(['id' => $u->uuid, 'name' => $u->original_name, 'size' => Format::bytes($p['size']), 'format' => strtoupper($p['extension']).' / '.$p['codec'], 'duration' => Format::time($p['duration'])]);
        });
    }

    public function uploadDiscard(string $uuid)
    {
        if ($u = $this->uploads->find($this->owner(), $uuid)) {
            $this->uploads->discard($u);
        }

        return response()->noContent();
    }

    public function receipt(Registration $registration)
    {
        $this->authorizeReceipt($registration);

        return view('public.receipt', ['reg' => $registration->load('applicant', 'case.evidences.file'), 'code' => session('access_code_once'), 'qr' => Qr::dataUri(route('verify.registration', $registration))]);
    }

    public function receiptPdf(Registration $registration, Pdf $pdf)
    {
        $this->authorizeReceipt($registration);
        session()->keep('access_code_once');
        $reg = $registration->load('applicant', 'case.evidences.file');
        $bytes = $pdf->render([['html' => view('pdf.receipt', ['reg' => $reg, 'inst' => InstitutionSetting::current(), 'qr' => Qr::dataUri(route('verify.registration', $reg))])->render()]], ['title' => $reg->registration_number, 'footer' => 'Bukti registrasi '.$reg->registration_number]);

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="bukti-'.$reg->registration_number.'.pdf"']);
    }

    private function authorizeReceipt(Registration $reg): void
    {
        if (! $this->access->owns(auth()->user(), $reg->case)) {
            abort_unless(auth()->user()?->can('registrations.manage'), 404);
        }
    }

    /** Unggahan terikat pada sesi browser, bukan pada alamat IP. */
    private function owner(): string
    {
        return session()->has('upload_owner') ? session('upload_owner') : tap(Str::random(40), fn ($v) => session()->put('upload_owner', $v));
    }

    private function guard(callable $fn)
    {
        try {
            return $fn();
        } catch (InvalidAudio $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
