<?php

namespace App\Services;

use App\Exceptions\InvalidAudio;
use App\Models\UploadSession;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Penampungan sementara. Potongan dikirim berurutan sehingga batas unggah PHP bawaan XAMPP tidak berpengaruh. */
class UploadStore
{
    public function __construct(private Settings $settings, private AudioValidator $validator) {}

    public function start(string $owner, string $name, int $size): UploadSession
    {
        $name = $this->safeName($name);
        if (! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), AudioValidator::EXTENSIONS, true)) {
            throw new InvalidAudio('Format berkas tidak didukung.');
        }
        if ($size < 1) {
            throw new InvalidAudio('Berkas kosong tidak dapat diterima.');
        }
        if ($size > $this->settings->int('upload_max_mb') * 1048576) {
            throw new InvalidAudio('Ukuran berkas melebihi batas '.$this->settings->int('upload_max_mb').' MB.');
        }
        if (UploadSession::where('owner_hash', hash('sha256', $owner))->whereIn('status', ['uploading', 'ready'])->where('expires_at', '>', now())->count() >= $this->settings->int('upload_max_files') * 2) {
            throw new InvalidAudio('Terlalu banyak unggahan yang belum selesai.');
        }

        return UploadSession::create(['owner_hash' => hash('sha256', $owner), 'original_name' => $name, 'size' => $size,
            'chunk_count' => (int) ceil($size / config('afai.chunk_size')), 'expires_at' => now()->addDay()]);
    }

    public function chunk(UploadSession $u, int $index, UploadedFile $part): UploadSession
    {
        if ($u->status !== 'uploading' || $index !== $u->received_chunks) {
            throw new InvalidAudio('Urutan potongan unggahan tidak sesuai. Ulangi unggahan.');
        }
        $expected = $index === $u->chunk_count - 1 ? $u->size - $index * config('afai.chunk_size') : config('afai.chunk_size');
        if ($part->getSize() !== $expected) {
            throw new InvalidAudio('Ukuran potongan unggahan tidak sesuai. Ulangi unggahan.');
        }
        Storage::makeDirectory('uploads');
        $out = fopen($this->path($u), $index === 0 ? 'wb' : 'ab');
        $in = fopen($part->getRealPath(), 'rb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        $u->increment('received_chunks');

        return $u;
    }

    public function finish(UploadSession $u): UploadSession
    {
        if ($u->status !== 'uploading' || $u->received_chunks !== $u->chunk_count) {
            throw new InvalidAudio('Unggahan belum lengkap.');
        }

        return $this->check($u);
    }

    /** Unggahan satu berkas utuh, dipakai REST API dan formulir tanpa JavaScript. */
    public function direct(string $owner, UploadedFile $file): UploadSession
    {
        $u = $this->start($owner, $file->getClientOriginalName(), (int) $file->getSize());
        $file->storeAs('uploads', $u->uuid.'.part');

        return $this->check($u);
    }

    public function find(string $owner, string $uuid): ?UploadSession
    {
        return UploadSession::where(['uuid' => $uuid, 'owner_hash' => hash('sha256', $owner)])->where('expires_at', '>', now())->first();
    }

    public function path(UploadSession $u): string
    {
        return Storage::path('uploads/'.$u->uuid.'.part');
    }

    public function discard(UploadSession $u): void
    {
        Storage::delete('uploads/'.$u->uuid.'.part');
        if ($u->status !== 'used') {
            $u->update(['status' => 'discarded']);
        }
    }

    public function prune(): int
    {
        $old = UploadSession::whereIn('status', ['uploading', 'ready'])->where('expires_at', '<', now())->get();
        $old->each(fn ($u) => $this->discard($u));

        return $old->count();
    }

    private function check(UploadSession $u): UploadSession
    {
        try {
            $u->update(['probe' => $this->validator->validate($this->path($u), $u->original_name), 'status' => 'ready', 'received_chunks' => $u->chunk_count]);
        } catch (InvalidAudio $e) {
            Storage::delete('uploads/'.$u->uuid.'.part');
            $u->update(['status' => 'rejected', 'error' => Str::limit($e->getMessage(), 290)]);
            throw $e;
        }

        return $u;
    }

    private function safeName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', '_', basename(str_replace('\\', '/', $name))) ?: 'audio';

        return mb_strlen($name) > 200 ? mb_substr($name, 0, 190).'.'.pathinfo($name, PATHINFO_EXTENSION) : $name;
    }
}
