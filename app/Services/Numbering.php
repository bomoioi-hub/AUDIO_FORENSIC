<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

class Numbering
{
    /**
     * Nomor berikutnya, misalnya AF-2026-000001. Baris urutan dikunci sampai transaksi pemanggil selesai,
     * sehingga dua registrasi bersamaan tidak mungkin memperoleh nomor yang sama.
     */
    public function next(string $prefix, ?int $year = null): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Numbering::next harus dipanggil di dalam transaksi.');
        }
        $year ??= now()->year;
        DB::table('number_sequences')->insertOrIgnore(['prefix' => $prefix, 'year' => $year, 'last_value' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $row = DB::table('number_sequences')->where(compact('prefix', 'year'))->lockForUpdate()->first();
        DB::table('number_sequences')->where('id', $row->id)->update(['last_value' => $row->last_value + 1, 'updated_at' => now()]);

        return sprintf('%s-%d-%06d', $prefix, $year, $row->last_value + 1);
    }
}
