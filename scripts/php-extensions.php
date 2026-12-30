<?php

/**
 * Memeriksa ekstensi PHP yang dibutuhkan. Dengan --enable, baris ekstensi yang masih berupa komentar di php.ini
 * diaktifkan setelah salinan php.ini dibuat. Berjalan tanpa Composer karena dipakai sebelum pustaka terpasang.
 */
$need = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'gd', 'hash', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'session', 'tokenizer', 'xml', 'xmlwriter', 'zip', 'zlib'];
$missing = array_values(array_filter($need, fn ($e) => ! extension_loaded($e)));
if (! $missing) {
    echo "      Ekstensi PHP lengkap\n";
    exit(0);
}
if (! in_array('--enable', $argv, true)) {
    echo '      Ekstensi belum aktif: '.implode(', ', $missing)."\n";
    echo '      php.ini: '.(php_ini_loaded_file() ?: 'tidak ada')."\n";
    exit(1);
}
$ini = php_ini_loaded_file();
if (! $ini || ! is_writable($ini)) {
    echo "[GAGAL] php.ini tidak ditemukan atau tidak dapat ditulis. Jalankan sebagai administrator.\n";
    exit(1);
}
$copy = $ini.'.sebelum-afai-'.date('YmdHis');
if (! copy($ini, $copy)) {
    echo "[GAGAL] Salinan php.ini tidak dapat dibuat, jadi tidak ada yang diubah.\n";
    exit(1);
}
$text = file_get_contents($ini);
foreach ($missing as $e) {
    $text = preg_replace('/^\s*;\s*(extension\s*=\s*(?:php_)?'.$e.'(?:\.dll)?\s*)$/mi', '$1', $text, 1, $n);
    if (! $n) {
        $text = rtrim($text)."\r\nextension=$e\r\n";
    }
}
file_put_contents($ini, $text);
echo '      Diaktifkan: '.implode(', ', $missing)."\n      Salinan php.ini lama: $copy\n";
