<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use ManasFresh\Core\Url;

/**
 * Allowlist HTML sanitizer for rich content (blog, about, policies, partial advance policy text).
 *
 * Tags: p br strong b em i u ul ol li h2 h3 h4 blockquote a[href,title] img[src,alt].
 * Links: http, https, mailto, tel or relative; external links get rel="noopener nofollow".
 * Images: only from our own uploads/images/. Every other tag is unwrapped (text kept) or dropped
 * (script/style/iframe... with content), and every on* and style attribute is removed.
 */
final class HtmlSanitizer
{
    private const ALLOWED = [
        'p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [],
        'ul' => [], 'ol' => [], 'li' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'blockquote' => [],
        'a' => ['href', 'title'], 'img' => ['src', 'alt'],
    ];

    /** Removed together with their content. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'form', 'input', 'textarea', 'select', 'button', 'head', 'title', 'meta', 'link', 'base', 'frame', 'frameset'];

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }
        if (!mb_check_encoding($html, 'UTF-8')) {
            $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8');
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?><!DOCTYPE html><html><body><div id="mf-root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('mf-root');
        if (!$root) {
            return '';
        }
        self::walk($root);
        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }
        return trim($out);
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);
                continue;
            }
            self::walk($child);
            if (!array_key_exists($tag, self::ALLOWED)) {
                // unwrap: keep children, drop the element
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->name);
                if (!in_array($name, self::ALLOWED[$tag], true)) {
                    $child->removeAttribute($attr->name);
                }
            }
            if ($tag === 'a') {
                $href = trim($child->getAttribute('href'));
                $safe = self::safeHref($href);
                if ($safe === null) {
                    $child->removeAttribute('href');
                } else {
                    $child->setAttribute('href', $safe);
                    if (preg_match('#^https?://#i', $safe) && !self::isOwnUrl($safe)) {
                        $child->setAttribute('rel', 'noopener nofollow');
                    }
                }
            }
            if ($tag === 'img') {
                $src = trim($child->getAttribute('src'));
                if (!self::isOwnUploadImage($src)) {
                    $node->removeChild($child);
                }
            }
        }
    }

    private static function safeHref(string $href): ?string
    {
        if ($href === '' || preg_match('/[\x00-\x1F\x7F]/', $href)) {
            return null;
        }
        $decoded = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $compact = preg_replace('/\s+/', '', $decoded);
        if (preg_match('#^([a-z][a-z0-9+.\-]*):#i', (string) $compact, $m)) {
            return in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true) ? $decoded : null;
        }
        if (str_starts_with((string) $compact, '//')) {
            return null; // protocol-relative to another host
        }
        return $decoded; // relative
    }

    private static function isOwnUrl(string $url): bool
    {
        try {
            $base = parse_url(Url::base(), PHP_URL_HOST);
        } catch (\Throwable) {
            return false;
        }
        return $base !== null && strcasecmp((string) parse_url($url, PHP_URL_HOST), (string) $base) === 0;
    }

    private static function isOwnUploadImage(string $src): bool
    {
        if ($src === '' || str_contains($src, '..')) {
            return false;
        }
        $path = $src;
        if (preg_match('#^https?://#i', $src)) {
            if (!self::isOwnUrl($src)) {
                return false;
            }
            $path = (string) parse_url($src, PHP_URL_PATH);
        }
        if (str_starts_with($path, '//') || preg_match('#^[a-z]+:#i', $path)) {
            return false;
        }
        return preg_match('#(^|/)uploads/images/(products|categories|blog|slides)/[A-Za-z0-9_-]+\.(jpe?g|png|webp)$#', $path) === 1;
    }
}
