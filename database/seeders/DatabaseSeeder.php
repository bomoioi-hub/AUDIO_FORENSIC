<?php

namespace Database\Seeders;

use App\Models\AiModelSetting;
use App\Models\Permission;
use App\Models\ReportTemplate;
use App\Models\Role;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Hanya data dasar. Data demonstrasi dibuat terpisah: php artisan db:seed --class=DemoSeeder */
    public function run(): void
    {
        $this->base();
    }

    public function base(): void
    {
        foreach (config('afai.permissions') as $group => $items) {
            foreach ($items as $name => $label) {
                Permission::updateOrCreate(['name' => $name], ['label' => $label, 'group' => $group]);
            }
        }
        foreach (config('afai.roles') as $name => [$label, $desc, $perms]) {
            $role = Role::firstOrNew(['name' => $name]);
            $new = ! $role->exists;
            $role->fill(['label' => $label, 'description' => $desc, 'is_system' => true])->save();
            if ($new) { // perubahan permission oleh Super Admin tidak ditimpa
                $role->permissions()->sync(Permission::when($perms !== ['*'], fn ($q) => $q->whereIn('name', $perms))->pluck('id'));
            }
        }
        $hf = 'https://huggingface.co/';
        foreach ([['tiny', 75], ['base', 145], ['small', 484], ['medium', 1530], ['large-v3-turbo', 1620], ['large-v3', 3090]] as [$n, $mb]) {
            AiModelSetting::firstOrCreate(['task' => 'transkripsi', 'name' => $n], ['label' => "Whisper $n (faster-whisper)", 'license' => 'MIT', 'source' => $hf.($n === 'large-v3-turbo' ? 'mobiuslabsgmbh' : 'Systran')."/faster-whisper-$n", 'size_mb' => $mb, 'is_default' => $n === 'small']);
        }
        AiModelSetting::firstOrCreate(['task' => 'diarization', 'name' => 'pyannote-segmentation-3.0'], ['label' => 'Segmentasi pembicara pyannote 3.0 (ONNX)', 'license' => 'MIT', 'source' => $hf.'csukuangfj/sherpa-onnx-pyannote-segmentation-3-0', 'size_mb' => 6, 'is_default' => true]);
        AiModelSetting::firstOrCreate(['task' => 'diarization', 'name' => 'wespeaker-resnet34-lm'], ['label' => 'Embedding WeSpeaker ResNet34-LM', 'license' => 'CC-BY-4.0', 'source' => $hf.'Wespeaker/wespeaker-voxceleb-resnet34-LM', 'size_mb' => 27, 'is_default' => true]);
        if (ReportTemplate::doesntExist()) {
            ReportTemplate::create(['name' => 'Template standar', 'is_default' => true, 'content' => require database_path('data/report-template.php')]);
        }
    }
}
