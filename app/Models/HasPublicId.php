<?php

namespace App\Models;

use Illuminate\Support\Str;

/** Identifier publik berupa UUID acak; id berurutan tidak pernah muncul di URL. */
trait HasPublicId
{
    protected static function bootHasPublicId(): void
    {
        static::creating(fn ($m) => $m->uuid ??= (string) Str::uuid());
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
