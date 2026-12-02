<?php

namespace Tests\Unit\BulkGate;

use App\BulkGate\Burst;
use App\BulkGate\Origin;
use Tests\TestCase;

/** The burst guard and runs that turn into a bulk batch (App\BulkGate\Burst). */
class BurstTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Origin::reset();
        Burst::reset();
        config(['bulkgate.burst.max_per_min' => 60, 'cache.default' => 'array']);
    }

    protected function tearDown(): void
    {
        Origin::reset();
        Burst::reset();
        parent::tearDown();
    }

    public function test_a_flood_of_one_non_live_type_goes_to_the_bulk_lane_after_60_a_minute(): void
    {
        $batches = [];
        for ($i = 1; $i <= 100; $i++) {
            $batches[] = Burst::contextFor(7, 'lead.updated')['bulk_batch_id'];
        }

        $this->assertSame(array_fill(0, 60, null), array_slice($batches, 0, 60), 'the first 60 stay as they are');
        $rest = array_unique(array_slice($batches, 60));
        $this->assertCount(1, $rest, 'the rest share one rolling batch');
        $this->assertStringStartsWith('burst:7:', $rest[0]);
        $this->assertLessThanOrEqual(36, strlen($rest[0]), 'fits change_events.bulk_batch_id');
    }

    public function test_the_guard_counts_per_company_and_type(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            Burst::contextFor(7, 'lead.updated');
        }
        $this->assertNull(Burst::contextFor(8, 'lead.updated')['bulk_batch_id'], 'another company');
        $this->assertNull(Burst::contextFor(7, 'note.created')['bulk_batch_id'], 'another type');
        $this->assertNotNull(Burst::contextFor(7, 'lead.updated')['bulk_batch_id']);
    }

    public function test_live_conversation_events_are_never_put_in_bulk_by_the_guard(): void
    {
        foreach (['walite.message.received', 'sms.received', 'lead.created'] as $event) {
            for ($i = 1; $i <= 200; $i++) {
                $ctx = Burst::contextFor(7, $event);
            }
            $this->assertNull($ctx['bulk_batch_id'], $event);
        }
    }

    public function test_an_explicit_bulk_context_is_kept(): void
    {
        $ctx = Origin::run(Origin::IMPORT, 'import-1', fn () => Burst::contextFor(7, 'lead.updated'));

        $this->assertSame(['origin' => 'import', 'bulk_batch_id' => 'import-1'], $ctx);
    }

    public function test_a_run_turns_into_one_bulk_batch_after_its_limit(): void
    {
        $batches = Burst::within(20, Origin::SYSTEM, function () {
            $out = [];
            for ($i = 1; $i <= 30; $i++) {
                $out[] = Burst::contextFor(7, 'walite.message.received')['bulk_batch_id'];   // even live events: the run is bulk
            }

            return $out;
        });

        $this->assertSame(array_fill(0, 20, null), array_slice($batches, 0, 20));
        $this->assertCount(1, array_unique(array_slice($batches, 20)));
        $this->assertNotNull($batches[20]);
        $this->assertFalse(Origin::isExplicit(), 'the batch ends with the run');
    }

    public function test_a_small_run_stays_as_it_is(): void
    {
        $batches = Burst::within(20, Origin::SYSTEM, fn () => array_map(fn () => Burst::contextFor(7, 'note.created')['bulk_batch_id'], range(1, 20)));

        $this->assertSame(array_fill(0, 20, null), $batches);
    }

    public function test_the_guard_can_be_switched_off(): void
    {
        config(['bulkgate.burst.max_per_min' => 0]);
        for ($i = 1; $i <= 100; $i++) {
            $ctx = Burst::contextFor(7, 'lead.updated');
        }
        $this->assertNull($ctx['bulk_batch_id']);
    }
}
