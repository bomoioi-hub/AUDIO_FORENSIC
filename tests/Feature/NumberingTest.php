<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Kasus wajib 8 dalam keadaan bersamaan: enam proses PHP berebut nomor dari baris yang sama. */
class NumberingTest extends TestCase
{
    protected $connectionsToTransact = [];

    public function test_parallel_processes_never_get_the_same_number(): void
    {
        $all = array_filter($this->parallel('foreach (range(1, 25) as $_) { echo DB::transaction(fn () => app(App\Services\Numbering::class)->next("UJI", 2000), 5), "\n"; }'), fn ($l) => str_starts_with($l, 'UJI-'));
        DB::table('number_sequences')->where('prefix', 'UJI')->delete();
        $this->assertCount(150, $all);
        $this->assertCount(150, array_unique($all));
        $this->assertSame('UJI-2000-000150', max($all));
    }

    /** Rantai hash tidak boleh bercabang ketika Apache, worker, dan penjadwal mencatat bersamaan. */
    public function test_parallel_audit_entries_keep_one_unbroken_chain(): void
    {
        $before = AuditLog::count();
        $this->parallel('foreach (range(1, 25) as $i) { app(App\Services\Audit::class)->log("uji_paralel", null, after: ["n" => $i]); }');
        $chain = AuditLog::verifyChain();
        $n = AuditLog::count() - $before;
        DB::table('audit_logs')->truncate();
        $this->assertSame(150, $n);
        $this->assertTrue($chain['valid']);
    }

    /** @return list<string> */
    private function parallel(string $code): array
    {
        $env = ['DB_DATABASE' => DB::getDatabaseName(), 'APP_ENV' => 'testing'];
        $ps = array_map(function () use ($code, $env) {
            $p = new Process([(new PhpExecutableFinder)->find(), base_path('artisan'), 'tinker', '--execute='.$code], base_path(), $env, timeout: 60);
            $p->start();

            return $p;
        }, range(1, 6));
        $all = [];
        foreach ($ps as $p) {
            $p->wait();
            $all = [...$all, ...explode("\n", trim($p->getOutput()))];
        }

        return $all;
    }
}
