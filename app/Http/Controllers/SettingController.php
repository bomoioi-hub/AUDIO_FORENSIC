<?php

namespace App\Http\Controllers;

use App\Exceptions\AiServiceError;
use App\Models\AiModelSetting;
use App\Models\InstitutionSetting;
use App\Services\AiClient;
use App\Services\Audit;
use App\Services\Health;
use App\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingController extends Controller
{
    public function __construct(private Settings $settings, private Audit $audit) {}

    public function edit(string $group = 'aplikasi')
    {
        abort_unless(isset(config('afai.setting_groups')[$group]), 404);

        return view('settings.edit', ['group' => $group, 'fields' => $this->fields($group)]);
    }

    public function update(Request $r, string $group)
    {
        abort_unless(isset(config('afai.setting_groups')[$group]), 404);
        $fields = $this->fields($group);
        foreach ($fields as $k => $f) {
            if ($f[2] === 'bool') {
                $r->merge([$k => $r->boolean($k) ? '1' : '0']);
            }
        }
        $d = $r->validate(array_map(fn ($f) => $f[4], $fields), [], array_map(fn ($f) => $f[1], $fields));
        $before = [];
        foreach ($d as $k => $v) {
            if ($this->settings->get($k) === (string) $v) {
                unset($d[$k]);
            } else {
                $before[$k] = $this->settings->get($k);
            }
        }
        $this->settings->put($d, $r->user()->id);
        $this->audit->log('perubahan_konfigurasi', null, $before, $d);

        return back()->with('success', $d ? 'Pengaturan disimpan.' : 'Tidak ada yang berubah.');
    }

    public function institution()
    {
        return view('settings.institution', ['i' => InstitutionSetting::current()]);
    }

    public function saveInstitution(Request $r)
    {
        $this->storeInstitution($r);

        return back()->with('success', 'Identitas instansi disimpan.');
    }

    /** Dipakai juga oleh installer. */
    public function storeInstitution(Request $r): InstitutionSetting
    {
        $img = 'nullable|image|mimes:png,jpg,jpeg|max:2048|dimensions:max_width=4000,max_height=4000';
        $d = $r->validate(['name' => 'required|string|min:3|max:200', 'address' => 'nullable|string|max:500', 'email' => 'nullable|email|max:150', 'phone' => 'nullable|string|max:50', 'website' => 'nullable|string|max:150', 'issue_place' => 'nullable|string|max:100',
            'leader_name' => 'nullable|string|max:150', 'leader_position' => 'nullable|string|max:150', 'logo' => $img, 'favicon' => $img, 'stamp' => $img]);
        $i = InstitutionSetting::first() ?? new InstitutionSetting;
        $before = $i->only('name', 'address', 'email', 'leader_name');
        foreach (['logo', 'favicon', 'stamp'] as $k) {
            unset($d[$k]);
            if ($r->hasFile($k)) {
                $d[$k.'_path'] = $r->file($k)->store('institution');
            }
        }
        $i->fill($d)->save();
        $this->audit->log('perubahan_konfigurasi', $i, $before, $i->only('name', 'address', 'email', 'leader_name'));

        return $i;
    }

    public function models(AiClient $ai)
    {
        $live = null;
        $error = null;
        try {
            $live = $ai->models();
        } catch (AiServiceError $e) {
            $error = $e->getMessage();
        }

        return view('settings.models', ['rows' => AiModelSetting::orderBy('task')->orderBy('size_mb')->get(), 'live' => $live, 'error' => $error]);
    }

    public function saveModel(Request $r, AiModelSetting $model)
    {
        $on = $r->boolean('is_enabled');
        if ($r->boolean('is_default') && $model->task === 'transkripsi') {
            DB::transaction(function () use ($model, $r) {
                AiModelSetting::where('task', 'transkripsi')->update(['is_default' => false]);
                $model->update(['is_default' => true, 'is_enabled' => true]);
                $this->settings->put(['ai_model' => $model->name], $r->user()->id);
            });
        } elseif ($model->name === $this->settings->get('ai_model') && ! $on) {
            return back()->with('error', 'Model bawaan tidak dapat dinonaktifkan. Pilih model bawaan lain terlebih dahulu.');
        } else {
            $model->update(['is_enabled' => $on]);
        }
        $this->audit->log('perubahan_konfigurasi', $model, after: $model->only('name', 'is_enabled', 'is_default'));

        return back()->with('success', 'Konfigurasi model disimpan.');
    }

    public function system(Health $health, AiClient $ai)
    {
        return view('settings.system', ['health' => $health->all(true), 'info' => rescue(fn () => $ai->info(), null, false), 'php' => ['Versi PHP' => PHP_VERSION, 'Laravel' => app()->version(), 'Aplikasi' => config('afai.version'), 'Zona waktu' => config('app.timezone'), 'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'), 'memory_limit' => ini_get('memory_limit'), 'Layanan Python' => config('afai.service_url'), 'FFmpeg' => config('afai.ffmpeg'), 'FFprobe' => config('afai.ffprobe'), 'mysqldump' => config('afai.mysqldump')]]);
    }

    public function test(string $service, Health $health)
    {
        $s = $health->{$service}();

        return back()->with($s['status'] === 'ok' ? 'success' : 'error', ucfirst($service).': '.strtoupper($s['status']).", {$s['latency']} ms. {$s['message']}");
    }

    private function fields(string $group): array
    {
        return array_filter(config('afai.settings'), fn ($f) => $f[0] === $group);
    }
}
