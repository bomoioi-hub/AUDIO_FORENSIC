<?php

/**
 * Menyusun docs/database/tables.md dari database yang sedang dipakai, agar dokumentasi tidak menyimpang dari migrasi.
 * Jalankan: php artisan tinker docs/database/build.php
 */
use Illuminate\Support\Facades\Schema;

$out = "# Daftar tabel\n\nBerkas ini dihasilkan oleh `docs/database/build.php` dari hasil migrasi. Penjelasan rancangannya ada di [README](README.md).\n";
foreach (collect(Schema::getTables(schema: DB::getDatabaseName()))->sortBy('name') as $t) {
    $name = $t['name'];
    $out .= "\n## $name\n\n| Kolom | Tipe | Boleh kosong |\n| --- | --- | --- |\n";
    foreach (Schema::getColumns($name) as $c) {
        $out .= "| `{$c['name']}` | {$c['type']} | ".($c['nullable'] ? 'ya' : 'tidak')." |\n";
    }
    if ($fk = Schema::getForeignKeys($name)) {
        $out .= "\nRelasi: ".implode('; ', array_map(fn ($k) => '`'.implode(',', $k['columns'])."` ke `{$k['foreign_table']}` (saat dihapus: {$k['on_delete']})", $fk)).".\n";
    }
}
file_put_contents(base_path('docs/database/tables.md'), $out);
echo 'Selesai', PHP_EOL;
