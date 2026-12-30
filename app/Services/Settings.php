<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/** Pengaturan aplikasi; skema dan nilai bawaan ada di config/afai.php. */
class Settings
{
    private const CACHE = 'afai.settings';

    public function get(string $key): ?string
    {
        return $this->all()[$key] ?? config("afai.settings.$key.3");
    }

    /** Memungkinkan $setting('kunci') di Blade. */
    public function __invoke(string $key): ?string
    {
        return $this->get($key);
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function float(string $key): float
    {
        return (float) $this->get($key);
    }

    public function bool(string $key): bool
    {
        return (bool) (int) $this->get($key);
    }

    /** @param array<string, mixed> $values */
    public function put(array $values, ?int $userId = null): void
    {
        foreach ($values as $k => $v) {
            $row = SystemSetting::firstOrNew(['key' => $k]);
            $row->fill(['value' => $row->is_encrypted ? Crypt::encryptString((string) $v) : (string) $v, 'updated_by' => $userId])->save();
        }
        Cache::forget(self::CACHE);
    }

    private function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE, fn () => SystemSetting::all()->mapWithKeys(fn ($s) => [$s->key => $s->is_encrypted ? Crypt::decryptString($s->value) : $s->value])->all());
        } catch (Throwable) {
            return []; // database belum siap, misalnya saat instalasi
        }
    }
}
