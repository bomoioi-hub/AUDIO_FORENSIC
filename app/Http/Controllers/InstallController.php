<?php

namespace App\Http\Controllers;

use App\Models\InstitutionSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit;
use App\Services\Health;
use App\Services\Settings;
use App\Support\EnvFile;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Throwable;

/** Pemasangan awal. Setelah selesai, EnsureInstalled membuat seluruh rute ini menjawab 404. */
class InstallController extends Controller
{
    public const STEPS = [1 => 'Selamat datang', 2 => 'Kebutuhan sistem', 3 => 'Ekstensi PHP', 4 => 'Database', 5 => 'Layanan Python', 6 => 'FFmpeg', 7 => 'Izin penyimpanan', 8 => 'Identitas instansi', 9 => 'Super Admin', 10 => 'Konfigurasi awal', 11 => 'Selesai'];

    public const EXTENSIONS = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'gd', 'hash', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'session', 'tokenizer', 'xml', 'xmlwriter', 'zip', 'zlib'];

    public function show(Request $r, Health $health, ?int $step = null)
    {
        $max = (int) $r->session()->get('install_step', 1);
        $step = min($step ?? $max, $max);

        return view('install.show', ['step' => $step, 'max' => $max] + match ($step) {
            2 => ['checks' => $this->requirements()], 3 => ['checks' => $this->extensions()], 4 => ['db' => config('database.connections.mysql'), 'ready' => $this->databaseReady()], 5 => ['check' => $health->python()],
            6 => ['check' => $health->ffmpeg()], 7 => ['checks' => $this->permissions()], 8 => ['i' => $this->databaseReady() ? InstitutionSetting::current() : new InstitutionSetting], 10 => ['fields' => $this->fields()], default => [],
        });
    }

    public function store(Request $r, int $step, Health $health, Settings $settings, Audit $audit)
    {
        abort_if($step > (int) $r->session()->get('install_step', 1), 403);
        $failed = fn (array $checks) => collect($checks)->contains(fn ($c) => ! $c['ok']);
        switch ($step) {
            case 2:
                if ($failed($this->requirements())) {
                    return back()->with('error', 'Penuhi kebutuhan sistem yang bertanda gagal, lalu periksa kembali.');
                }
                break;
            case 3:
                if ($failed($this->extensions())) {
                    return back()->with('error', 'Aktifkan ekstensi yang belum tersedia di php.ini, lalu mulai ulang Apache.');
                }
                break;
            case 4:
                if ($e = $this->database($r)) {
                    return back()->withInput($r->except('password'))->with('error', $e);
                }
                break;
            case 5:
                if ($health->python()['status'] !== 'ok' && ! $r->boolean('skip')) {
                    return back()->with('error', 'Layanan Python belum siap. Jalankan scripts\\start-ai.bat, atau centang lewati untuk mengaturnya nanti.');
                }
                break;
            case 6:
                if ($health->ffmpeg()['status'] !== 'ok') {
                    return back()->with('error', 'FFmpeg wajib tersedia karena dipakai untuk memvalidasi setiap unggahan.');
                }
                break;
            case 7:
                if ($failed($this->permissions())) {
                    return back()->with('error', 'Folder yang bertanda gagal harus dapat ditulis oleh Apache.');
                }
                break;
            case 8:
                app(SettingController::class)->storeInstitution($r);
                break;
            case 9:
                $this->admin($r, $audit);
                break;
            case 10:
                $settings->put($r->validate(array_map(fn ($f) => $f[4], $this->fields())));
                // Ditulis terakhir: kunci installer hanya dipasang bila Super Admin benar-benar ada.
                abort_unless(User::withRole('super_admin')->exists(), 409, 'Super Admin belum dibuat.');
                EnvFile::set(['APP_URL' => $r->root()]); // dipakai untuk tautan di QR dan notifikasi
                file_put_contents(config('afai.installed_file'), json_encode(['installed_at' => now()->toIso8601String(), 'version' => config('afai.version')]));
                $audit->log('instalasi_selesai', actor: 'Installer');
                $r->session()->forget('install_step');

                return redirect()->route('login')->with('success', 'Instalasi selesai dan installer telah dikunci. Masuk dengan akun Super Admin yang baru dibuat.');
        }
        $r->session()->put('install_step', max($step + 1, (int) $r->session()->get('install_step', 1)));

        return redirect()->route('install', $step + 1);
    }

    private function admin(Request $r, Audit $audit): void
    {
        if (User::withRole('super_admin')->exists()) {
            return;
        }
        $d = $r->validate(['name' => 'required|string|min:3|max:150', 'email' => ['required', 'email', 'max:150', Rule::unique('users')], 'position' => 'nullable|string|max:150', 'password' => ['required', 'confirmed', Password::defaults()]]);
        DB::transaction(function () use ($d, $audit) {
            $u = User::create($d);
            $u->roles()->attach(Role::where('name', 'super_admin')->firstOrFail());
            $audit->log('pembuatan_super_admin', $u, actor: 'Installer');
        });
    }

    private function database(Request $r): ?string
    {
        $d = $r->validate(['host' => ['required', 'regex:/^[A-Za-z0-9.\-]+$/'], 'port' => 'required|integer|min:1|max:65535', 'database' => ['required', 'regex:/^[A-Za-z0-9_]{1,64}$/'], 'username' => ['required', 'regex:/^[A-Za-z0-9_.\-]{1,80}$/'], 'password' => 'nullable|string|max:200']);
        $d['password'] = (string) ($d['password'] ?? '');
        config(['database.connections.mysql' => array_merge(config('database.connections.mysql'), $d, ['database' => null])]);
        try {
            DB::purge('mysql');
            DB::connection('mysql')->statement("create database if not exists `{$d['database']}` character set utf8mb4 collate utf8mb4_unicode_ci");
            config(['database.connections.mysql.database' => $d['database']]);
            DB::purge('mysql');
            if (Schema::hasTable('users') && User::withRole('super_admin')->exists()) {
                return 'Database ini sudah berisi instalasi lain. Gunakan nama database baru agar data lama tidak tertimpa.';
            }
            Artisan::call('migrate', ['--force' => true]);
            (new DatabaseSeeder)->base();
        } catch (Throwable $e) {
            report($e);

            return 'Database belum dapat digunakan: '.mb_strimwidth($e->getMessage(), 0, 250, '…');
        }
        EnvFile::set(['DB_HOST' => $d['host'], 'DB_PORT' => $d['port'], 'DB_DATABASE' => $d['database'], 'DB_USERNAME' => $d['username'], 'DB_PASSWORD' => $d['password']]);

        return null;
    }

    private function databaseReady(): bool
    {
        return rescue(fn () => Schema::hasTable('system_settings'), false, false);
    }

    private function requirements(): array
    {
        return [['label' => 'PHP 8.2 atau lebih baru', 'ok' => PHP_VERSION_ID >= 80200, 'value' => PHP_VERSION], ['label' => 'APP_KEY sudah dibuat', 'ok' => (bool) config('app.key'), 'value' => config('app.key') ? 'tersedia' : 'jalankan php artisan key:generate'],
            ['label' => 'Token layanan internal', 'ok' => strlen(config('afai.service_token')) >= 32, 'value' => strlen(config('afai.service_token')) >= 32 ? 'tersedia' : 'jalankan scripts\\install.bat'], ['label' => 'Berkas .env dapat ditulis', 'ok' => is_writable(base_path('.env')), 'value' => '.env'],
            ['label' => 'Ukuran potongan unggahan', 'ok' => ini_parse_quantity(ini_get('upload_max_filesize')) >= config('afai.chunk_size') && ini_parse_quantity(ini_get('post_max_size')) > config('afai.chunk_size'), 'value' => ini_get('upload_max_filesize').' / '.ini_get('post_max_size').' (minimal 5M / 8M)']];
    }

    private function extensions(): array
    {
        return array_map(fn ($e) => ['label' => $e, 'ok' => extension_loaded($e), 'value' => extension_loaded($e) ? 'aktif' : 'belum aktif'], self::EXTENSIONS);
    }

    private function permissions(): array
    {
        return array_map(fn ($p) => ['label' => $p, 'ok' => (is_dir(base_path($p)) || @mkdir(base_path($p), 0775, true)) && is_writable(base_path($p)), 'value' => is_writable(base_path($p)) ? 'dapat ditulis' : 'tidak dapat ditulis'],
            ['storage/app/private', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache']);
    }

    private function fields(): array
    {
        return array_intersect_key(config('afai.settings'), array_flip(['app_name', 'ai_model', 'ai_device', 'ai_mode', 'ai_language', 'upload_max_mb', 'retention_days', 'session_timeout']));
    }
}
