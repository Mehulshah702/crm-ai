<?php

namespace App\Models;

use App\Support\WebsiteEventCatalogue;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One website's mapping of a catalogue event onto a stage. Everything else
 * about the event — its label, whether it may move a lead backwards, the
 * sample payload — is a property of the event type and lives in the
 * catalogue, so it stays identical across every website.
 */
class WebsiteEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'website_integration_id',
        'event',
        'stage_id',
        'last_received_at',
        'received_count',
    ];

    protected $casts = [
        'last_received_at' => 'datetime',
    ];

    public function integration()
    {
        return $this->belongsTo(WebsiteIntegration::class, 'website_integration_id');
    }

    public function stage()
    {
        return $this->belongsTo(PiplelineStages::class, 'stage_id');
    }

    public function label(): string
    {
        return WebsiteEventCatalogue::label($this->event);
    }

    public function isSetback(): bool
    {
        return WebsiteEventCatalogue::isSetback($this->event);
    }

    public function isRepeatable(): bool
    {
        return WebsiteEventCatalogue::isRepeatable($this->event);
    }

    /** Days a hand move by staff keeps this event away from the lead (0 = never held). */
    public function holdDays(): int
    {
        return WebsiteEventCatalogue::holdDays($this->event);
    }

    /** The moment the website should fire this, in plain English. */
    public function whenToFire(): string
    {
        return WebsiteEventCatalogue::when($this->event);
    }

    /** "product_id, product_name" — the data keys specific to this event. */
    public function extraFieldList(): string
    {
        return implode(', ', array_keys(WebsiteEventCatalogue::find($this->event)['fields'] ?? []));
    }

    /** The JSON a website sends for this event, pretty-printed to copy. */
    public function sampleJson(): string
    {
        return json_encode(
            WebsiteEventCatalogue::sampleBody($this->event),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }
}
