<?php

namespace App\Services\Apis;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Real HTTP client for a REST resource. Config keys (SyncProfile::api_config):
 *   base_url   - e.g. "https://example.com" (no trailing slash)
 *   path       - resource path, e.g. "/api/products"
 *   key_field  - JSON field holding the record key
 *   token      - optional Bearer token
 *
 * Expected contract: GET {base}{path} returns a JSON array (or {"data": [...]});
 * POST creates; PUT {path}/{key} updates; DELETE {path}/{key} deletes.
 */
class HttpApiAdapter implements ApiAdapter
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $path,
        private readonly string $keyField,
        private readonly ?string $token = null,
    ) {
    }

    public function all(): array
    {
        $payload = $this->request('get', $this->path);
        $list = $payload['data'] ?? $payload;

        if (! is_array($list)) {
            throw new RuntimeException('The API did not return a record list.');
        }

        $records = [];
        foreach ($list as $item) {
            if (! is_array($item)) {
                continue;
            }
            $key = trim((string) ($item[$this->keyField] ?? ''));
            if ($key === '') {
                continue;
            }
            $records[$key] = $this->stringValues($item);
        }

        return $records;
    }

    public function create(array $record): void
    {
        $this->request('post', $this->path, $record);
    }

    public function update(string $key, array $record): void
    {
        $this->request('put', $this->path.'/'.rawurlencode($key), $record);
    }

    public function delete(string $key): void
    {
        $this->request('delete', $this->path.'/'.rawurlencode($key));
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        $pending = Http::timeout(30)->acceptJson();
        if ($this->token) {
            $pending = $pending->withToken($this->token);
        }

        $response = $pending->send(strtoupper($method), $this->baseUrl.$path, [
            'json' => $body,
        ]);

        if ($response->failed()) {
            throw new RuntimeException("API request {$method} {$path} failed with status {$response->status()}.");
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function stringValues(array $data): array
    {
        return collect($data)->map(fn ($v) => is_scalar($v) || $v === null ? trim((string) $v) : json_encode($v))->all();
    }
}
