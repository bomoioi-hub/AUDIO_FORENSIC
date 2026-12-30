<?php

namespace App\Services;

use App\Exceptions\InvalidAudio;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/** Pemeriksaan berlapis: ekstensi, signature, MIME, FFprobe, durasi, lalu decoding penuh. */
class AudioValidator
{
    public const EXTENSIONS = ['mp3', 'wav', 'm4a', 'aac', 'flac', 'ogg', 'oga', 'opus', 'amr', 'wma', 'mp4', 'webm', 'mka', 'aiff', 'aif', 'caf', '3gp', 'mov', 'mkv', 'wv'];

    /** Demuxer FFmpeg yang diizinkan per signature. Playlist dan format teks (hls, concat) tidak pernah diterima. */
    private const FORMATS = 'mp3,wav,w64,mov,aac,flac,ogg,amr,amrnb,amrwb,asf,matroska,webm,aiff,caf,wv';

    public function __construct(private Settings $settings) {}

    /** @return array{extension: string, mime: string, size: int, duration: float, sample_rate: ?int, channels: ?int, codec: ?string, container: ?string, bitrate: ?int, bit_depth: ?int} */
    public function validate(string $path, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (! in_array($ext, self::EXTENSIONS, true)) {
            throw new InvalidAudio("Ekstensi .$ext tidak termasuk format audio yang didukung.");
        }
        clearstatcache(true, $path);
        $size = is_file($path) ? filesize($path) : 0;
        if ($size === 0) {
            throw new InvalidAudio('Berkas kosong tidak dapat diterima.');
        }
        if ($size > $this->settings->int('upload_max_mb') * 1048576) {
            throw new InvalidAudio('Ukuran berkas melebihi batas '.$this->settings->int('upload_max_mb').' MB.');
        }
        $family = $this->signature((string) file_get_contents($path, false, null, 0, 4100));
        if ($family === null) {
            throw new InvalidAudio('Isi berkas bukan audio yang dikenali. Berkas yang hanya diganti namanya menjadi audio ditolak.');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! preg_match('#^(audio/|video/|application/(ogg|octet-stream|mp4|vnd\.ms-asf|x-matroska)$)#', $mime)) {
            throw new InvalidAudio("Tipe isi berkas ($mime) bukan audio.");
        }
        $probe = $this->probe($path);
        $audio = collect($probe['streams'] ?? [])->firstWhere('codec_type', 'audio');
        if (! $audio) {
            throw new InvalidAudio('Berkas tidak memuat aliran audio.');
        }
        $fmt = $probe['format'] ?? [];
        $duration = (float) ($fmt['duration'] ?? $audio['duration'] ?? 0);
        $decoded = $this->decode($path, $duration);
        $duration = $duration > 0 ? $duration : $decoded;
        if ($duration < $this->settings->float('upload_min_seconds')) {
            throw new InvalidAudio('Durasi audio terlalu pendek untuk diperiksa.');
        }
        if ($duration > $this->settings->int('upload_max_hours') * 3600) {
            throw new InvalidAudio('Durasi audio melebihi batas '.$this->settings->int('upload_max_hours').' jam.');
        }
        // Berkas terpotong: header menjanjikan durasi yang isinya tidak ada.
        if ($decoded < $duration * 0.9 - 1) {
            throw new InvalidAudio('Berkas audio rusak atau tidak lengkap: hanya sebagian yang dapat didekode.');
        }

        return [
            'extension' => $ext, 'mime' => $mime, 'size' => $size, 'duration' => round($duration, 3),
            'sample_rate' => isset($audio['sample_rate']) ? (int) $audio['sample_rate'] : null, 'channels' => $audio['channels'] ?? null,
            'codec' => $audio['codec_name'] ?? null, 'container' => isset($fmt['format_name']) ? substr($fmt['format_name'], 0, 80) : null,
            'bitrate' => (int) ($audio['bit_rate'] ?? $fmt['bit_rate'] ?? 0) ?: null,
            'bit_depth' => (int) ($audio['bits_per_raw_sample'] ?? 0) ?: ((int) ($audio['bits_per_sample'] ?? 0) ?: null),
        ];
    }

    public function signature(string $h): ?string
    {
        $at = fn (string $s, int $o = 0) => substr($h, $o, strlen($s)) === $s;

        return match (true) {
            $at('ID3') => 'mp3',
            ($at('RIFF') || $at('RF64')) && $at('WAVE', 8) => 'wav',
            $at('fLaC') => 'flac',
            $at('OggS') => 'ogg',
            $at('ftyp', 4) => 'mp4',
            $at('#!AMR') => 'amr',
            $at("\x30\x26\xB2\x75\x8E\x66\xCF\x11") => 'asf',
            $at("\x1A\x45\xDF\xA3") => 'matroska',
            $at('FORM') && ($at('AIFF', 8) || $at('AIFC', 8)) => 'aiff',
            $at('caff') => 'caf',
            $at('wvpk') => 'wavpack',
            $at('ADIF') => 'aac',
            // Frame MPEG/ADTS: 11 atau 12 bit sinkronisasi diikuti kombinasi header yang sah.
            strlen($h) > 4 && $h[0] === "\xFF" && (ord($h[1]) & 0xF6) === 0xF0 => 'aac',
            strlen($h) > 4 && $h[0] === "\xFF" && (ord($h[1]) & 0xE0) === 0xE0 && (ord($h[1]) & 0x18) !== 0x08 && (ord($h[1]) & 0x06) !== 0 && (ord($h[2]) & 0xF0) !== 0xF0 && (ord($h[2]) & 0x0C) !== 0x0C => 'mp3',
            default => null,
        };
    }

    private function probe(string $path): array
    {
        $p = $this->run([config('afai.ffprobe'), '-v', 'error', '-protocol_whitelist', 'file', '-format_whitelist', self::FORMATS, '-print_format', 'json', '-show_format', '-show_streams', $path], 60);
        $data = json_decode($p->getOutput(), true);
        if (! $p->isSuccessful() || ! is_array($data)) {
            throw new InvalidAudio('Berkas tidak dapat dibaca sebagai audio.');
        }

        return $data;
    }

    /** Mendekode seluruh aliran audio dan mengembalikan durasi yang benar-benar terbaca. */
    private function decode(string $path, float $duration): float
    {
        $p = $this->run([config('afai.ffmpeg'), '-nostdin', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-format_whitelist', self::FORMATS, '-i', $path, '-map', '0:a:0', '-vn', '-f', 'null', '-progress', 'pipe:1', '-'], 900);
        preg_match_all('/out_time_(?:us|ms)=(\d+)/', $p->getOutput(), $m);
        $seconds = $m[1] ? max(array_map('intval', $m[1])) / 1e6 : 0.0;
        if (! $p->isSuccessful() || $seconds <= 0) {
            throw new InvalidAudio('Berkas audio rusak dan tidak dapat didekode.');
        }

        return $seconds;
    }

    private function run(array $args, int $timeout): Process
    {
        $p = new Process($args, timeout: $timeout);
        try {
            $p->run();
        } catch (ProcessTimedOutException) {
            throw new InvalidAudio('Pemeriksaan berkas melewati batas waktu.');
        }
        if (in_array($p->getExitCode(), [127, 9009], true)) {
            throw new InvalidAudio('FFmpeg belum terpasang di server. Hubungi administrator.');
        }

        return $p;
    }
}
