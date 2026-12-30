<?php

namespace App\Http\Controllers;

use App\Models\BackupLog;
use App\Services\Audit;
use App\Services\Backup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

class BackupController extends Controller
{
    public function __construct(private Backup $backup) {}

    public function index()
    {
        return view('backups.index', ['rows' => BackupLog::with('user')->latest('id')->paginate(20)]);
    }

    public function store(Request $r)
    {
        set_time_limit(0);
        try {
            $b = $this->backup->create($r->boolean('evidence'));
        } catch (Throwable $e) {
            return back()->with('error', 'Cadangan gagal: '.$e->getMessage());
        }

        return back()->with('success', "Cadangan {$b->file_name} selesai.");
    }

    public function verify(BackupLog $backup)
    {
        $m = $this->backup->verify($backup);

        return back()->with('success', 'Arsip utuh. '.count($m['files']).' berkas di dalamnya cocok dengan checksum.');
    }

    public function download(BackupLog $backup, Audit $audit)
    {
        abort_unless($backup->status === 'berhasil' && Storage::exists('backups/'.$backup->file_name), 404);
        $audit->log('pengunduhan_cadangan', $backup);

        return Storage::download('backups/'.$backup->file_name);
    }

    public function restore(Request $r, BackupLog $backup)
    {
        abort_unless(in_array($backup->operation, ['backup', 'pengaman'], true) && $backup->status === 'berhasil', 404);
        $r->validate(['confirm' => ['required', Rule::in(['PULIHKAN'])], 'current_password' => 'required|current_password'], ['confirm.in' => 'Ketik PULIHKAN dengan huruf besar untuk melanjutkan.']);
        set_time_limit(0);
        $x = $this->backup->restore($backup);

        return redirect()->route('backups.index')->with($x['ok'] ? 'success' : 'error', $x['ok'] ? "Pemulihan selesai. {$x['barang_bukti_diperiksa']} barang bukti dan seluruh rantai catatan terverifikasi. Cadangan pengaman: {$x['safety']}."
            : 'Database dipulihkan, tetapi pemeriksaan integritas menemukan masalah. Hash tidak cocok: '.(implode(', ', $x['hash_tidak_cocok']) ?: 'tidak ada').'. Berkas hilang: '.(implode(', ', $x['berkas_hilang']) ?: 'tidak ada').'.');
    }
}
