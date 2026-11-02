<?php

namespace App\Models;

use App\Models\Concerns\HasWhatsappReplyContent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One branch of a reply automation: a matcher over the customer's reply text
 * plus the answer to send when it matches, and optionally a sequence of
 * further follow-ups (steps()) queued after that answer.
 */
class WhatsappReplyRule extends Model
{
    use HasFactory, HasWhatsappReplyContent;

    protected $fillable = [
        'whatsapp_reply_automation_id',
        'sort_order',
        'label',
        'ai_hint',
        'match_type',
        'keywords',
        'action_type',
        'reply_template_id',
        'reply_message_id',
        'variable_mappings',
        'header_media_type',
        'header_media_url',
        'header_media_name',
        'reply_text',
        'delay_value',
        'delay_unit',
        'is_active',
    ];

    protected $casts = [
        'keywords'          => 'array',
        'variable_mappings' => 'array',
        'is_active'         => 'boolean',
    ];

    public function automation()
    {
        return $this->belongsTo(WhatsappReplyAutomation::class, 'whatsapp_reply_automation_id');
    }

    /** Scheduled follow-up messages queued after this branch's own answer. */
    public function steps()
    {
        return $this->hasMany(WhatsappReplyRuleStep::class)->orderBy('sort_order');
    }

    /**
     * Whether this branch answers the given reply text.
     *
     * Matching is case-insensitive and whitespace-normalised throughout: the
     * customer typed it on a phone keyboard, so "  Yes " and "yes" are the same
     * answer. An empty keyword list never matches except under 'any', which is
     * how a catch-all branch is written mid-list.
     */
    public function matches(string $normalizedBody): bool
    {
        if ($this->match_type === 'any') {
            return true;
        }

        $keywords = array_filter(array_map(
            fn ($k) => trim(mb_strtolower((string) $k)),
            is_array($this->keywords) ? $this->keywords : []
        ), fn ($k) => $k !== '');

        if (empty($keywords)) {
            return false;
        }

        foreach ($keywords as $keyword) {
            $hit = match ($this->match_type) {
                'equals'      => $normalizedBody === $keyword,
                'starts_with' => str_starts_with($normalizedBody, $keyword),
                'regex'       => self::regexHit($keyword, $normalizedBody),
                default       => str_contains($normalizedBody, $keyword),   // 'contains'
            };

            if ($hit) {
                return true;
            }
        }

        return false;
    }

    /**
     * Run a user-authored pattern without letting a bad one break the reply.
     *
     * The pattern is stored without delimiters, so it is wrapped here and any
     * compile error is swallowed — a broken regex means "this branch does not
     * match", never a failed webhook.
     */
    private static function regexHit(string $pattern, string $subject): bool
    {
        $result = @preg_match('/' . str_replace('/', '\/', $pattern) . '/iu', $subject);

        return $result === 1;
    }

    /** Short human description of the matcher, for the index cards. */
    public function matchSummary(): string
    {
        if ($this->match_type === 'any') {
            return 'Any reply';
        }

        $keywords = is_array($this->keywords) ? $this->keywords : [];
        $shown    = array_slice($keywords, 0, 3);
        $suffix   = count($keywords) > 3 ? ' +' . (count($keywords) - 3) : '';

        $verb = match ($this->match_type) {
            'equals'      => 'is',
            'starts_with' => 'starts with',
            'regex'       => 'matches',
            default       => 'contains',
        };

        return $shown ? $verb . ' ' . implode(', ', $shown) . $suffix : $verb . ' —';
    }
}
