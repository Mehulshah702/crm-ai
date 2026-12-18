<?php

namespace Tests\Unit;

use App\Support\WebsiteEventCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * The catalogue is the whole website-events feature, so its invariants are
 * worth pinning: a bad entry breaks every connected website's screen, not one.
 */
class WebsiteEventCatalogueTest extends TestCase
{
    public function test_keys_are_unique(): void
    {
        $keys = WebsiteEventCatalogue::keys();

        $this->assertSame($keys, array_values(array_unique($keys)));
    }

    public function test_every_entry_has_the_fields_the_integration_screen_needs(): void
    {
        foreach (WebsiteEventCatalogue::all() as $event) {
            foreach (['key', 'label', 'when', 'stage', 'setback', 'fields'] as $field) {
                $this->assertArrayHasKey($field, $event, "{$event['key']} is missing \"{$field}\"");
            }

            // WebsiteIntegration::syncEventsWithCatalogue() hands this to a
            // string-typed function, so null would be a fatal error there.
            $this->assertIsString($event['stage'], "{$event['key']} stage must be a string (use '' for none)");
        }
    }

    public function test_exactly_one_event_ends_the_journey(): void
    {
        $enders = array_filter(WebsiteEventCatalogue::all(), fn ($e) => $e['cycle_end'] ?? false);

        $this->assertCount(1, $enders);
        $this->assertSame('order.delivered', WebsiteEventCatalogue::cycleEndKey());
    }

    public function test_the_delivered_event_is_repeatable_so_daily_deliveries_all_send(): void
    {
        $this->assertTrue(WebsiteEventCatalogue::isRepeatable('order.delivered'));
    }

    public function test_the_message_trigger_events_are_repeatable(): void
    {
        foreach (['wallet.low', 'wallet.topped_up', 'request.approved', 'request.rejected', 'menu.published', 'promo.broadcast'] as $key) {
            $this->assertTrue(WebsiteEventCatalogue::isRepeatable($key), "{$key} must be repeatable");
        }
    }

    public function test_the_lifecycle_stage_events_exist_in_board_order(): void
    {
        $this->assertSame([
            'stage.new_inquiry', 'stage.registration_pending', 'stage.setting_up', 'stage.tiffin_scheduled',
            'stage.delivered', 'stage.delivery_problem', 'stage.payment_due', 'stage.awaiting_confirmation',
            'stage.payment_received', 'stage.payment_overdue', 'stage.needs_attention', 'stage.paused',
            'stage.at_risk', 'stage.closed_lost',
        ], WebsiteEventCatalogue::stageKeys());
    }

    public function test_every_lifecycle_stage_event_is_repeatable_and_never_a_setback_or_the_end_of_a_journey(): void
    {
        foreach (WebsiteEventCatalogue::stageKeys() as $key) {
            $event = WebsiteEventCatalogue::find($key);

            // Repeatable: states where the customer IS, so it must always move the lead, in either direction.
            // It is also what keeps a customer who is delivered every day from being given a fresh lead.
            $this->assertTrue(WebsiteEventCatalogue::isRepeatable($key), "{$key} must be repeatable");
            $this->assertFalse(WebsiteEventCatalogue::isSetback($key), "{$key} must not be a setback");
            $this->assertFalse($event['cycle_end'] ?? false, "{$key} must not end a journey");
        }
    }

    public function test_only_the_stage_events_are_held_after_a_hand_move(): void
    {
        foreach (WebsiteEventCatalogue::stageKeys() as $key) {
            $this->assertSame(7, WebsiteEventCatalogue::holdDays($key), "{$key} waits a week after a hand move");
        }

        // Nothing that existed before is held: their behaviour is exactly what it was.
        foreach (array_diff(WebsiteEventCatalogue::keys(), WebsiteEventCatalogue::stageKeys()) as $key) {
            $this->assertSame(0, WebsiteEventCatalogue::holdDays($key), "{$key} must not be held");
        }

        $this->assertSame(0, WebsiteEventCatalogue::holdDays('nope.nothing'));
    }

    public function test_lifecycle_stage_hints_are_unique_and_clash_with_no_other_event(): void
    {
        $hints = [];

        foreach (WebsiteEventCatalogue::all() as $event) {
            $hint = preg_replace('/[^a-z0-9]+/', '', strtolower($event['stage']));

            if ($hint === '') {
                continue;
            }

            $hints[$hint][] = $event['key'];
        }

        // syncEventsWithCatalogue() pre-selects a stage by this normalised name, so two events sharing one
        // would both land on the same stage of a website that has it.
        foreach ($hints as $hint => $keys) {
            $this->assertCount(1, $keys, "Events ".implode(', ', $keys)." share the stage hint \"{$hint}\"");
        }
    }

    public function test_journey_events_stay_non_repeatable(): void
    {
        // Their forward-only protection is what stops a late webhook undoing
        // progress, so they must never pick up the repeatable behaviour.
        foreach (['user.registered', 'product.viewed', 'cart.updated', 'checkout.started', 'order.placed', 'order.shipped', 'payment.failed', 'customer.unsubscribed'] as $key) {
            $this->assertFalse(WebsiteEventCatalogue::isRepeatable($key), "{$key} must not be repeatable");
        }
    }

    public function test_the_profile_event_never_moves_a_lead(): void
    {
        $event = WebsiteEventCatalogue::find('customer.updated');

        $this->assertNotNull($event);
        $this->assertSame('', $event['stage'], 'customer.updated must not be pre-mapped to a stage');
        $this->assertFalse(WebsiteEventCatalogue::isRepeatable('customer.updated'));
    }

    public function test_unknown_events_are_not_repeatable(): void
    {
        $this->assertFalse(WebsiteEventCatalogue::isRepeatable('nope.nothing'));
    }

    public function test_every_sample_body_carries_a_phone_or_email_so_it_is_not_dropped(): void
    {
        foreach (WebsiteEventCatalogue::keys() as $key) {
            $data = WebsiteEventCatalogue::sampleBody($key)['data'];

            $this->assertTrue(isset($data['phone']) || isset($data['email']), "{$key} sample has no phone or email");
        }
    }
}
