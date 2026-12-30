<?php

namespace App\Http\Controllers;

use App\Models\InstitutionSetting;
use Illuminate\Support\Facades\Storage;

/** Hanya logo dan favicon instansi yang boleh dibaca publik dari ruang privat. */
class AssetController extends Controller
{
    public function __invoke(string $kind)
    {
        $path = InstitutionSetting::current()->{$kind.'_path'};
        abort_unless($path && Storage::exists($path), 404);

        return response()->file(Storage::path($path), ['Cache-Control' => 'public, max-age=3600']);
    }
}
