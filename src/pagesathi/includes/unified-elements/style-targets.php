<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Styling;

/** Compiled-native-HTML decoration only. No settings, class-ID resolution or CSS generation. */
final class StyleTargets
{
    public const VERSION = '1.1.0';

    public static function metadata(string $family): array
    {
        $selectors = [
            'heading' => '.pagesathi-heading-title',
            'button' => 'a.pagesathi-button, button.pagesathi-button',
            'image' => 'img',
            'map' => '.pagesathi-custom-embed > iframe',
            'container' => '.e-con > .e-con-inner',
            'divider' => '.pagesathi-divider > .pagesathi-divider-separator',
            'icon' => '.pagesathi-icon-wrapper > .pagesathi-icon',
            'video' => '.pagesathi-wrapper',
        ];
        if (!isset($selectors[$family])) {
            throw new \InvalidArgumentException(esc_html( 'Unsupported style-target family: ' . $family ));
        }
        $targets = [
            'classes' => ['label' => 'Element box', 'scope' => 'shell', 'owner' => 'parent',
                'native_selector' => ':scope', 'decorate_native_html' => false, 'type' => 'classes'],
            'content-classes' => ['label' => $family === 'container' ? 'Layout surface' : 'Content',
                'scope' => 'content', 'owner' => 'native-compatibility-node',
                'native_selector' => $selectors[$family], 'decorate_native_html' => true, 'type' => 'classes'],
        ];
        if ($family === 'image') {
            $targets['caption-classes'] = ['label' => 'Caption', 'scope' => 'caption',
                'owner' => 'native-compatibility-node', 'native_selector' => 'figure > figcaption',
                'decorate_native_html' => true, 'optional' => true, 'type' => 'classes'];
        }
        foreach ($targets as $prop => &$target) {
            $target['storage_scope'] = 'shell';
            $target['prop_path'] = ['settings', $prop];
        }
        unset($target);
        $targets['content-classes']['selection_policy'] = $family === 'container'
            ? 'unique-owning-e-con/direct-inner-else-root'
            : 'unique-shallowest-role/exclude-template-noscript-foreign';
        if ($family === 'image') {
            $targets['content-classes']['selection_policy'] .= '/exclude-caption-images';
            $targets['caption-classes']['selection_policy'] = 'direct-caption-of-owning-image-figure';
        } elseif ($family === 'container') {
            $targets['content-classes']['fallback_selector'] = '.e-con';
        }
        return $targets;
    }

    /**
     * $resolvedByProp contains list<string> returned by the PARENT'S native class resolver.
     * This API never accepts typed props/raw class-ID maps or creates class names from IDs.
     * Empty/missing/unsafe native fragments remain whole; use decorateWithReport for diagnostics.
     */
    public static function decorate(string $family, string $html, array $resolvedByProp): string
    {
        return self::decorateWithReport($family, $html, $resolvedByProp)['html'];
    }

    public static function decorateWithReport(string $family, string $html, array $resolvedByProp): array
    {
        $metadata = self::metadata($family);
        $resolved = self::validateResolved($resolvedByProp, $metadata);
        $active = array_filter($resolved, static fn(array $tokens): bool => $tokens !== []);
        $report = ['html' => $html, 'changed' => false, 'targets' => [], 'diagnostics' => []];
        foreach ($active as $prop => $tokens) { $report['targets'][$prop] = ['status' => 'pending']; }
        if ($active === []) { return $report; }
        if (!class_exists('WP_HTML_Tag_Processor')) {
            throw new \LogicException('WordPress WP_HTML_Tag_Processor must already be loaded.');
        }

        [$nodes, $error] = self::scan($html);
        if ($error !== null) {
            foreach ($active as $prop => $tokens) { $report['targets'][$prop]['status'] = 'unsafe-fragment'; }
            $report['diagnostics'][] = $error;
            return $report;
        }
        [$selected, $error] = self::select($family, $nodes);
        if ($error !== null) {
            foreach ($active as $prop => $tokens) { $report['targets'][$prop]['status'] = 'ambiguous'; }
            $report['diagnostics'][] = $error;
            return $report;
        }
        $byOrdinal = [];
        foreach ($active as $prop => $tokens) {
            $ordinal = $selected[$prop] ?? null;
            if ($ordinal === null) {
                $report['targets'][$prop] = ['status' => 'missing', 'optional' => $metadata[$prop]['optional'] ?? false];
                $report['diagnostics'][] = $prop . ': no rendered native target';
                continue;
            }
            $byOrdinal[$ordinal] = array_values(array_unique(array_merge($byOrdinal[$ordinal] ?? [], $tokens)));
            $report['targets'][$prop] = ['status' => 'selected', 'tag' => $nodes[$ordinal]['tag'], 'opener_ordinal' => $ordinal];
        }
        if ($byOrdinal === []) { return $report; }

        $processor = new \WP_HTML_Tag_Processor($html);
        $ordinal = 0;
        while ($processor->next_tag()) {
            if (isset($byOrdinal[$ordinal])) {
                foreach ($byOrdinal[$ordinal] as $token) {
                    if (!$processor->has_class($token) && !$processor->add_class($token)) {
                        throw new \RuntimeException('Native HTML processor rejected a validated class.');
                    }
                }
            }
            ++$ordinal;
        }
        $report['html'] = $processor->get_updated_html();
        $report['changed'] = $report['html'] !== $html;
        foreach ($report['targets'] as &$target) {
            if ($target['status'] === 'selected') { $target['status'] = 'applied'; }
        }
        unset($target);
        return $report;
    }

    private static function validateResolved(array $input, array $metadata): array
    {
        $result = [];
        foreach ($input as $prop => $tokens) {
            if (!isset($metadata[$prop]) || !is_array($tokens) || array_values($tokens) !== $tokens) {
                throw new \InvalidArgumentException('Expected known target prop with a resolved class-name list.');
            }
            if (!$metadata[$prop]['decorate_native_html']) {
                if ($tokens !== []) {
                    throw new \InvalidArgumentException('Element-box classes belong to the parent shell, not native content.');
                }
                continue;
            }
            foreach ($tokens as $token) {
                // Same conservative ASCII token grammar used by native Classes_Prop_Type.
                if (!is_string($token) || preg_match('/\A[a-z][a-z0-9_-]*\z/iD', $token) !== 1) {
                    throw new \InvalidArgumentException('Invalid resolved native CSS class token.');
                }
            }
            $result[$prop] = array_values(array_unique($tokens));
        }
        return $result;
    }

    /**
     * Token-based scope index, not an HTML repair parser. All writes use WordPress.
     * Native balanced fragments are supported; uncertain markup fails closed unchanged.
     */
    private static function scan(string $html): array
    {
        $void = ['AREA','BASE','BR','COL','EMBED','HR','IMG','INPUT','LINK','META','PARAM','SOURCE','TRACK','WBR'];
        // Tag Processor consumes these rawtext/RCDATA elements with their end tags.
        $atomic = ['SCRIPT','STYLE','IFRAME','TEXTAREA','TITLE','XMP','NOEMBED','NOFRAMES'];
        $processor = new \WP_HTML_Tag_Processor($html);
        $nodes = $stack = [];
        while ($processor->next_tag(['tag_closers' => 'visit'])) {
            $tag = $processor->get_tag();
            if ($processor->is_tag_closer()) {
                if (in_array($tag, $void, true)) { continue; }
                $top = end($stack);
                if ($top === false || $nodes[$top]['tag'] !== $tag) {
                    return [[], 'Unbalanced/implicit-close HTML fragment; no class decoration performed.'];
                }
                array_pop($stack);
                continue;
            }
            $parent = $stack === [] ? null : $stack[count($stack) - 1];
            $ancestor = $parent === null ? null : $nodes[$parent];
            $ordinal = count($nodes);
            $nodes[] = [
                'tag' => $tag, 'parent' => $parent, 'depth' => count($stack),
                'blocked' => ($ancestor['blocked'] ?? false) || in_array($tag, ['TEMPLATE','NOSCRIPT','SVG','MATH'], true),
                'caption' => ($ancestor['caption'] ?? false) || $tag === 'FIGCAPTION',
                'foreign' => ($ancestor['foreign'] ?? false) || in_array($tag, ['SVG','MATH'], true),
                'heading' => $processor->has_class('pagesathi-heading-title') === true,
                'button' => $processor->has_class('pagesathi-button') === true,
                'container' => $processor->has_class('e-con') === true,
                'inner' => $processor->has_class('e-con-inner') === true,
                'map_wrapper' => $processor->has_class('pagesathi-custom-embed') === true,
                'divider_wrapper' => $processor->has_class('pagesathi-divider') === true,
                'divider_separator' => $processor->has_class('pagesathi-divider-separator') === true,
                'icon_wrapper' => $processor->has_class('pagesathi-icon-wrapper') === true,
                'icon_surface' => $processor->has_class('pagesathi-icon') === true,
                'video_surface' => $processor->has_class('pagesathi-wrapper') === true,
            ];
            if (!in_array($tag, $void, true) && !in_array($tag, $atomic, true)
                && !($nodes[$ordinal]['foreign'] && $processor->has_self_closing_flag())) {
                $stack[] = $ordinal;
            }
        }
        if ($processor->paused_at_incomplete_token() || $stack !== []) {
            return [[], 'Incomplete/unclosed native HTML fragment; no class decoration performed.'];
        }
        return [$nodes, null];
    }

    private static function select(string $family, array $nodes): array
    {
        $matches = [];
        foreach ($nodes as $key => $node) {
            if ($node['blocked']) { continue; }
            $match = ($family === 'heading' && $node['heading'] && in_array($node['tag'], ['H1','H2','H3','H4','H5','H6','DIV','SPAN','P'], true))
                || ($family === 'button' && $node['button'] && in_array($node['tag'], ['A','BUTTON'], true))
                || ($family === 'image' && $node['tag'] === 'IMG' && !$node['caption'])
                || ($family === 'container' && $node['container'])
                || ($family === 'map' && $node['tag'] === 'IFRAME' && $node['parent'] !== null && $nodes[$node['parent']]['map_wrapper'])
                || ($family === 'divider' && $node['tag'] === 'SPAN' && $node['divider_separator'] && $node['parent'] !== null && $nodes[$node['parent']]['divider_wrapper'])
                || ($family === 'icon' && in_array($node['tag'], ['A','DIV'], true) && $node['icon_surface'] && $node['parent'] !== null && $nodes[$node['parent']]['icon_wrapper'])
                || ($family === 'video' && $node['tag'] === 'DIV' && $node['video_surface']);
            if ($match) { $matches[] = $key; }
        }
        if ($matches === []) { return [[], null]; }
        $depth = min(array_map(static fn(int $key): int => $nodes[$key]['depth'], $matches));
        $matches = array_values(array_filter($matches, static fn(int $key): bool => $nodes[$key]['depth'] === $depth));
        if (count($matches) !== 1) { return [[], 'Multiple owning native targets at the same depth; no decoration performed.']; }
        $owner = $matches[0];
        $selected = ['content-classes' => $owner];
        if ($family === 'container') {
            $inners = [];
            foreach ($nodes as $key => $node) {
                if ($node['parent'] === $owner && $node['inner'] && !$node['blocked']) { $inners[] = $key; }
            }
            if (count($inners) > 1) { return [[], 'Multiple direct e-con-inner layout surfaces; no decoration performed.']; }
            if ($inners !== []) { $selected['content-classes'] = $inners[0]; }
        } elseif ($family === 'image') {
            $ancestor = $nodes[$owner]['parent'];
            while ($ancestor !== null && $nodes[$ancestor]['tag'] !== 'FIGURE') { $ancestor = $nodes[$ancestor]['parent']; }
            if ($ancestor !== null) {
                $captions = [];
                foreach ($nodes as $key => $node) {
                    if ($node['parent'] === $ancestor && $node['tag'] === 'FIGCAPTION' && !$node['blocked']) { $captions[] = $key; }
                }
                if (count($captions) > 1) { return [[], 'Multiple captions for the owning native figure; no decoration performed.']; }
                if ($captions !== []) { $selected['caption-classes'] = $captions[0]; }
            }
        }
        return [$selected, null];
    }
}
