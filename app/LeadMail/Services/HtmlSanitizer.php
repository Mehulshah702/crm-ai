<?php

namespace App\LeadMail\Services;

/**
 * Keeps the formatting the composer can produce (bold, lists, links, images by URL…)
 * and drops scripts, event handlers, styles that can hide content, and javascript: links.
 */
class HtmlSanitizer
{
    protected const TAGS = ['p', 'br', 'div', 'span', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'ul', 'ol', 'li', 'a',
        'h1', 'h2', 'h3', 'h4', 'blockquote', 'pre', 'code', 'hr', 'img', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'font', 'sub', 'sup'];

    protected const ATTRS = ['href', 'src', 'alt', 'title', 'style', 'target', 'colspan', 'rowspan', 'width', 'height', 'align', 'color'];

    public static function clean(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="__root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $root = $doc->getElementById('__root');
        if (! $root) {
            return e(strip_tags($html));
        }
        self::walk($root);
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    protected static function walk(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMComment) {
                $node->removeChild($child);
                continue;
            }
            if (! $child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta'], true)) {
                $node->removeChild($child);
                continue;
            }
            if (! in_array($tag, self::TAGS, true)) {
                // unknown wrapper: keep its content
                self::walk($child);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->name);
                $value = trim($attr->value);
                $bad = ! in_array($name, self::ATTRS, true)
                    || (in_array($name, ['href', 'src'], true) && ! preg_match('#^(https?:|mailto:|tel:|data:image/(png|jpe?g|gif|webp);base64,|cid:|/|\#)#i', $value))
                    || ($name === 'style' && preg_match('/expression|javascript|url\s*\(|position\s*:|behavior/i', $value));
                if ($bad) {
                    $child->removeAttribute($attr->name);
                }
            }
            if ($tag === 'a') {
                $child->setAttribute('target', '_blank');
                $child->setAttribute('rel', 'noopener');
            }
            self::walk($child);
        }
    }

    /** Plain-text version for previews. */
    public static function text(?string $html, int $limit = 0): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('#<(br|/p|/div|/li|/h\d)[^>]*>#i', "\n", (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\n{3,}/", "\n\n", $text)));

        return $limit ? mb_strimwidth($text, 0, $limit, '…') : $text;
    }
}
