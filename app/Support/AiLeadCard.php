<?php

namespace App\Support;

use App\Models\Notes;

/**
 * The "AI Lead Card": a structured note an AI assistant keeps on a lead
 * (FACTS / COMMUNICATION / JUDGEMENT). It is saved as an ordinary lead note
 * whose text starts with "[AI LEAD CARD]", so every existing writer (the MCP
 * create_lead_note / update_lead_note tools, the panel) keeps working.
 *
 * The lead panel does not show these notes in the timeline; it shows the
 * newest one, parsed, in its own "AI Lead Card" tab.
 */
class AiLeadCard
{
    public const PREFIX = '[AI LEAD CARD]';

    public static function isCard(?string $text): bool
    {
        return $text !== null && str_starts_with(ltrim($text), self::PREFIX);
    }

    /** The newest AI Lead Card note on a lead, or null. */
    public static function latestFor(int $leadId): ?Notes
    {
        return Notes::where('lead_id', $leadId)
            ->where('note', 'like', self::PREFIX.'%')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Split the card text into a header line and sections.
     *
     * A section starts at a line written in capitals (FACTS, COMMUNICATION,
     * JUDGEMENT, …). Inside a section every line becomes one of:
     *   - ['type' => 'field', 'label' => 'Stage', 'value' => '…']  ("Label: value")
     *   - ['type' => 'item',  'text'  => '…']                      ("- something")
     *   - ['type' => 'sub',   'text'  => '…']                      (a sub-heading)
     *   - ['type' => 'text',  'text'  => '…']                      (anything else)
     *
     * @return array{header: string, sections: array<int, array{title: string, lines: array}>, fields: array<string, string>}
     */
    public static function parse(string $text): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($text));
        $header = trim(substr(ltrim((string) array_shift($lines)), strlen(self::PREFIX)));

        $sections = [];
        $fields = [];
        $current = null;

        foreach ($lines as $raw) {
            $line = trim($raw);
            if ($line === '') {
                continue;
            }

            if (self::isHeading($line)) {
                // A heading straight after another (COMMUNICATION → WHATSAPP (…))
                // is a sub-heading of it, not a section of its own.
                if ($current && ! $current['lines']) {
                    $current['lines'][] = ['type' => 'sub', 'text' => rtrim($line, ':')];

                    continue;
                }
                if ($current) {
                    $sections[] = $current;
                }
                $current = ['title' => rtrim($line, ':'), 'lines' => []];

                continue;
            }

            if (! $current) {
                $current = ['title' => 'Details', 'lines' => []];
            }

            if (preg_match('/^[-•*]\s*(.+)$/u', $line, $m)) {
                $current['lines'][] = ['type' => 'item', 'text' => $m[1]];
            } elseif (preg_match('/^([^:|]{2,40}):\s*(.*)$/u', $line, $m)) {
                $label = trim($m[1]);
                $value = trim($m[2]);
                $current['lines'][] = ['type' => 'field', 'label' => $label, 'value' => $value];
                $fields[strtolower($label)] = $value;
            } else {
                $current['lines'][] = ['type' => 'text', 'text' => $line];
            }
        }

        if ($current) {
            $sections[] = $current;
        }

        return ['header' => $header, 'sections' => $sections, 'fields' => $fields];
    }

    /** "FACTS", "COMMUNICATION", "WHATSAPP (last 0 of 0 messages…)" style lines. */
    private static function isHeading(string $line): bool
    {
        $word = preg_split('/[\s(:]/', $line)[0] ?? '';
        if (strlen($word) < 4 || ! preg_match('/^[A-Z][A-Z\/&]+$/', $word)) {
            return false;
        }
        // "EMAIL: no reply…" carries content after the colon; keep it as a
        // heading only when the remainder is short (a qualifier, not a value).
        if (str_contains($line, ':')) {
            [, $rest] = explode(':', $line, 2);

            return trim($rest) === '';
        }

        return true;
    }

    /** A value from the card is "empty" when the AI wrote a dash or "none". */
    public static function filled(?string $value): bool
    {
        $v = strtolower(trim((string) $value));

        return $v !== '' && ! in_array($v, ['-', '—', 'none', 'n/a', 'na'], true);
    }
}
