<?php

namespace App\Traits;

use App\Models\Lead;
use App\Models\Followup;
use App\Models\Pipeline;
use App\Models\Product;
use App\Models\ProductVariableDefault;
use App\Models\CallFollowupTemplateItem;
use App\Models\WhatsappFollowupTemplateItem;
use Carbon\Carbon;

trait FollowupAutomation
{
    /**
     * Whether the lead's pipeline is in vacation mode, and so should have no
     * follow-up work created, replaced or cancelled on its behalf.
     */
    public function pipelineIsPaused(Lead $lead): bool
    {
        if (!$lead->pipeline_id) {
            return false;
        }

        return Pipeline::whereKey($lead->pipeline_id)->where('is_paused', true)->exists();
    }

    /**
     * Synchronize follow-ups for a lead based on a template and mode.
     */
    public function syncFollowups(Lead $lead, string $type, $templateId, string $mode = 'replace')
    {
        if (!$templateId) {
            return;
        }

        // Editing a template or a stage's settings re-syncs every lead sitting
        // in that stage, which for a paused pipeline would both cancel frozen
        // work and date a fresh ladder from today — mid-holiday. The admin's
        // edit still lands; it reaches these leads when the pipeline resumes
        // and their ladders are rebuilt from the current settings.
        if ($this->pipelineIsPaused($lead)) {
            return;
        }

        if ($mode === 'replace') {
            $this->cancelPendingFollowups($lead, $type);
            $this->createFollowupsFromTemplate($lead, $type, $templateId);
        } elseif ($mode === 'add' || $mode === 'merge') {
            // Keep existing, but add any NEW template items and REMOVE orphaned ones (matched by title)
            $this->createFollowupsFromTemplate($lead, $type, $templateId, true); 
            if ($mode === 'add') {
                $this->removeOrphanedFollowupsByTitle($lead, $type, $templateId);
            }
        }
    }

    /**
     * Cancel active follow-ups for a lead (used when the lead moves to another stage).
     * Terminal history (completed, rescheduled, already cancelled) is preserved.
     */
    public function cancelPendingFollowups(Lead $lead, string $type = null)
    {
        $query = Followup::where('lead_id', $lead->id)
            ->whereIn('status', ['pending', 'in_progress', 'missed'])
            // A call scheduled by hand stays booked whatever stage the lead is in,
            // and so does a retry after "no answer" (a rule made it for the lead, not for the stage).
            ->where('is_manual', false)
            ->where(function ($q) {
                $q->whereNull('source')->orWhere('source', '!=', Followup::SOURCE_RETRY);
            });

        if ($type) {
            $query->where('type', $type);
        }

        $query->update(['status' => 'cancelled']);
    }

    /**
     * Create follow-up entries from a template.
     */
    public function createFollowupsFromTemplate(Lead $lead, string $type, $templateId, bool $avoidDuplicates = false)
    {
        if (!$templateId) {
            return;
        }

        $items = [];
        if ($type === 'call') {
            $items = CallFollowupTemplateItem::where('call_followup_template_id', $templateId)->get();
        } elseif ($type === 'whatsapp') {
            $items = WhatsappFollowupTemplateItem::where('whatsapp_followup_template_id', $templateId)->get();
        }

        foreach ($items as $item) {
            // Calculate date based on offset
            $followupDate = Carbon::now()->addDays($item->day_offset);

            if ($avoidDuplicates) {
                // Heuristic: Check by title and status
                $exists = Followup::where('lead_id', $lead->id)
                    ->where('type', $type)
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->where('title', $item->title)
                    ->exists();

                if ($exists) {
                    continue;
                }
            }

            Followup::create([
                'lead_id'           => $lead->id,
                'stage_id'          => $lead->stage_id,
                'type'              => $type,
                'followup_date'     => $followupDate,
                'title'             => $this->resolveFollowupVariables($lead, $item->title),
                'description'       => $this->resolveFollowupVariables($lead, $item->description),
                'ai_notes'          => $this->resolveFollowupVariables($lead, $item->ai_notes),
                'priority'          => $item->priority ?? 'medium',
                // Today's follow-ups start as in_progress, future ones as pending.
                'status'            => $followupDate->isToday() ? 'in_progress' : 'pending',
                'created_by'        => auth()->id(),
                'link'              => ($type === 'whatsapp' ? ($item->link ?? null) : null),
            ]);
        }
    }

    /**
     * Replace {{variable}} placeholders in a followup title/description.
     *
     * Two kinds of placeholder:
     *   {{name}}, {{business_name}}, {{phone}}, {{email}}
     *       — read off the lead being followed up.
     *   {{product_name:12}}, {{product_price:12}}, {{product_sku:12}}
     *       — read off a product picked while writing the template. The id is
     *         carried in the tag rather than the name, so a rename (or a sync
     *         from the product API) flows through to templates already saved.
     *
     * Any tag may carry its own fallback after a pipe — {{product_name:12|our
     * protein range}}. A tag that resolves to nothing (a lead with no email, a
     * deleted product) falls back to that, then to the admin's configured
     * default for product tags, and finally to a dash — so a follow-up never
     * shows a raw tag or a hole in the middle of a sentence. Unknown variables
     * are still left as written: a visible {{tag}} says the template needs fixing.
     */
    public function resolveFollowupVariables(Lead $lead, ?string $text): ?string
    {
        if (!$text || !str_contains($text, '{{')) {
            return $text;
        }

        $contact = $lead->contact;
        $companyName = $contact?->companies()->value('name');

        $values = [
            'name'          => $contact->name ?? '',
            'business_name' => $companyName ?: ($lead->title ?? ''),
            'phone'         => $contact?->phones()->value('phone') ?? '',
            'email'         => $contact?->emails()->value('email') ?? '',
        ];

        $products = $this->productsReferencedIn($lead, $text);

        return preg_replace_callback(
            '/\{\{\s*(\w+)(?::(\d+))?(?:\|([^}]*))?\s*\}\}/',
            function ($matches) use ($values, $products, $lead) {
                $key      = $matches[1];
                $fallback = isset($matches[3]) ? trim($matches[3]) : null;

                if (isset($matches[2]) && $matches[2] !== '') {
                    return $this->resolveProductTag($lead, $key, (int) $matches[2], $products, $fallback, $matches[0]);
                }

                $value = $values[$key] ?? null;
                if ($value === null) {
                    return $matches[0];
                }

                if ($value !== '') {
                    return $value;
                }

                return $fallback !== null && $fallback !== ''
                    ? $fallback
                    : ProductVariableDefault::MISSING;
            },
            $text
        );
    }

    /**
     * One {{product_*:id}} tag. Falls back rather than printing the tag, because
     * the product it names may legitimately be gone by the time this runs.
     */
    private function resolveProductTag(Lead $lead, string $key, int $productId, $products, ?string $fallback, string $original): string
    {
        $product = $products->get($productId);

        $value = match ($key) {
            'product_name'  => $product?->name,
            'product_price' => $product && $product->sale_price !== null
                ? number_format((float) $product->sale_price, 2)
                : null,
            'product_sku'   => $product?->sku,
            default         => false, // not a product tag at all
        };

        if ($value === false) {
            return $original;
        }

        if ($value !== null && $value !== '') {
            return $value;
        }

        return $fallback !== null && $fallback !== ''
            ? $fallback
            : ProductVariableDefault::forAdmin($lead->admin_id)->forTag($key);
    }

    /**
     * Load every product named by a {{product_*:id}} tag in one query, scoped to
     * the lead's own admin so a tag cannot pull another tenant's catalogue.
     */
    private function productsReferencedIn(Lead $lead, string $text)
    {
        // [^}]* so a tag carrying its own fallback still surrenders its id.
        if (!preg_match_all('/\{\{\s*product_\w+\s*:\s*(\d+)[^}]*\}\}/', $text, $matches)) {
            return collect();
        }

        return Product::where('admin_id', $lead->admin_id)
            ->whereIn('id', array_unique($matches[1]))
            ->get()
            ->keyBy('id');
    }

    /**
     * Remove pending follow-ups that don't match any title in the current template.
     */
    public function removeOrphanedFollowupsByTitle(Lead $lead, string $type, $templateId)
    {
        $items = [];
        if ($type === 'call') {
            $items = CallFollowupTemplateItem::where('call_followup_template_id', $templateId)->get();
        } elseif ($type === 'whatsapp') {
            $items = WhatsappFollowupTemplateItem::where('whatsapp_followup_template_id', $templateId)->get();
        }

        $templateTitles = $items->pluck('title')->toArray();

        // Delete pending followups for this lead/type whose title is NOT in the current template.
        // Only the stage ladder's own rows: a call booked by hand, one a rule made and one that came
        // from Telecaller have titles no template contains and must stay.
        Followup::where('lead_id', $lead->id)
            ->stageLadder()
            ->where('type', $type)
            ->where('status', 'pending')
            ->whereNotIn('title', $templateTitles)
            ->delete();
    }
}
