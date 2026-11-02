<?php

namespace App\Models;

use App\Support\WebsiteEventCatalogue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class WebsiteIntegration extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'admin_id',
        'created_by',
        'name',
        'webhook_token',
        'webhook_secret',
        'pipeline_id',
        'source_id',
        'default_assignee_id',
        'is_active',
        'last_event_at',
    ];

    protected $casts = [
        'is_active'     => 'boolean',
        'last_event_at' => 'datetime',
    ];

    public function events()
    {
        return $this->hasMany(WebsiteEvent::class);
    }

    public function logs()
    {
        return $this->hasMany(WebsiteEventLog::class)->latest('id');
    }

    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class);
    }

    public function source()
    {
        return $this->belongsTo(Source::class);
    }

    public function defaultAssignee()
    {
        return $this->belongsTo(User::class, 'default_assignee_id');
    }

    public static function generateToken(): string
    {
        return Str::random(40);
    }

    public static function generateSecret(): string
    {
        return 'whsec_' . Str::random(32);
    }

    /** Where the website posts events. */
    public function webhookUrl(): string
    {
        return url('/api/v1/website-events/' . $this->webhook_token);
    }

    /** Zero-side-effect endpoint a developer calls to confirm the wiring. */
    public function pingUrl(): string
    {
        return $this->webhookUrl() . '/ping';
    }

    public function hasEverReceived(): bool
    {
        return $this->last_event_at !== null;
    }

    // ------------------------------------------------------------------- brief

    /**
     * A self-contained brief for whoever builds the website side — increasingly
     * an AI assistant working inside the shop's own codebase.
     *
     * Split into three parts so the screen can let an admin tick only the
     * events they are ready to implement and rebuild the text instantly. A
     * shop rarely wires up all sixteen at once; handing a developer the full
     * list when only two are wanted is how the useful two get lost.
     *
     * @param array<int, string>|null $only event keys to include, null for all
     */
    public function aiBrief(?array $only = null): string
    {
        $blocks = $this->briefEventBlocks();

        if ($only !== null) {
            $blocks = array_intersect_key($blocks, array_flip($only));
        }

        $body = $blocks === []
            ? '  (none selected yet)'
            : implode("\n", $blocks);

        return $this->briefIntro() . "\n" . $body . "\n" . $this->briefOutro();
    }

    /** Everything above the event list. */
    public function briefIntro(): string
    {
        $lines = [];

        $lines[] = 'You are adding SetuCRM tracking to the website "' . $this->name . '".';
        $lines[] = '';
        $lines[] = 'GOAL';
        $lines[] = 'Send one HTTP POST at each of the moments listed below. That is the entire job.';
        $lines[] = 'SetuCRM creates the shopper\'s sales lead, moves it along, and runs whatever follow-up the';
        $lines[] = 'sales team has configured. None of that logic belongs on the website.';
        $lines[] = '';
        $lines[] = 'WHAT YOU DO NOT NEED TO BUILD — SetuCRM already handles all of this';
        $lines[] = '  * No queue, no worker, no cron job. Call the endpoint directly at the moment it happens.';
        $lines[] = '  * No retry logic. If a call fails or times out, drop it and move on. SetuCRM retries its';
        $lines[] = '    own processing, and the next event for that shopper brings the lead up to date anyway.';
        $lines[] = '  * No duplicate checking. Sending the same event twice is harmless.';
        $lines[] = '  * No ordering logic. An event that arrives late cannot drag a lead backwards, and a shopper';
        $lines[] = '    who browses again after filling a cart stays where they got to. Send what happened, in';
        $lines[] = '    whatever order it happens; SetuCRM decides how far the lead moves.';
        $lines[] = '  * No error handling beyond ignoring the response. Nothing SetuCRM returns should ever';
        $lines[] = '    be shown to a shopper or stop a checkout.';
        $lines[] = '';
        $lines[] = 'ENDPOINT';
        $lines[] = '  POST ' . $this->webhookUrl();
        $lines[] = '  Header: Content-Type: application/json';
        $lines[] = '  Header: X-Webhook-Secret: ' . $this->webhook_secret;
        $lines[] = '';
        $lines[] = 'STEP 1 — VERIFY THE CONNECTION BEFORE WRITING ANY CODE';
        $lines[] = '  curl -i "' . $this->pingUrl() . '" \\';
        $lines[] = '    -H "X-Webhook-Secret: ' . $this->webhook_secret . '"';
        $lines[] = '  A 200 means the URL and secret are correct. It writes nothing. Do not continue on 401/404.';
        $lines[] = '';
        $lines[] = 'HOW TO CALL IT — fire and forget, never block the shopper';
        $lines[] = '  WordPress / WooCommerce (non-blocking, needs no queue):';
        $lines[] = '    wp_remote_post($url, [';
        $lines[] = '      "blocking" => false,   // returns immediately, ignores the response';
        $lines[] = '      "timeout"  => 2,';
        $lines[] = '      "headers"  => ["Content-Type" => "application/json", "X-Webhook-Secret" => $secret],';
        $lines[] = '      "body"     => wp_json_encode($payload),';
        $lines[] = '    ]);';
        $lines[] = '';
        $lines[] = '  Laravel:';
        $lines[] = '    dispatch(fn () => Http::timeout(3)';
        $lines[] = '      ->withHeaders(["X-Webhook-Secret" => $secret])';
        $lines[] = '      ->post($url, $payload))->afterResponse();';
        $lines[] = '';
        $lines[] = '  Plain PHP: curl with CURLOPT_TIMEOUT => 3, wrapped in try/catch, result discarded.';
        $lines[] = '';
        $lines[] = 'REQUEST BODY';
        $lines[] = '  {';
        $lines[] = '    "event":       "<one of the event names below>",';
        $lines[] = '    "event_id":    "<optional but recommended, see rule 2>",';
        $lines[] = '    "customer_id": "<optional: the website\'s own user id, for tracing>",';
        $lines[] = '    "data": {';
        $lines[] = '      "name":  "Anshu Patel",';
        $lines[] = '      "phone": "+919876543210",';
        $lines[] = '      "email": "anshu@example.com",';
        $lines[] = '      "value": 4599';
        $lines[] = '    }';
        $lines[] = '  }';
        $lines[] = '';
        $lines[] = 'EVENTS TO IMPLEMENT — send the exact name on the left, at the moment described';

        return implode("\n", $lines);
    }

    /**
     * One text block per mapped event, keyed by event name so the screen can
     * include or drop each one.
     *
     * @return array<string, string>
     */
    public function briefEventBlocks(): array
    {
        $blocks = [];

        foreach ($this->events->filter(fn ($event) => $event->stage_id) as $event) {
            $extra = $event->extraFieldList();

            $blocks[$event->event] = '  - ' . $event->event . "\n"
                . '      ' . $event->whenToFire() . "\n"
                . '      Extra data fields worth sending: ' . ($extra ?: 'none beyond the standard ones');
        }

        return $blocks;
    }

    /** Everything below the event list. */
    public function briefOutro(): string
    {
        $lines = [];

        $lines[] = '';
        $lines[] = 'RULES — the only four that matter';
        $lines[] = '  1. Every call must include data.phone or data.email. Prefer the phone. Without one of the';
        $lines[] = '     two the event is discarded, because the CRM cannot recognise or contact the person.';
        $lines[] = '  2. event_id is optional, and must be unique per occurrence if you send it. Retries of the';
        $lines[] = '     same event must reuse the same id — that is what makes retrying free. Derive it';
        $lines[] = '     rather than storing it, for example:';
        $lines[] = '       order.placed    -> "order_placed_" . $order->id';
        $lines[] = '       cart.updated    -> "cart_" . $cart->id . "_" . $cart->updated_at->timestamp';
        $lines[] = '       product.viewed  -> "view_" . $userId . "_" . $productId . "_" . date("Y-m-d")';
        $lines[] = '     The product.viewed pattern matters most: that page reloads constantly, and a';
        $lines[] = '     date-scoped id keeps one shopper viewing one product to a single log entry per day.';
        $lines[] = '     Careful with ids built from a customer number: if your customer ids are ever recycled';
        $lines[] = '     — reseeded test data, a renumbered import — the same id ends up describing two';
        $lines[] = '     different people. SetuCRM compares the shopper as well as the id, so no lead is lost';
        $lines[] = '     when that happens, and the response carries a "note" telling you it occurred. Treat';
        $lines[] = '     that note as a bug to fix on your side, not as normal.';
        $lines[] = '  3. The secret is server-side only. Never put it in browser JavaScript, a mobile app, a';
        $lines[] = '     public repository, or any client-visible config.';
        $lines[] = '  4. Do not invent event names. Anything not listed above is recorded and ignored.';
        $lines[] = '';
        $lines[] = 'HOW FAR A LEAD MOVES — background, nothing for you to implement';
        $lines[] = '  * A lead only ever moves forward. Browsing after adding to the cart leaves the lead in the';
        $lines[] = '    cart stage; the products are still recorded against it. Keep sending every event.';
        $lines[] = '  * A sales person who moves a lead by hand outranks this website. Their placement stands.';
        $lines[] = '  * order.delivered finishes that lead. The same shopper coming back later starts a new one,';
        $lines[] = '    so the whole funnel — browse, cart, checkout, order — runs again from the top.';
        $lines[] = '';
        $lines[] = 'RESPONSES — you may ignore all of these; listed only for debugging';
        $lines[] = '  202  Accepted. SetuCRM has taken responsibility for it from here.';
        $lines[] = '  200  Duplicate — this event_id was already handled. Also success.';
        $lines[] = '  401  Wrong or missing X-Webhook-Secret.';
        $lines[] = '  403  The integration is switched off in SetuCRM. Tell the CRM admin.';
        $lines[] = '  404  Wrong URL, or the integration was deleted.';
        $lines[] = '  422  Missing "event".';
        $lines[] = '  5xx  SetuCRM had a problem. Do nothing; it recovers on its own.';
        $lines[] = '';
        $lines[] = 'DONE WHEN';
        $lines[] = '  The ping returns 200, and each event above fires at its moment, carrying a phone or an';
        $lines[] = '  email, without the shopper ever waiting on the call.';

        return implode("\n", $lines);
    }

    /**
     * Make sure this website has a mapping row for every event in the
     * catalogue, and pre-select the stage whose name matches the catalogue
     * hint so a new website arrives already wired to its pipeline instead of
     * as sixteen empty dropdowns.
     *
     * Called on create and on every visit to the integration screen, so
     * adding an event to the catalogue later reaches existing websites with
     * no migration and no backfill command.
     */
    public function syncEventsWithCatalogue(): void
    {
        $existing = $this->events()->pluck('event')->all();

        // Match on the stages of this website's own pipeline. Names are
        // compared loosely because "Order Delivered" and "order delivered"
        // are plainly the same stage to everyone except a string comparison.
        $stagesByName = $this->pipeline_id
            ? PiplelineStages::where('pipeline_id', $this->pipeline_id)
                ->get()
                ->keyBy(fn ($stage) => self::normaliseStageName($stage->name))
            : collect();

        foreach (WebsiteEventCatalogue::all() as $event) {
            if (in_array($event['key'], $existing, true)) {
                continue;
            }

            $this->events()->create([
                'event'    => $event['key'],
                'stage_id' => $stagesByName->get(self::normaliseStageName($event['stage']))?->id,
            ]);
        }
    }

    private static function normaliseStageName(string $name): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower($name));
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('admin_id', $user->admin_id ?? $user->id);
    }
}
