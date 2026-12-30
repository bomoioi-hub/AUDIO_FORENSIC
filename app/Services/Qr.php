<?php

namespace App\Services;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;

final class Qr
{
    public static function png(string $text, int $size = 260): string
    {
        return (new Writer(new GDLibRenderer($size, 2)))->writeString($text);
    }

    public static function dataUri(string $text, int $size = 260): string
    {
        return 'data:image/png;base64,'.base64_encode(self::png($text, $size));
    }
}
