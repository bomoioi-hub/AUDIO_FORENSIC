<?php

namespace App\Services;

use App\Exceptions\AiServiceError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Klien layanan Python. Hanya mengirim identifier, tidak pernah path. */
class AiClient
{
    public function health(): array
    {
        return $this->call('get', '/health', [], 5);
    }

    public function info(): array
    {
        return $this->call('get', '/system-info', [], 10);
    }

    public function models(): array
    {
        return $this->call('get', '/models', [], 10);
    }

    public function metadata(string $evidence, string $file): array
    {
        return $this->call('post', '/audio/metadata', ['evidence_uuid' => $evidence, 'file_name' => $file], 130);
    }

    public function submit(string $endpoint, string $evidence, string $file, array $options = []): string
    {
        return $this->call('post', "/audio/$endpoint", ['evidence_uuid' => $evidence, 'file_name' => $file] + $options, 30)['job_id'];
    }

    public function job(string $id): array
    {
        return $this->call('get', "/jobs/$id", [], 60);
    }

    public function cancel(string $id): void
    {
        $this->call('post', "/jobs/$id/cancel", [], 10);
    }

    private function call(string $method, string $path, array $body, int $timeout): array
    {
        $url = rtrim(config('afai.service_url'), '/');
        if (! in_array(parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost', '[::1]'], true)) {
            throw new AiServiceError('Alamat layanan AI harus localhost.', 'invalid_url', false);
        }
        try {
            $req = Http::withHeaders(['X-Internal-Token' => config('afai.service_token')])->withOptions(['proxy' => ''])->acceptJson()->timeout($timeout)->connectTimeout(3);
            $r = $method === 'get' ? $req->get($url.$path) : $req->post($url.$path, $body ?: (object) []);
        } catch (ConnectionException) {
            throw new AiServiceError('Layanan AI tidak dapat dihubungi. Pastikan start-ai.bat sedang berjalan.');
        }
        if ($r->failed()) {
            throw new AiServiceError($r->json('error.message') ?? 'Layanan AI mengembalikan kesalahan.', $r->json('error.code') ?? 'http_'.$r->status(), $r->status() >= 500 || $r->status() === 404);
        }

        return $r->json() ?? [];
    }
}
