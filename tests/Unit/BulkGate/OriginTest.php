<?php

namespace Tests\Unit\BulkGate;

use App\BulkGate\Origin;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class OriginTest extends TestCase
{
    protected function tearDown(): void
    {
        Origin::reset();
        parent::tearDown();
    }

    public function test_outside_any_run_the_console_is_system_and_not_bulk(): void
    {
        $this->assertSame(['origin' => 'system', 'bulk_batch_id' => null], Origin::current());
        $this->assertFalse(Origin::isBulk());
        $this->assertFalse(Origin::isExplicit());
    }

    public function test_run_sets_the_context_and_restores_it_afterwards(): void
    {
        $seen = Origin::run('import', 'batch-1', fn () => Origin::current());

        $this->assertSame(['origin' => 'import', 'bulk_batch_id' => 'batch-1'], $seen);
        $this->assertSame('system', Origin::origin());
        $this->assertNull(Origin::bulkBatchId());
    }

    public function test_runs_nest_and_the_outer_context_comes_back(): void
    {
        Origin::run('bulk_action', 'outer', function () {
            $this->assertTrue(Origin::isBulk());
            Origin::run('user', null, function () {
                $this->assertSame('user', Origin::origin());
                $this->assertFalse(Origin::isBulk());
            });
            $this->assertSame(['origin' => 'bulk_action', 'bulk_batch_id' => 'outer'], Origin::current());
        });
        $this->assertFalse(Origin::isExplicit());
    }

    public function test_the_context_is_restored_when_the_callback_throws(): void
    {
        try {
            Origin::run('sheet_sync', 'b', fn () => throw new RuntimeException('boom'));
            $this->fail('expected the exception to pass through');
        } catch (RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }
        $this->assertFalse(Origin::isExplicit());
    }

    public function test_run_batch_makes_a_fresh_uuid_and_passes_it_in(): void
    {
        [$given, $current] = Origin::runBatch('telecaller_sync', fn ($id) => [$id, Origin::bulkBatchId()]);

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $given);
        $this->assertSame($given, $current);
        $this->assertNotSame($given, Origin::runBatch('import', fn ($id) => $id));
    }

    public function test_run_returns_the_callback_result(): void
    {
        $this->assertSame(42, Origin::run('api', null, fn () => 42));
    }

    public function test_unknown_origins_and_bad_batch_ids_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Origin::push('webhook');
    }

    public function test_an_empty_or_too_long_batch_id_is_refused(): void
    {
        foreach (['', str_repeat('x', 37)] as $bad) {
            try {
                Origin::push('import', $bad);
                $this->fail('accepted a bad batch id');
            } catch (InvalidArgumentException $e) {
                $this->assertFalse(Origin::isExplicit());
            }
        }
    }

    public function test_the_origin_lists_match_the_change_events_enum(): void
    {
        // walite_sync is added to the change_events.origin enum by 2026_12_03_100000_add_walite_catchup.
        $this->assertSame(['user', 'api', 'mcp', 'import', 'telecaller_sync', 'sheet_sync', 'bulk_action', 'system', 'walite_sync'], Origin::ALL);
        $this->assertSame([], array_diff(Origin::BULK_ORIGINS, Origin::ALL));
    }
}
