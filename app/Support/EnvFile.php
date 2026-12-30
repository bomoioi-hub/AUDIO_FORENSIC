<?php

namespace App\Support;

use RuntimeException;

final class EnvFile
{
    public static function set(array $values, ?string $path = null): void
    {
        $path ??= app()->environmentFilePath();
        $env = file_get_contents($path);
        foreach ($values as $k => $v) {
            // Tanda kutip tunggal: phpdotenv tidak mengartikan $ maupun escape di dalamnya.
            $v = (string) $v;
            if (preg_match('/[\r\n\']/', $v)) {
                throw new RuntimeException("Nilai $k tidak boleh memuat baris baru atau tanda kutip tunggal.");
            }
            $line = $k.'='.(preg_match('/^[A-Za-z0-9_.\-]*$/', $v) ? $v : "'$v'");
            $env = preg_match("/^$k=.*$/m", $env) ? preg_replace_callback("/^$k=.*$/m", fn () => $line, $env) : rtrim($env)."\n$line\n";
        }
        file_put_contents($path, $env, LOCK_EX);
    }
}
