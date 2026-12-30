<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use RuntimeException;

/** Tindakan ditolak dengan alasan yang aman dan berguna bagi pengguna. */
class ActionError extends RuntimeException
{
    public function render(Request $request)
    {
        return $request->expectsJson() ? response()->json(['message' => $this->getMessage()], 422) : back()->withInput()->with('error', $this->getMessage());
    }

    public function report(): bool
    {
        return true; // tidak perlu masuk log sebagai kesalahan sistem
    }
}
