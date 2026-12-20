<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

final class AtomicAdapter extends NativeAdapter
{
    public function engine(): string { return 'atomic'; }

    /**
     * @internal Scoped read view for a verified parent composite root. No aliasing to
     * e-heading/e-image: shell tags/links/attributes never become content targets.
     * Parent-specific schema enums and all shell writes are intentionally unresolved.
     */
    public function compositionShellView(array $native, ?string $family = null, bool $includeTargetChannels = true): array
    {
        Schema::assertValue($native);
        $common = [
            'tag' => $this->typed($native, [['tag', 'string']], 'string'),
            'link.url' => $this->typed($native, [['link', 'link'], ['destination', 'url']], 'string'),
            'link.new_window' => $this->typed($native, [['link', 'link'], ['isTargetBlank', 'boolean']], 'boolean'),
            'css.id' => $this->typed($native, [['_cssid', 'string']], 'string'),
            'classes' => $this->typed($native, [['classes', 'classes']], 'class-list'),
        ];
        $channels = [];
        foreach ([
            'settings' => ['settings'], 'styles' => ['styles'],
            'classes' => ['settings', 'classes'], 'attributes' => ['settings', 'attributes'],
            'variables' => ['variables'],
            'interactions' => ['interactions'], 'editor_settings' => ['editor_settings'],
        ] as $name => $path) {
            $found = false;
            $value = Schema::at($native, $path, $found);
            if ($found) { $channels[$name] = ['path' => $path, 'native' => $value]; }
        }
        if ($includeTargetChannels && $family !== null) {
            $channels = array_merge($channels, TargetChannels::fromNative($native, $family));
        }
        return ['common' => $common, 'channels' => $channels];
    }

    protected function identify(array $native): array
    {
        $map = ['e-heading' => 'heading', 'e-button' => 'button', 'e-image' => 'image'];
        $type = $native['widgetType'] ?? null;
        if (($native['elType'] ?? null) === 'widget' && is_string($type) && isset($map[$type])) {
            return [$type, $map[$type]];
        }
        $type = $native['elType'] ?? null;
        if (in_array($type, ['e-div-block', 'e-flexbox', 'e-grid'], true) && empty($native['widgetType'])) {
            return [$type, 'container'];
        }
        return FamilyRegistry::identify('atomic', $native);
    }

    protected function fields(array $native, string $family, string $type): array
    {
        if (StructuralCatalog::hasFamily($family)) {
            return StructuralFields::atomic($type,
                function (array $steps, string $format) use ($native): array {
                    return $this->typed($native, $steps, $format);
                });
        }
        if (!in_array($family, Schema::FOUNDATION_FAMILIES, true)) {
            return RemainingFields::atomic($native, $family, $type,
                function (array $steps, string $format, bool $write = false, ?array $allowed = null) use ($native): array {
                    return $this->typed($native, $steps, $format, $write, $allowed);
                });
        }
        $fields = [];
        if (in_array($family, ['heading', 'button'], true)) {
            $fields['content'] = $this->typed($native,
                [[$family === 'heading' ? 'title' : 'text', 'escaped-html']], 'string', true);
        }
        if ($family !== 'image') {
            $allowed = null;
            if ($family === 'heading') {
                $allowed = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'span'];
            } elseif ($family === 'container') {
                $allowed = ['div', 'header', 'section', 'article', 'aside', 'footer', 'a', 'button'];
                if ($type !== 'e-grid') {
                    $allowed = array_merge($allowed, ['main', 'nav']);
                }
            }
            // Button's tag has no enum; changing it may interact with Html_Tag_Computer.
            $fields['tag'] = $this->typed($native, [['tag', 'string']], 'string', $family !== 'button', $allowed);
        }
        $fields['link.url'] = $this->typed($native, [['link', 'link'], ['destination', 'url']], 'string', true);
        $fields['link.new_window'] = $this->typed($native, [['link', 'link'], ['isTargetBlank', 'boolean']], 'boolean');
        if ($family === 'image') {
            $base = [['image', 'image'], ['src', 'image-src']];
            $fields['image.url'] = $this->typed($native, array_merge($base, [['url', 'url']]), 'string');
            $fields['image.attachment_id'] = $this->typed($native, array_merge($base, [['id', 'image-attachment-id']]), 'attachment-id');
            $fields['image.alt'] = $this->typed($native, array_merge($base, [['alt', 'string']]), 'string');
            $fields['image.size'] = $this->typed($native, [['image', 'image'], ['size', 'string']], 'string');
        }
        $fields['css.id'] = $this->typed($native, [['_cssid', 'string']], 'string', true);
        $fields['classes'] = $this->typed($native, [['classes', 'classes']], 'class-list');
        return $fields;
    }

    /** Walk only verified envelopes; never unwrap dynamic/global/overridable/query values. */
    private function typed(array $native, array $steps, string $format, bool $write = false, ?array $allowed = null): array
    {
        $path = ['settings'];
        foreach ($steps as [$key, $type]) {
            $path[] = $key;
            $found = false;
            $node = Schema::at($native, $path, $found);
            $field = $this->field($native, array_merge($path, ['value']), $format, $write, $allowed);
            if (!$found) {
                return $this->block($field, 'absent', 'No stored prop; native defaults have not been resolved.');
            }
            if (is_array($node) && is_string($node['$$type'] ?? null) && Schema::isBindingType($node['$$type'])) {
                return $this->block($field, 'bound', 'Unresolved Atomic ' . $node['$$type'] . ' prop.');
            }
            if (!is_array($node) || ($node['$$type'] ?? null) !== $type || !array_key_exists('value', $node)) {
                return $this->block($field, 'opaque', 'Unexpected native prop envelope; expected ' . $type . '.');
            }
            if (array_key_exists('disabled', $node) && $node['disabled'] !== false) {
                return $this->block($field, 'opaque', 'Disabled prop is not an effective literal.');
            }
            $path[] = 'value';
        }
        return $this->field($native, $path, $format, $write, $allowed);
    }

    protected function channelPaths(string $family): array
    {
        return [
            'children' => ['elements'], 'settings' => ['settings'],
            'styles' => ['styles'], 'classes' => ['settings', 'classes'],
            'interactions' => ['interactions'], 'editor_settings' => ['editor_settings'],
        ];
    }
}
