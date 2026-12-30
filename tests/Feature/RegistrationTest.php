<?php

namespace Tests\Feature;

use App\Models\AnalysisJob;
use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Models\Registration;
use App\Models\RegistrationAccessToken;
use App\Services\RegistrationService;
use App\Services\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    /** Kasus wajib 1 sampai 4: setiap syarat yang kurang membatalkan registrasi, juga bila formulir dilewati lewat URL langsung. */
    public static function missing(): array
    {
        return ['tanpa nama' => ['full_name'], 'tanpa institusi' => ['institution'], 'tanpa audio' => ['audio'], 'tanpa hak rekaman' => ['consent_hak_rekaman'],
            'tanpa persetujuan batasan AI' => ['consent_batasan_ai'], 'tanpa persetujuan privasi' => ['consent_privasi']];
    }

    #[DataProvider('missing')]
    public function test_registration_is_refused_when_a_requirement_is_missing(string $field): void
    {
        $this->post('/registrasi', $this->form([$field => null]))->assertSessionHasErrors($field);
        $this->postJson('/api/v1/registrations', $this->form([$field => null]))->assertStatus(422)->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('user_registrations', 0);
        $this->assertDatabaseCount('evidences', 0);
        $this->assertDatabaseCount('analysis_jobs', 0);
    }

    public static function badText(): array
    {
        return [['full_name', '   '], ['full_name', '123456'], ['full_name', '<script>alert(1)</script>'], ['institution', ' '], ['institution', '--'], ['institution', '<b>x</b>']];
    }

    #[DataProvider('badText')]
    public function test_blank_or_meaningless_identity_is_refused(string $field, string $value): void
    {
        $this->post('/registrasi', $this->form([$field => $value]))->assertSessionHasErrors($field);
        $this->assertDatabaseCount('user_registrations', 0);
    }

    /** Kasus wajib 5 dan 6. */
    public static function badFiles(): array
    {
        $mp3 = fn () => file_get_contents(__DIR__.'/../../sample-data/wawancara.mp3');

        return [
            'teks berekstensi mp3' => ['palsu.mp3', fn () => str_repeat('ini bukan audio ', 500)],
            'PHP berekstensi mp3' => ['shell.mp3', fn () => '<?php system($_GET["c"]); ?>'.str_repeat("\n", 900)],
            'ZIP berekstensi wav' => ['arsip.wav', fn () => "PK\x03\x04".random_bytes(4000)],
            'berkas kosong' => ['kosong.mp3', fn () => ''],
            'ekstensi terlarang' => ['rekaman.php', $mp3],
            'ekstensi ganda' => ['rekaman.mp3.exe', $mp3],
            'header WAV tanpa isi' => ['rusak.wav', fn () => 'RIFF'.pack('V', 36).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', 0)],
            'header MP3 lalu sampah' => ['rusak.mp3', fn () => "ID3\x04\x00\x00\x00\x00\x00\x00".random_bytes(6000)],
        ];
    }

    #[DataProvider('badFiles')]
    public function test_fake_or_corrupt_file_is_refused(string $name, \Closure $bytes): void
    {
        $f = UploadedFile::fake()->createWithContent($name, $bytes());
        $this->post('/registrasi', $this->form(['audio' => [$f]]))->assertSessionHasErrors();
        $this->assertDatabaseCount('user_registrations', 0);
        $this->assertDatabaseCount('evidences', 0);
        $this->assertSame([], Storage::allFiles('evidence'));
    }

    /** Kasus wajib 7. */
    public function test_valid_registration_creates_everything_once(): void
    {
        $r = $this->post('/registrasi', $this->form());
        $reg = Registration::sole();
        $r->assertRedirect(route('register.receipt', $reg));
        $case = ForensicCase::sole();
        $e = Evidence::sole();
        $this->assertMatchesRegularExpression('/^AF-\d{4}-\d{6}$/', $reg->registration_number);
        $this->assertMatchesRegularExpression('/^CASE-\d{4}-\d{6}$/', $case->case_number);
        $this->assertSame(hash_file('sha256', base_path('sample-data/wawancara.mp3')), $e->file->sha256);
        $this->assertSame(hash_file('sha512', base_path('sample-data/wawancara.mp3')), $e->file->sha512);
        $this->assertSame(3, $reg->consents()->count());
        $this->assertSame('pipeline', AnalysisJob::sole()->type);
        $this->assertDatabaseCount('jobs', 1);
        $code = session('access_code_once');
        $this->get(route('register.receipt', $reg))->assertOk()->assertSee($code)->assertSee($reg->registration_number);
        $this->get(route('register.receipt', $reg))->assertOk()->assertDontSee($code);
        $this->get(route('register.receipt.pdf', $reg))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_all_sample_formats_are_accepted_through_chunked_upload(): void
    {
        foreach (['wawancara.mp3', 'rapat-disunting.wav', 'pesanan-barang-m4a.m4a', 'wawancara-opus.opus'] as $n) {
            $bytes = file_get_contents(base_path("sample-data/$n"));
            $s = $this->postJson('/registrasi/unggah', ['name' => $n, 'size' => strlen($bytes)])->assertCreated()->json();
            foreach (str_split($bytes, $s['chunk_size']) as $i => $c) {
                $this->post("/registrasi/unggah/{$s['id']}/potongan", ['index' => $i, 'chunk' => UploadedFile::fake()->createWithContent('c', $c)], ['Accept' => 'application/json'])->assertOk();
            }
            $ids[] = $this->postJson("/registrasi/unggah/{$s['id']}/selesai")->assertOk()->json('id');
        }
        $this->postJson('/registrasi', $this->form(['audio' => null, 'uploads' => $ids]))->assertCreated();
        $this->assertDatabaseCount('evidences', 4);
    }

    public function test_upload_of_another_browser_cannot_be_used(): void
    {
        $id = $this->postJson('/registrasi/unggah', ['name' => 'a.mp3', 'size' => 100])->json('id');
        $this->flushSession();
        $this->postJson('/registrasi', $this->form(['audio' => null, 'uploads' => [$id]]))->assertStatus(422);
        $this->postJson("/registrasi/unggah/$id/selesai")->assertNotFound();
    }

    /** Kasus wajib 8. */
    public function test_registration_numbers_are_unique_and_sequential(): void
    {
        $n = collect(range(1, 4))->map(fn () => $this->makeRegistration()[0]->registration_number);
        $this->assertCount(4, $n->unique());
        $this->assertSame([1, 2, 3, 4], $n->map(fn ($x) => (int) substr($x, -6))->all());
    }

    /** Kasus wajib 9. */
    public function test_access_code_is_random_and_never_stored_in_plaintext(): void
    {
        [$reg, $code] = $this->makeRegistration();
        $this->assertMatchesRegularExpression('/^[2-9A-HJ-NP-Z]{4}(-[2-9A-HJ-NP-Z]{4}){3}$/', $code);
        $this->assertCount(200, array_unique(array_map(fn () => RegistrationService::newCode(), range(1, 200))));
        $hash = RegistrationAccessToken::sole()->code_hash;
        $plain = RegistrationService::normalize($code);
        $this->assertTrue(Hash::check($plain, $hash));
        foreach (DB::select('show tables') as $t) {
            $table = array_values((array) $t)[0];
            $dump = json_encode(DB::table($table)->get());
            $this->assertStringNotContainsString($code, $dump, $table);
            $this->assertStringNotContainsString($plain, $dump, $table);
        }
    }

    /** Kasus wajib 18: tidak ada kolom, isian, atau aturan NIP/NIK di seluruh alur pemohon. */
    public function test_applicant_flow_never_asks_for_employee_or_national_id(): void
    {
        $cols = collect(DB::select('select column_name as c from information_schema.columns where table_schema = database()'))->pluck('c')->map(strtolower(...));
        $this->assertCount(0, $cols->filter(fn ($c) => preg_match('/(^|_)(nip|nik|ktp|nidn|employee_id|national_id)($|_)/', $c)));
        foreach (['/registrasi', '/status', '/login', '/'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/name="[^"]*(nip|nik|ktp)[^"]*"/i', $html);
            $this->assertDoesNotMatchRegularExpression('/\b(NIP|NIK|KTP)\b/', strip_tags($html));
        }
        foreach (File::allFiles(resource_path('views/pdf')) as $f) {
            $this->assertDoesNotMatchRegularExpression('/\b(NIP|NIK|KTP)\b/', $f->getContents(), $f->getFilename());
        }
    }

    public function test_registration_can_be_closed(): void
    {
        app(Settings::class)->put(['registration_open' => '0']);
        $this->post('/registrasi', $this->form())->assertForbidden();
        $this->postJson('/api/v1/registrations', $this->form())->assertForbidden();
    }

    public function test_api_registration_and_status(): void
    {
        $d = $this->postJson('/api/v1/registrations', $this->form())->assertCreated()->json();
        $this->postJson('/api/v1/status', ['registration_number' => $d['registration_number'], 'access_code' => $d['access_code']])->assertOk()->assertJsonPath('results_released', false);
        $this->postJson('/api/v1/status', ['registration_number' => $d['registration_number'], 'access_code' => 'SALAH'])->assertForbidden();
    }
}
