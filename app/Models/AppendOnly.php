<?php

namespace App\Models;

use App\Services\Numbering;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Catatan hanya dapat ditambah. Setiap baris menyimpan hash baris sebelumnya sehingga
 * perubahan langsung di database dapat ditemukan oleh verifyChain().
 */
trait AppendOnly
{
    protected static function bootAppendOnly(): void
    {
        static::updating(fn () => throw new LogicException('Catatan ini hanya dapat ditambah, tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Catatan ini hanya dapat ditambah, tidak dapat dihapus.'));
    }

    public static function record(array $data): static
    {
        return DB::transaction(function () use ($data) {
            // Satu penulis pada satu waktu per rantai, sehingga dua baris tidak pernah menunjuk pendahulu yang sama.
            Numbering::lock((new static)->getTable() === 'audit_logs' ? 'R-AUDIT' : 'R-CUSTODY');
            $m = new static($data);
            if (in_array(HasPublicId::class, class_uses_recursive(static::class), true)) {
                $m->uuid ??= (string) str()->uuid();
            }
            $m->{$m->chainTime()} ??= now()->startOfSecond();
            $m->previous_hash = static::query()->lockForUpdate()->latest('id')->value('row_hash');
            $m->row_hash = $m->chainHash();
            $m->save();

            return $m;
        }, 3);
    }

    private function chainTime(): string
    {
        return $this->getTable() === 'audit_logs' ? 'created_at' : 'occurred_at';
    }

    public function chainHash(): string
    {
        $row = collect($this->attributesToArray())->except(['id', 'row_hash', 'created_at', 'updated_at', 'occurred_at'])
            ->map(fn ($v) => is_array($v) ? self::canonical($v) : ($v === null ? null : (string) $v))->sortKeys()->filter(fn ($v) => $v !== null)->all();
        $row['_time'] = $this->{$this->chainTime()}->format('Y-m-d H:i:s');

        return hash('sha256', json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function canonical(array $v): string
    {
        // MySQL 8 menyusun ulang kunci JSON, jadi urutan kunci tidak boleh memengaruhi hash.
        $sort = function (array $a) use (&$sort): array {
            if (! array_is_list($a)) {
                ksort($a, SORT_STRING);
            }

            return array_map(fn ($x) => is_array($x) ? $sort($x) : ($x === null ? null : (string) $x), $a);
        };

        return json_encode($sort($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{valid: bool, checked: int, broken_id: ?int} */
    public static function verifyChain(): array
    {
        $prev = null;
        $n = 0;
        foreach (static::query()->orderBy('id')->lazyById(500) as $row) {
            if ($row->previous_hash !== $prev || $row->row_hash !== $row->chainHash()) {
                return ['valid' => false, 'checked' => $n, 'broken_id' => $row->id];
            }
            $prev = $row->row_hash;
            $n++;
        }

        return ['valid' => true, 'checked' => $n, 'broken_id' => null];
    }
}
