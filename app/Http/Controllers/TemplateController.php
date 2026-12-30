<?php

namespace App\Http\Controllers;

use App\Models\ReportTemplate;
use App\Services\Audit;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TemplateController extends Controller
{
    public function index()
    {
        return view('templates.index', ['rows' => ReportTemplate::orderBy('id')->get()]);
    }

    public function store(Request $r)
    {
        return $this->save($r, new ReportTemplate);
    }

    public function update(Request $r, ReportTemplate $template)
    {
        return $this->save($r, $template);
    }

    private function save(Request $r, ReportTemplate $t)
    {
        $d = $r->validate(['name' => 'required|string|max:150', 'content' => 'required|array', 'content.*' => 'nullable|string|max:20000']);
        DB::transaction(function () use ($t, $d, $r) {
            $t->fill(['name' => $d['name'], 'content' => array_map(strval(...), array_intersect_key($d['content'], ReportService::SECTIONS)), 'is_default' => $t->is_default || $r->boolean('is_default'), 'created_by' => $t->created_by ?? auth()->id()])->save();
            if ($r->boolean('is_default')) {
                ReportTemplate::whereKeyNot($t->id)->update(['is_default' => false]);
            }
            app(Audit::class)->log('perubahan_template', $t, after: ['nama' => $t->name]);
        });

        return redirect()->route('templates.index')->with('success', 'Template disimpan. Laporan yang sudah dibuat tidak berubah.');
    }
}
