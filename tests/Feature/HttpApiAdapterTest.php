<?php

namespace Tests\Feature;

use App\Services\Apis\HttpApiAdapter;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HttpApiAdapterTest extends TestCase
{
    private function adapter(): HttpApiAdapter
    {
        return new HttpApiAdapter('https://api.example.com', '/products', 'sku', 'secret-token');
    }

    public function test_list_reads_records_keyed_by_the_key_field_and_normalises_values(): void
    {
        Http::fake([
            'https://api.example.com/products' => Http::response(['data' => [
                ['sku' => 'A-1', 'name' => 'Mouse', 'price' => 240],
                ['sku' => 'A-2', 'name' => 'Hub', 'price' => 980],
            ]]),
        ]);

        $all = $this->adapter()->all();

        $this->assertEquals(['A-1', 'A-2'], array_keys($all));
        $this->assertSame('240', $all['A-1']['price'], 'numbers normalise to strings');

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer secret-token')
            && $request->method() === 'GET');
    }

    public function test_list_accepts_a_bare_json_array(): void
    {
        Http::fake(['*' => Http::response([['sku' => 'A-1', 'name' => 'Mouse']])]);

        $this->assertEquals(['A-1'], array_keys($this->adapter()->all()));
    }

    public function test_create_update_and_delete_hit_the_rest_endpoints(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $adapter = $this->adapter();

        $adapter->create(['sku' => 'A-9', 'name' => 'Stand']);
        $adapter->update('A-9', ['sku' => 'A-9', 'name' => 'Stand Pro']);
        $adapter->delete('A-9');

        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://api.example.com/products' && $r['name'] === 'Stand');
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r->url() === 'https://api.example.com/products/A-9' && $r['name'] === 'Stand Pro');
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && $r->url() === 'https://api.example.com/products/A-9');
    }

    public function test_a_failed_response_throws_a_clear_error(): void
    {
        Http::fake(['*' => Http::response('Server error', 500)]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('500');

        $this->adapter()->all();
    }
}
