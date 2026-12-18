<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class RichText
{
    private const TAGS = ['p', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'em', 'u', 's', 'mark', 'span', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'a', 'hr', 'table', 'tbody', 'thead', 'tr', 'th', 'td', 'img', 'figure', 'figcaption', 'iframe'];

    public static function clean(string $html): string
    {
        $dom = new DOMDocument();
        $old = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="content-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($old);
        $root = $dom->getElementById('content-root');
        if (! $root) return '';
        foreach (iterator_to_array($root->childNodes) as $child) self::filter($child);
        $out = '';
        foreach ($root->childNodes as $child) $out .= $dom->saveHTML($child);
        return $out;
    }

    private static function filter(DOMNode $node): void
    {
        if (! $node instanceof DOMElement) return;
        $tag = strtolower($node->tagName);
        if (! in_array($tag, self::TAGS, true)) {
            $node->parentNode?->removeChild($node);
            return;
        }
        foreach (iterator_to_array($node->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            $value = trim($attribute->value);
            $allowed = match ($name) {
                'href' => $tag === 'a' && preg_match('~^(https?://|mailto:|/)~i', $value),
                'src' => ($tag === 'img' && preg_match('~^(https?://|/storage/)~i', $value)) || ($tag === 'iframe' && preg_match('~^https://www\.(youtube-nocookie|youtube)\.com/embed/[\w-]+(\?.*)?$~', $value)),
                'alt', 'title' => in_array($tag, ['img', 'a'], true) && mb_strlen($value) <= 300,
                'width', 'height' => in_array($tag, ['img', 'iframe'], true) && ctype_digit($value) && (int) $value >= 1 && (int) $value <= 1600,
                'loading' => $tag === 'img' && $value === 'lazy',
                'colspan', 'rowspan' => in_array($tag, ['td', 'th'], true) && ctype_digit($value),
                'allowfullscreen' => $tag === 'iframe',
                'frameborder' => $tag === 'iframe' && ctype_digit($value),
                'style' => preg_match('/^(text-align: (left|right|center|justify)|color: #[0-9a-fA-F]{3,8}|background-color: #[0-9a-fA-F]{3,8})(; ?(color|background-color): #[0-9a-fA-F]{3,8})*;?$/', $value),
                default => false,
            };
            if (! $allowed) $node->removeAttributeNode($attribute);
        }
        foreach (iterator_to_array($node->childNodes) as $child) self::filter($child);
    }
}
