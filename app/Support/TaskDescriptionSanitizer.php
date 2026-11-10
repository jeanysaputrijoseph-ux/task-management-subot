<?php

namespace App\Support;

use DOMDocument;
use DOMNode;
use DOMXPath;

final class TaskDescriptionSanitizer
{
    private const ALLOWED_TAGS = [
        'b' => 'strong',
        'strong' => 'strong',
        'i' => 'em',
        'em' => 'em',
        'u' => 'u',
        'ul' => 'ul',
        'ol' => 'ol',
        'li' => 'li',
        'p' => 'p',
        'div' => 'div',
        'br' => 'br',
    ];

    private const DROP_CONTENT_TAGS = [
        'script',
        'style',
        'iframe',
        'object',
        'embed',
        'svg',
        'math',
        'template',
        'noscript',
    ];

    public static function sanitize(?string $html): string
    {
        if (blank($html)) {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorSetting = libxml_use_internal_errors(true);

        try {
            if (! $document->loadHTML(
                '<!DOCTYPE html><html><body><div id="task-description-root">'.$html.'</div></body></html>',
                LIBXML_HTML_NODEFDTD | LIBXML_NONET,
            )) {
                throw new \RuntimeException('Unable to parse task description HTML.');
            }
            $root = (new DOMXPath($document))->query('//*[@id="task-description-root"]')?->item(0);

            if (! $root) {
                throw new \RuntimeException('Unable to parse task description HTML.');
            }

            $content = '';
            foreach ($root->childNodes as $child) {
                $content .= self::sanitizeNode($child);
            }

            return $content;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorSetting);
        }
    }

    private static function sanitizeNode(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return htmlspecialchars($node->nodeValue ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        }

        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return '';
        }

        $tag = strtolower($node->nodeName);

        if (in_array($tag, self::DROP_CONTENT_TAGS, true)) {
            return '';
        }

        $content = '';
        foreach ($node->childNodes as $child) {
            $content .= self::sanitizeNode($child);
        }

        $safeTag = self::ALLOWED_TAGS[$tag] ?? null;

        if ($safeTag === null) {
            return $content;
        }

        return $safeTag === 'br'
            ? '<br>'
            : '<'.$safeTag.'>'.$content.'</'.$safeTag.'>';
    }
}
