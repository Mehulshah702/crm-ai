<?php

namespace Tests\Unit;

use App\Services\WhatsappApiService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The template sync deletes every local template missing from fetchTemplates(),
 * so the fetch must return every page or nothing at all.
 */
class WhatsappTemplateFetchTest extends TestCase
{
    private function rows(int $from, int $count): array
    {
        return array_map(fn ($i) => ['name' => "tpl_{$i}"], range($from, $from + $count - 1));
    }

    private function page(Request $request): int
    {
        parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

        return (int) ($query['page_num'] ?? 0);
    }

    public function test_it_walks_every_page_until_a_short_one(): void
    {
        Http::preventStrayRequests();
        Http::fake(fn (Request $r) => Http::response(['data' => match ($this->page($r)) {
            1       => $this->rows(1, 25),
            2       => $this->rows(26, 3),
            default => [],
        }]));

        $rows = (new WhatsappApiService('key', '919999999999'))->fetchTemplates();

        $this->assertCount(28, $rows);
        $this->assertSame('tpl_28', $rows[27]['name']);
        Http::assertSentCount(2);
    }

    public function test_a_full_last_page_costs_one_empty_request(): void
    {
        Http::fake(fn (Request $r) => Http::response(['data' => $this->page($r) === 1 ? $this->rows(1, 25) : []]));

        $this->assertCount(25, (new WhatsappApiService('key', '919999999999'))->fetchTemplates());
        Http::assertSentCount(2);
    }

    public function test_an_endpoint_ignoring_page_num_does_not_loop(): void
    {
        Http::fake(fn () => Http::response(['data' => $this->rows(1, 25)]));

        $this->assertCount(25, (new WhatsappApiService('key', '919999999999'))->fetchTemplates());
        Http::assertSentCount(2);
    }

    public function test_a_failed_later_page_returns_nothing_rather_than_a_partial_list(): void
    {
        Http::fake(fn (Request $r) => $this->page($r) === 1
            ? Http::response(['data' => $this->rows(1, 25)])
            : Http::response('upstream error', 500));

        $this->assertNull((new WhatsappApiService('key', '919999999999'))->fetchTemplates());
    }
}
