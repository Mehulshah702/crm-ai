<?php

namespace App\Support;

/**
 * The list of events a website may send.
 *
 * This array is the whole feature. To support a new event later, add one entry
 * here — nothing else in the codebase needs to change. Existing websites pick
 * it up on their next visit to the integration screen, where it appears
 * unmapped until an admin points it at a stage.
 *
 * Every entry is something an ecommerce site can genuinely detect and report
 * at the moment it happens, which is why there is no scheduled sweep or
 * timer anywhere in this module: the website already knows when a cart went
 * cold, so it tells us rather than us guessing.
 *
 *   key     the exact string the website puts in "event"
 *   label   what an admin reads on screen
 *   when    the moment the website should fire it, written for whoever (or
 *           whatever) implements the website side
 *   stage   name of the pipeline stage this normally maps to; used only to
 *           pre-select the dropdown when a website is first created
 *   setback true when the event may legitimately pull a lead back to an
 *           earlier stage (a failure or a drop-off). Everything else is
 *           forward-only, so a webhook that arrives late cannot undo a later
 *           one — the single piece of ordering protection in the module, and
 *           deliberately not an admin-facing switch.
 *   cycle_end
 *           true on the one event that ends a shopper's journey. Reaching its
 *           stage closes the lead's run: browsing again does not drag that
 *           lead back to the top of the funnel, it starts a fresh lead for the
 *           next order. Exactly one event carries this.
 *   fields  extra data keys worth sending, used to build the copy-paste
 *           snippet shown next to the event
 */
class WebsiteEventCatalogue
{
    public static function all(): array
    {
        return [
            [
                'key'     => 'user.registered',
                'label'   => 'Account created',
                'when'    => 'A new account finishes signing up.',
                'stage'   => 'Account Created / Welcome',
                'setback' => false,
                'fields'  => [],
            ],
            [
                'key'     => 'product.viewed',
                'label'   => 'Viewed a product',
                'when'    => 'A signed-in shopper opens a product detail page. Fires on every refresh, so the event_id must collapse repeats — see the event_id rule.',
                'stage'   => 'Product Viewed / Browse Abandonment',
                'setback' => false,
                'fields'  => ['product_id' => 'SKU-551', 'product_name' => 'Solar Pump 3HP'],
            ],
            [
                'key'     => 'cart.updated',
                'label'   => 'Added to cart',
                'when'    => 'An item is added to the cart.',
                'stage'   => 'Added to Cart (Abandoned Cart Recovery)',
                'setback' => false,
                'fields'  => ['value' => 4599],
            ],
            [
                'key'     => 'checkout.started',
                'label'   => 'Checkout started',
                'when'    => 'The shopper reaches the checkout or payment page.',
                'stage'   => 'Checkout Initiated (Checkout Abandoned)',
                'setback' => false,
                'fields'  => ['value' => 4599],
            ],
            [
                'key'     => 'order.placed',
                'label'   => 'Order placed',
                'when'    => 'An order is successfully created and payment is confirmed.',
                'stage'   => 'Order Confirmed / Order Placed',
                'setback' => false,
                'fields'  => ['order_id' => 'ORD-10025', 'value' => 7250],
            ],
            [
                'key'     => 'order.processing',
                'label'   => 'Order being prepared',
                'when'    => 'The order status changes to processing or being prepared.',
                'stage'   => 'Order Processing',
                'setback' => false,
                'fields'  => ['order_id' => 'ORD-10025'],
            ],
            [
                'key'     => 'order.shipped',
                'label'   => 'Dispatched / shipped',
                'when'    => 'The order is dispatched and a tracking id exists.',
                'stage'   => 'Order Dispatched / Shipped',
                'setback' => false,
                'fields'  => ['order_id' => 'ORD-10025', 'tracking_id' => 'TRK-99812'],
            ],
            [
                'key'     => 'order.out_for_delivery',
                'label'   => 'Out for delivery',
                'when'    => 'The courier marks the shipment out for delivery.',
                'stage'   => 'Out for Delivery',
                'setback' => false,
                'fields'  => ['order_id' => 'ORD-10025'],
            ],
            [
                'key'        => 'order.delivered',
                'label'      => 'Delivered',
                'when'       => 'Delivery is confirmed.',
                'stage'      => 'Order Delivered',
                'setback'    => false,
                'cycle_end'  => true,
                // A subscription customer is delivered every day. Without this
                // the second delivery finds the lead already in the Delivered
                // stage and sends nothing. See isRepeatable().
                'repeatable' => true,
                'fields'     => ['order_id' => 'ORD-10025'],
            ],
            [
                'key'     => 'review.requested',
                'label'   => 'Feedback / review requested',
                'when'    => 'The website asks the shopper for a review or feedback on a delivered order.',
                'stage'   => 'Feedback & Review Request',
                'setback' => false,
                'fields'  => ['order_id' => 'ORD-10025'],
            ],
            [
                'key'     => 'order.reordered',
                'label'   => 'Reorder / repeat purchase',
                'when'    => 'An existing customer places another order after a previous one was delivered.',
                'stage'   => 'Reorder / Repeat Purchase',
                'setback' => false,
                'fields'  => ['order_id' => 'ORD-10093', 'value' => 7250],
            ],
            [
                'key'     => 'cart.abandoned',
                'label'   => 'Cart abandoned',
                'when'    => 'From a scheduled job: a cart has sat untouched past your abandonment window and no order followed.',
                'stage'   => 'Cart Abandoned (Recovery Failed)',
                'setback' => true,
                'fields'  => ['value' => 4599],
            ],
            [
                'key'     => 'checkout.abandoned',
                'label'   => 'Checkout abandoned',
                'when'    => 'From a scheduled job: checkout was started but no order followed within your window.',
                'stage'   => 'Checkout Abandoned (Recovery Failed)',
                'setback' => true,
                'fields'  => ['value' => 4599],
            ],
            [
                'key'     => 'payment.failed',
                'label'   => 'Payment failed',
                'when'    => 'A payment attempt is declined or errors out.',
                'stage'   => 'Payment Failed',
                'setback' => true,
                'fields'  => ['order_id' => 'ORD-10025', 'reason' => 'card_declined'],
            ],
            [
                'key'     => 'customer.inactive',
                'label'   => 'Gone quiet / win-back',
                'when'    => 'From a scheduled job: a customer has not visited or ordered for your inactivity window.',
                'stage'   => 'Inactive Customer / Win-Back Retarget',
                'setback' => true,
                'fields'  => [],
            ],
            [
                'key'     => 'customer.unsubscribed',
                'label'   => 'Unsubscribed / opted out',
                'when'    => 'The shopper opts out of marketing email or SMS.',
                'stage'   => 'Unsubscribed / Opted Out',
                'setback' => true,
                'fields'  => [],
            ],

            // ---- Subscription / recurring-service events -----------------------
            //
            // A tiffin (or any subscription) customer hears from the business
            // again and again, so these events do not describe one journey. They
            // are "send this message now" triggers: each is repeatable, so it
            // moves the lead into its stage from anywhere and runs that stage's
            // WhatsApp / email / SMS rules every time, even when the lead is
            // already there or has only just been created.

            [
                'key'     => 'customer.updated',
                'label'   => 'Customer details updated',
                'when'    => "A customer's profile or subscription changes: name, phone, address, plan, status or wallet balance. Only records the details on the contact. Leave it unmapped: it never moves a lead and never sends a message.",
                'stage'   => '',
                'setback' => false,
                'fields'  => ['plan' => 'Veg Lunch', 'service_type' => 'delivery', 'wallet_balance' => 42.5],
            ],
            [
                'key'        => 'wallet.low',
                'label'      => 'Wallet balance low',
                'when'       => "A customer's prepaid wallet falls below the low-balance threshold.",
                'stage'      => 'Wallet Low',
                'setback'    => false,
                'repeatable' => true,
                'fields'     => ['wallet_balance' => 4.5],
            ],
            [
                'key'        => 'wallet.topped_up',
                'label'      => 'Wallet top-up confirmed',
                'when'       => 'A wallet top-up is approved and the money is credited.',
                'stage'      => 'Wallet Topped Up',
                'setback'    => false,
                'repeatable' => true,
                'fields'     => ['amount' => 100, 'wallet_balance' => 142.5],
            ],
            [
                'key'        => 'request.approved',
                'label'      => 'Request approved',
                'when'       => 'A request the customer made (new plan, schedule change, registration) is approved.',
                'stage'      => 'Request Approved',
                'setback'    => false,
                'repeatable' => true,
                'fields'     => ['request_type' => 'schedule_change'],
            ],
            [
                'key'        => 'request.rejected',
                'label'      => 'Request declined',
                'when'       => 'A request the customer made (new plan, schedule change, registration) is declined.',
                'stage'      => 'Request Declined',
                'setback'    => false,
                'repeatable' => true,
                'fields'     => ['request_type' => 'schedule_change', 'reason' => 'Outside delivery area'],
            ],
            [
                'key'        => 'menu.published',
                'label'      => 'Weekly menu published',
                'when'       => "The week's menu is published or changes and customers should hear about it.",
                'stage'      => 'Weekly Menu Update',
                'setback'    => false,
                'repeatable' => true,
                'fields'     => ['week_start' => '2026-12-21'],
            ],
            [
                'key'        => 'promo.broadcast',
                'label'      => 'Promotional message',
                'when'       => 'An approved promotion or announcement is sent to an opted-in customer. The website checks consent before it fires this.',
                'stage'      => 'Promotion',
                'setback'    => false,
                'repeatable' => true,
                'fields'     => ['campaign' => 'Diwali special'],
            ],
        ];
    }

    /** @return array<int, string> */
    public static function keys(): array
    {
        return array_column(self::all(), 'key');
    }

    public static function find(string $key): ?array
    {
        foreach (self::all() as $event) {
            if ($event['key'] === $key) {
                return $event;
            }
        }

        return null;
    }

    public static function label(string $key): string
    {
        return self::find($key)['label'] ?? $key;
    }

    public static function when(string $key): string
    {
        return self::find($key)['when'] ?? '';
    }

    /** Whether this event is allowed to move a lead to an earlier stage. */
    public static function isSetback(string $key): bool
    {
        return (bool) (self::find($key)['setback'] ?? false);
    }

    /**
     * Whether this event is a "do it again" trigger rather than one step of a
     * journey. A repeatable event always puts the lead into its stage, from
     * wherever it is and in either direction, and always runs that stage's
     * rules, including when the lead is already there or was just created.
     * The forward-only, journey-complete and hand-moved protections do not
     * apply to it: they exist to stop a late webhook undoing progress, and a
     * repeatable event is not progress.
     */
    public static function isRepeatable(string $key): bool
    {
        return (bool) (self::find($key)['repeatable'] ?? false);
    }

    /**
     * The event that closes a journey. Its stage is the finish line: once a
     * lead is there, the shopper's next browse starts a new lead instead of
     * reopening the delivered one.
     */
    public static function cycleEndKey(): ?string
    {
        foreach (self::all() as $event) {
            if ($event['cycle_end'] ?? false) {
                return $event['key'];
            }
        }

        return null;
    }

    /**
     * The JSON body a website sends for this event, ready to copy. Name, phone
     * and email are on every event: without a phone or an email the CRM has no
     * way to recognise the shopper or contact them, so the event is dropped.
     */
    public static function sampleBody(string $key): array
    {
        $event = self::find($key);

        return [
            'event'       => $key,
            'event_id'    => 'evt_0001',
            'customer_id' => '1042',
            'data' => array_merge([
                'name'  => 'Anshu Patel',
                'phone' => '+919876543210',
                'email' => 'anshu@example.com',
            ], $event['fields'] ?? []),
        ];
    }
}
