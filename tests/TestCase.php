<?php

namespace Tests;

use App\Models\CaseAssignment;
use App\Models\ForensicCase;
use App\Models\Registration;
use App\Models\User;
use App\Services\RegistrationService;
use App\Services\UploadStore;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local'); // barang bukti uji tidak pernah menyentuh penyimpanan sesungguhnya
        $this->withoutVite();
        (new DatabaseSeeder)->base();
    }

    protected function sample(string $name = 'wawancara.mp3', ?string $as = null): UploadedFile
    {
        return new UploadedFile(base_path("sample-data/$name"), $as ?? $name, test: true);
    }

    /** Data formulir yang lengkap dan sah. */
    protected function form(array $change = []): array
    {
        return array_filter($change + ['full_name' => 'Siti Contoh', 'institution' => 'Universitas Contoh', 'examination_type' => 'lengkap', 'consent_hak_rekaman' => '1', 'consent_batasan_ai' => '1', 'consent_privasi' => '1', 'audio' => [$this->sample()]], fn ($v) => $v !== null);
    }

    /** @return array{Registration, string} */
    protected function makeRegistration(array $data = [], ?User $account = null, string $file = 'wawancara.mp3'): array
    {
        $up = app(UploadStore::class)->direct('uji', $this->sample($file));

        return app(RegistrationService::class)->register($data + ['full_name' => 'Siti Contoh', 'institution' => 'Universitas Contoh', 'examination_type' => 'lengkap'], collect([$up]), $account);
    }

    protected function user(string $role): User
    {
        return User::factory()->role($role)->create();
    }

    protected function assign(ForensicCase $case, User $u, string $role = 'utama'): User
    {
        CaseAssignment::create(['case_id' => $case->id, 'user_id' => $u->id, 'role' => $role, 'assigned_by' => $u->id]);
        $case->unsetRelation('assignments');

        return $u;
    }
}
