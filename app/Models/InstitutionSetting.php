<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstitutionSetting extends Model
{
    protected $guarded = ['id'];

    public static function current(): self
    {
        return self::first() ?? (new self)->forceFill(['name' => 'Instansi Pemeriksa']);
    }
}
