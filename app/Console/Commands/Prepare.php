<?php

namespace App\Console\Commands;

use App\Support\EnvFile;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Symfony\Component\Process\ExecutableFinder;

/** Dipanggil scripts/install.bat. Aman dijalankan berulang: nilai yang sudah ada tidak pernah diganti. */
class Prepare extends Command
{
    protected $signature = 'afai:prepare';

    protected $description = 'Siapkan .env, kunci aplikasi, token layanan, dan lokasi program pendukung';

    public function handle(): int
    {
        $env = app()->environmentFilePath();
        if (! is_file($env)) {
            copy(base_path('.env.example'), $env);
            $this->line('.env dibuat dari .env.example');
        }
        $set = [];
        if ($this->value($env, 'APP_KEY') === '') {
            $set['APP_KEY'] = 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')));
            $this->line('Kunci aplikasi dibuat');
        }
        $token = $this->value($env, 'AFAI_INTERNAL_TOKEN');
        if (strlen($token) < 32) {
            $set['AFAI_INTERNAL_TOKEN'] = $token = bin2hex(random_bytes(32));
            $this->line('Token layanan internal dibuat');
        }
        $missing = 0;
        foreach (['AFAI_FFMPEG' => 'ffmpeg', 'AFAI_FFPROBE' => 'ffprobe', 'AFAI_MYSQL' => 'mysql', 'AFAI_MYSQLDUMP' => 'mysqldump'] as $k => $name) {
            $cur = $this->value($env, $k);
            if ($cur !== '' && $cur !== $name && is_file($cur)) {
                $this->line(str_pad($name, 10).$cur);

                continue;
            }
            $dirs = [base_path('tools/ffmpeg/bin'), 'C:/ffmpeg/bin', dirname(PHP_BINARY, 2).'/mysql/bin', 'C:/xampp/mysql/bin'];
            $path = (new ExecutableFinder)->find($name, null, $dirs);
            if (! $path) {
                $missing++;
                $this->error(str_pad($name, 10).'tidak ditemukan');

                continue;
            }
            $set[$k] = str_replace('\\', '/', $path);
            $this->line(str_pad($name, 10).$set[$k]);
        }
        $set && EnvFile::set($set, $env);

        $py = base_path('python-service/.env');
        is_file($py) || touch($py);
        $paths = ['AFAI_FFMPEG_PATH' => $set['AFAI_FFMPEG'] ?? null, 'AFAI_FFPROBE_PATH' => $set['AFAI_FFPROBE'] ?? null];
        EnvFile::set(['AFAI_INTERNAL_TOKEN' => $token] + array_filter($paths), $py);
        $this->info('Konfigurasi siap.'.($missing ? " $missing program belum ditemukan. Lihat docs/installation." : ''));

        return $missing ? 2 : 0;
    }

    private function value(string $file, string $key): string
    {
        return preg_match("/^$key=(.*)$/m", file_get_contents($file), $m) ? trim($m[1], " \t\r\"'") : '';
    }
}
