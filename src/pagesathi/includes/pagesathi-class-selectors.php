<?php
if (!defined('ABSPATH')) { exit; }

/** Translate owned historical class tokens, leaving custom class names alone. */
function pagesathi_canonical_class_token(string $token): string {
    $theme = [
        'hostinger-elementor-contact-form' => 'hostinger-pagesathi-contact-form',
        'elementor-hts-contact-details' => 'pagesathi-hts-contact-details',
        'elementor-hts-contacts' => 'pagesathi-hts-contacts',
    ];
    foreach ($theme as $source => $target) {
        if ($token === $source || strpos($token, $source . '-') === 0 || strpos($token, $source . '_') === 0) { return $target . substr($token, strlen($source)); }
    }
    if ('elementor' === $token || preg_match('/^elementor-(?:[0-9]+|(?:element|widget|section|column|container|button|icon|image|heading|text-editor|nav-menu|menu|item|repeater-item|form|field|subgroup|post|posts|portfolio|card|layout|testimonial|price|social|slide|video|search|share|countdown|progress|star|rating|lightbox|hidden|visible|invisible|active|sticky|motion-effects|animation|background|align|clearfix)(?:[-_][a-zA-Z0-9_-]+)?)$/D', $token)) {
        return 'pagesathi' . substr($token, 9);
    }
    return $token;
}

/** Reuse attributes already present on widget roots, preserving selector specificity. */
function pagesathi_compact_class_selector(string $token): string {
    $token = pagesathi_canonical_class_token($token);
    if (preg_match('/^pagesathi-element-([a-fA-F0-9]{5,32}(?:-[a-zA-Z0-9_-]+)?)$/D', $token, $match)) {
        return '[data-id="' . $match[1] . '"]';
    }
    if ('pagesathi-widget' === $token) { return '[data-element_type=widget]'; }
    if ('pagesathi-widget-image' === $token) {
        return ':is([data-widget_type^="image."],[data-widget_type^="theme-site-logo."],[data-widget_type^="theme-post-featured-image."])';
    }
    if ('pagesathi-widget-heading' === $token) {
        return ':is([data-widget_type^="heading."],[data-widget_type^="theme-site-title."],[data-widget_type^="theme-page-title."],[data-widget_type^="theme-post-title."],[data-widget_type^="theme-archive-title."])';
    }
    return '.' . $token;
}

function pagesathi_canonical_selector(string $selector): string {
    $output = ''; $length = strlen($selector);
    for ($i = 0; $i < $length; ++$i) {
        $char = $selector[$i]; $next = $selector[$i + 1] ?? '';
        if ('/' === $char && '*' === $next) {
            $end = strpos($selector, '*/', $i + 2); $end = false === $end ? $length : $end + 2;
            $output .= substr($selector, $i, $end - $i); $i = $end - 1; continue;
        }
        if ('"' === $char || "'" === $char) {
            $end = $i + 1;
            while ($end < $length) { if ('\\' === $selector[$end]) { $end += 2; continue; } if ($selector[$end++] === $char) { break; } }
            $output .= substr($selector, $i, $end - $i); $i = $end - 1; continue;
        }
        if (0 === strncasecmp(substr($selector, $i, 4), 'url(', 4) && (0 === $i || !preg_match('/[a-zA-Z0-9_-]/', $selector[$i - 1]))) {
            $end = $i + 4; $depth = 1; $quote = '';
            while ($end < $length && $depth > 0) {
                $part = $selector[$end++];
                if ('\\' === $part) { ++$end; continue; }
                if ($quote !== '') { if ($part === $quote) { $quote = ''; } continue; }
                if ('"' === $part || "'" === $part) { $quote = $part; }
                elseif ('(' === $part) { ++$depth; } elseif (')' === $part) { --$depth; }
            }
            $output .= substr($selector, $i, $end - $i); $i = $end - 1; continue;
        }
        if ('[' === $char) {
            $end = $i + 1; $quote = '';
            while ($end < $length) {
                $part = $selector[$end++]; if ('\\' === $part) { ++$end; continue; }
                if ($quote !== '') { if ($part === $quote) { $quote = ''; } continue; }
                if ('"' === $part || "'" === $part) { $quote = $part; } elseif (']' === $part) { break; }
            }
            $attribute = substr($selector, $i, $end - $i);
            if (preg_match('/^(\[\s*class\s*(?:~=|=)\s*)(["\'])([^"\'\\\\]*)\2(\s*[iIsS]?\s*\])$/', $attribute, $match)) {
                $value = preg_replace_callback('/[^\t\n\f\r ]+/', static fn($token) => pagesathi_canonical_class_token($token[0]), $match[3]);
                $attribute = $match[1] . $match[2] . $value . $match[2] . $match[4];
            } elseif (preg_match('/^(\[\s*class\s*(?:~=|=)\s*)([a-zA-Z_][a-zA-Z0-9_-]*)(\s*[iIsS]?\s*\])$/', $attribute, $match)) {
                $attribute = $match[1] . pagesathi_canonical_class_token($match[2]) . $match[3];
            }
            if (preg_match('/^\[\s*class\s*~=\s*(?:"([a-zA-Z0-9_-]+)"|\x27([a-zA-Z0-9_-]+)\x27|([a-zA-Z0-9_-]+))\s*\]$/D', $attribute, $class_match)) {
                $token = $class_match[1] ?: ($class_match[2] ?: $class_match[3]);
                $compact = pagesathi_compact_class_selector($token);
                if ($compact !== '.' . $token) { $attribute = $compact; }
            }
            $output .= $attribute; $i = $end - 1; continue;
        }
        if ('\\' === $char && $next !== '') { $output .= $char . $next; ++$i; continue; }
        if ('.' === $char && preg_match('/[a-zA-Z_]/', $next)) {
            $end = $i + 1; $escaped = false;
            while ($end < $length) {
                if ('\\' === $selector[$end]) { $escaped = true; $end += 2; continue; }
                if (ord($selector[$end]) < 128 && !preg_match('/[a-zA-Z0-9_-]/', $selector[$end])) { break; }
                ++$end;
            }
            $token = substr($selector, $i + 1, $end - $i - 1);
            $output .= $escaped ? '.' . $token : pagesathi_compact_class_selector($token); $i = $end - 1; continue;
        }
        $output .= $char;
    }
    return $output;
}

/** Rewrite selector preludes only; CSS declarations, URLs, comments and strings remain unchanged. */
function pagesathi_canonical_css_selectors(string $css): string {
    $output = ''; $segment = ''; $quote = ''; $comment = false; $escaped = false; $parentheses = 0; $stack = ['rules'];
    $length = strlen($css);
    for ($i = 0; $i < $length; ++$i) {
        $char = $css[$i]; $next = $i + 1 < $length ? $css[$i + 1] : '';
        if ($comment) {
            $segment .= $char;
            if ('*' === $char && '/' === $next) { $segment .= '/'; ++$i; $comment = false; }
            continue;
        }
        if ($quote !== '') {
            $segment .= $char;
            if ($escaped) { $escaped = false; } elseif ('\\' === $char) { $escaped = true; } elseif ($char === $quote) { $quote = ''; }
            continue;
        }
        if ('/' === $char && '*' === $next) { $segment .= '/*'; ++$i; $comment = true; continue; }
        if ('"' === $char || "'" === $char) { $quote = $char; $segment .= $char; continue; }
        if ('\\' === $char && $next !== '') { $segment .= $char . $next; ++$i; continue; }
        if ('(' === $char || '[' === $char) { ++$parentheses; }
        if (')' === $char || ']' === $char) { $parentheses = max(0, $parentheses - 1); }
        if (0 === $parentheses && '{' === $char) {
            $header = trim(preg_replace('~/\*[\s\S]*?\*/~', '', $segment));
            $raw = end($stack) === 'raw' || preg_match('/^--[a-zA-Z0-9_-]+\s*:/', $header);
            if ($raw) { $stack[] = 'raw'; }
            elseif (isset($header[0]) && '@' === $header[0]) {
                if (preg_match('/^@scope\b|^@supports\b[\s\S]*\bselector\s*\(/i', $header)) { $segment = pagesathi_canonical_selector($segment); }
                $stack[] = preg_match('/^@(?:media|supports|container|layer|document|scope|starting-style|(?:-[a-z]+-)?keyframes)\b/i', $header) ? 'rules' : 'declarations';
            } else { $segment = pagesathi_canonical_selector($segment); $stack[] = 'declarations'; }
            $output .= $segment . '{'; $segment = ''; continue;
        }
        if (0 === $parentheses && (';' === $char || '}' === $char)) {
            $output .= $segment . $char; $segment = '';
            if ('}' === $char && count($stack) > 1) { array_pop($stack); }
            continue;
        }
        $segment .= $char;
    }
    return $output . $segment;
}
