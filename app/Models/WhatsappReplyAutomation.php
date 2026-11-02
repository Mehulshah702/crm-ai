<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * "We sent template X — here is how we answer whatever the customer says back."
 *
 * The branches live in WhatsappReplyRule; this model owns the trigger, the
 * no-match fallback and the loop guards. Chaining is intentional: an automation
 * whose reply is template Y pairs with another automation triggered by Y, which
 * is how a multi-step template sequence is built.
 */
class WhatsappReplyAutomation extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_id',
        'name',
        'status',
        'channel',
        'trigger_template_id',
        'pipeline_type',
        'pipeline_id',
        'stage_ids',
        'match_mode',
        'ai_instructions',
        'fallback_action',
        'fallback_template_id',
        'fallback_message_id',
        'fallback_variable_mappings',
        'fallback_header_media_type',
        'fallback_header_media_url',
        'fallback_header_media_name',
        'fallback_text',
        'cooldown_minutes',
        'max_replies_per_contact',
    ];

    protected $casts = [
        'fallback_variable_mappings' => 'array',
        'stage_ids'                  => 'array',
        'cooldown_minutes'           => 'integer',
        'max_replies_per_contact'    => 'integer',
    ];

    public function rules()
    {
        return $this->hasMany(WhatsappReplyRule::class, 'whatsapp_reply_automation_id')->orderBy('sort_order');
    }

    public function activeRules()
    {
        return $this->rules()->where('is_active', true);
    }

    public function triggerTemplate()
    {
        return $this->belongsTo(WhatsappApiTemplate::class, 'trigger_template_id');
    }

    /** True when this automation is scoped to a data-source pipeline rather than a sales one. */
    public function isDataSourceScoped(): bool
    {
        return $this->pipeline_type === 'datasource';
    }

    /**
     * The scoped pipeline's name, or null when unscoped or the pipeline was
     * since deleted. Not a relation — which table to query depends on
     * pipeline_type, and only the index card needs this, so a plain lookup
     * beats a fragile polymorphic belongsTo over two unrelated tables.
     */
    public function scopedPipelineName(): ?string
    {
        if (!$this->pipeline_id) {
            return null;
        }

        return $this->isDataSourceScoped()
            ? DataSourcePipeline::find($this->pipeline_id)?->name
            : Pipeline::find($this->pipeline_id)?->name;
    }

    /** The stages this automation is scoped to, in the pipeline's own order. */
    public function stages()
    {
        if (empty($this->stage_ids)) {
            return collect();
        }

        return $this->isDataSourceScoped()
            ? DataSourceStage::whereIn('id', $this->stage_ids)->orderBy('position')->get()
            : PiplelineStages::whereIn('id', $this->stage_ids)->orderBy('position')->get();
    }

    /**
     * Whether this automation is allowed to answer this reply, given the lead
     * or contact it was attributed to — exactly one of the two, since a reply
     * from a lead already converted from a data-source contact is attributed
     * to the lead (see WhatsappWebhookController::resolveTarget()).
     *
     * Unscoped (no pipeline, no stages — the default) answers everyone,
     * including a reply that could not be tied to either at all. A scoped
     * automation needs the matching kind of record to check against, so an
     * unattributed reply — or a lead reply against a data-source-scoped rule,
     * or vice versa — never matches: better to stay quiet than guess the scope.
     */
    public function appliesTo(?Lead $lead, ?Contact $contact): bool
    {
        if (!$this->pipeline_id && empty($this->stage_ids)) {
            return true;
        }

        if ($this->isDataSourceScoped()) {
            if (!$contact || !$contact->datasource_stage_id) {
                return false;
            }

            if ($this->pipeline_id
                && (int) $contact->datasourceStage?->datasource_pipeline_id !== (int) $this->pipeline_id) {
                return false;
            }

            if (!empty($this->stage_ids)
                && !in_array((int) $contact->datasource_stage_id, array_map('intval', $this->stage_ids), true)) {
                return false;
            }

            return true;
        }

        if (!$lead) {
            return false;
        }

        if ($this->pipeline_id && (int) $lead->pipeline_id !== (int) $this->pipeline_id) {
            return false;
        }

        if (!empty($this->stage_ids) && !in_array((int) $lead->stage_id, array_map('intval', $this->stage_ids), true)) {
            return false;
        }

        return true;
    }

    public function fallbackTemplate()
    {
        return $this->belongsTo(WhatsappApiTemplate::class, 'fallback_template_id');
    }

    /** The library message sent when no branch matches. */
    public function fallbackMessage()
    {
        return $this->belongsTo(WhatsappReplyMessage::class, 'fallback_message_id');
    }

    /** Fallback text, from the library first and the pre-library copy second. */
    public function resolvedFallbackText(): string
    {
        return trim((string) ($this->fallbackMessage?->body ?? $this->fallback_text ?? ''));
    }

    public function logs()
    {
        return $this->hasMany(WhatsappReplyAutomationLog::class, 'whatsapp_reply_automation_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Media-header payload for a fallback template send (becomes header_1), or an
     * empty array when the template has no media header. Mirrors
     * StageChangeRuleStep::headerMedia().
     */
    public function fallbackHeaderMedia(): array
    {
        if (empty($this->fallback_header_media_type) || empty($this->fallback_header_media_url)) {
            return [];
        }

        return array_filter([
            'type'     => $this->fallback_header_media_type,
            'value'    => $this->fallback_header_media_url,
            // MSG91 shows this as the document's display name; ignored for image/video.
            'filename' => $this->fallback_header_media_type === 'document' ? $this->fallback_header_media_name : null,
        ]);
    }
}
