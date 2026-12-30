<?php

namespace Tests\Feature;

use App\Exceptions\ActionError;
use App\Models\Applicant;
use App\Models\AuditLog;
use App\Models\BackupLog;
use App\Models\Evidence;
use App\Services\Backup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** mysqldump memakai koneksi sendiri, jadi data uji harus benar-benar tersimpan, bukan di dalam transaksi. */
class BackupTest extends TestCase
{
    protected $connectionsToTransact = [];

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    private function wipe(): void
    {
        DB::statement('set foreign_key_checks=0');
        foreach (DB::select('show tables') as $t) {
            $n = array_values((array) $t)[0];
            $n === 'migrations' || DB::table($n)->truncate();
        }
        DB::statement('set foreign_key_checks=1');
    }

    public function test_backup_and_restore_bring_back_database_and_evidence(): void
    {
        $this->makeRegistration();
        $e = Evidence::sole();
        $abs = Storage::path($e->file->stored_path);
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post('/cadangan', ['evidence' => 1])->assertSessionHas('success');
        $b = BackupLog::where('operation', 'backup')->sole();
        $this->assertSame('berhasil', $b->status);
        $this->post(route('backups.verify', $b))->assertSessionHas('success');

        chmod($abs, 0640);
        unlink($abs); // kehilangan berkas dan data
        Applicant::query()->update(['full_name' => 'Rusak']);
        $this->post(route('backups.restore', $b), ['confirm' => 'ya', 'current_password' => 'Sandi-Uji-2026'])->assertSessionHasErrors('confirm');
        $this->assertSame('Rusak', Applicant::sole()->full_name);
        $this->post(route('backups.restore', $b), ['confirm' => 'PULIHKAN', 'current_password' => 'Sandi-Uji-2026'])->assertSessionHas('success');
        $this->assertSame('Siti Contoh', Applicant::sole()->full_name);
        $this->assertSame($e->file->sha256, hash_file('sha256', $abs));
        $this->assertTrue(AuditLog::verifyChain()['valid']);
        $this->assertDatabaseHas('backup_logs', ['operation' => 'pengaman', 'status' => 'berhasil']);
        $this->assertDatabaseHas('backup_logs', ['operation' => 'restore', 'status' => 'berhasil']);

        $p = Storage::path('backups/'.$b->file_name); // arsip rusak ditolak sebelum menyentuh database
        file_put_contents($p, 'x', FILE_APPEND);
        $this->expectException(ActionError::class);
        app(Backup::class)->restore($b->fresh());
    }

    /** Komputer lama hilang: hanya arsip yang tersisa, database baru masih kosong dari perkara. */
    public function test_archive_from_another_computer_can_be_restored(): void
    {
        $this->makeRegistration();
        $e = Evidence::sole();
        $name = app(Backup::class)->create(true)->file_name;
        $away = sys_get_temp_dir()."/$name";
        rename(Storage::path("backups/$name"), $away);
        $abs = Storage::path($e->file->stored_path);
        chmod($abs, 0640);
        unlink($abs);
        $this->wipe();

        $ask = 'Database saat ini akan diganti dengan isi arsip. Cadangan pengaman dibuat lebih dahulu. Ketik PULIHKAN untuk melanjutkan';
        $this->artisan('afai:restore', ['arsip' => $away])->expectsQuestion($ask, 'tidak')->assertExitCode(1);
        $this->assertDatabaseCount('evidences', 0);
        $this->artisan('afai:restore', ['arsip' => $away])->expectsQuestion($ask, 'PULIHKAN')->assertExitCode(0);
        $this->assertSame($e->file->sha256, hash_file('sha256', $abs));
        $this->assertSame('Siti Contoh', Applicant::sole()->full_name);
        $this->artisan('afai:restore', ['arsip' => base_path('composer.json')])->assertExitCode(1);
        unlink($away);
    }

    public function test_encrypted_backup_needs_the_password(): void
    {
        config(['afai.backup_password' => 'rahasia-cadangan-uji']);
        $b = app(Backup::class)->create(false);
        $this->assertTrue($b->details['encrypted']);
        app(Backup::class)->verify($b);
        $this->assertStringNotContainsString('CREATE TABLE', file_get_contents(Storage::path('backups/'.$b->file_name)));
        config(['afai.backup_password' => null]);
        $this->expectException(ActionError::class);
        app(Backup::class)->verify($b);
    }
}
