<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustodyLog;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $r)
    {
        $f = $r->validate(['q' => 'nullable|string|max:100', 'action' => 'nullable|string|max:60', 'from' => 'nullable|date', 'to' => 'nullable|date']);
        $rows = AuditLog::query()->when($f['q'] ?? null, fn ($x, $q) => $x->where(fn ($w) => $w->where('actor', 'like', "%$q%")->orWhere('subject_id', 'like', "%$q%")->orWhere('ip_address', $q)))
            ->when($f['action'] ?? null, fn ($x, $v) => $x->where('action', $v))->when($f['from'] ?? null, fn ($x, $v) => $x->whereDate('created_at', '>=', $v))->when($f['to'] ?? null, fn ($x, $v) => $x->whereDate('created_at', '<=', $v));

        return view('audit.index', ['f' => $f, 'rows' => $rows->latest('id')->paginate(40)->withQueryString(), 'actions' => AuditLog::distinct()->orderBy('action')->pluck('action')]);
    }

    public function verify()
    {
        $a = AuditLog::verifyChain();
        $c = CustodyLog::verifyChain();
        $ok = $a['valid'] && $c['valid'];

        return back()->with($ok ? 'success' : 'error', $ok ? "Rantai catatan utuh: {$a['checked']} audit log dan {$c['checked']} catatan custody diperiksa."
            : 'Rantai catatan TIDAK utuh. Baris pertama yang bermasalah: '.($a['broken_id'] ? "audit #{$a['broken_id']} " : '').($c['broken_id'] ? "custody #{$c['broken_id']}" : ''));
    }
}
