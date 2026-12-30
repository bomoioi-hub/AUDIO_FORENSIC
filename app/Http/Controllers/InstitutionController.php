<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Services\Audit;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InstitutionController extends Controller
{
    public function __construct(private Audit $audit) {}

    public function index()
    {
        return view('institutions.index', ['rows' => Institution::withCount('applicants')->orderBy('name')->get()]);
    }

    public function store(Request $r)
    {
        $i = Institution::create($this->data($r));
        $this->audit->log('pembuatan_institusi', $i, after: $i->only('name', 'type'));

        return back()->with('success', 'Institusi ditambahkan.');
    }

    /** Nama pada registrasi lama adalah salinan tersendiri, sehingga tidak ikut berubah. */
    public function update(Request $r, Institution $institution)
    {
        $before = $institution->only('name', 'type', 'address', 'is_active');
        $institution->update($this->data($r, $institution));
        $this->audit->log('perubahan_institusi', $institution, $before, $institution->only('name', 'type', 'address', 'is_active'));

        return back()->with('success', 'Data institusi disimpan. Riwayat registrasi tidak berubah.');
    }

    private function data(Request $r, ?Institution $i = null): array
    {
        return $r->validate(['name' => ['required', 'string', 'min:2', 'max:200', Rule::unique('institutions')->ignore($i)], 'type' => ['required', Rule::in(array_keys(Labels::INSTITUTION_TYPE))], 'address' => 'nullable|string|max:500']) + ['is_active' => $i ? $r->boolean('is_active') : true];
    }
}
