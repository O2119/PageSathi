<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

final class ClassicAdapter extends NativeAdapter
{
    public function engine(): string { return 'classic'; }

    protected function identify(array $native): array
    {
        if (($native['elType'] ?? null) === 'container' && empty($native['widgetType'])) {
            return ['container', 'container'];
        }
        $type = $native['widgetType'] ?? null;
        if (($native['elType'] ?? null) === 'widget' && in_array($type, ['heading', 'button', 'image'], true)) {
            return [$type, $type];
        }
        return FamilyRegistry::identify('classic', $native);
    }

    protected function fields(array $native, string $family, string $type): array
    {
        if (StructuralCatalog::hasFamily($family)) {
            return StructuralFields::classic($type,
                function (array $path, string $format) use ($native): array {
                    return $this->flat($native, $path, $format);
                });
        }
        if (!in_array($family, Schema::FOUNDATION_FAMILIES, true)) {
            return RemainingFields::classic($native, $family, $type,
                function (array $path, string $format, bool $write = false, ?array $allowed = null) use ($native): array {
                    return $this->flat($native, $path, $format, $write, $allowed);
                });
        }
        $fields = [];
        if (in_array($family, ['heading', 'button'], true)) {
            $fields['content'] = $this->flat($native, [$family === 'heading' ? 'title' : 'text'], 'string', true);
        }
        if ($family === 'heading') {
            $fields['tag'] = $this->flat($native, ['header_size'], 'string', true,
                ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p']);
        } elseif ($family === 'button' && is_array($native['settings'] ?? null) && array_key_exists('ps_button_tag', $native['settings'])) {
            $fields['tag'] = $this->flat($native, ['ps_button_tag'], 'string', true, ['a', 'button', 'auto']);
        } elseif ($family === 'container') {
            // The native container HTML_TAG control is open-ended; don't impose Atomic's enum.
            $fields['tag'] = $this->flat($native, ['html_tag'], 'string');
        }
        $fields['link.url'] = $this->flat($native, ['link', 'url'], 'string', true);
        $fields['link.new_window'] = $this->flat($native, ['link', 'is_external'], 'boolean');
        // The URL control's native unchecked default is an empty string.
        $flag = $this->flat($native, ['link', 'is_external'], 'string');
        if ($flag['state'] === 'literal' && $flag['value'] === '') {
            $fields['link.new_window'] = array_merge($flag, ['value' => false, 'format' => 'boolean']);
        }
        if ($family === 'image' && ($native['settings']['link_to'] ?? null) !== 'custom') {
            foreach (['link.url', 'link.new_window'] as $key) {
                $fields[$key] = $this->block($fields[$key], 'opaque', 'Classic image link requires explicit link_to=custom.');
            }
        }
        if ($family === 'container' && ($native['settings']['html_tag'] ?? null) !== 'a') {
            foreach (['link.url', 'link.new_window'] as $key) {
                $fields[$key] = $this->block($fields[$key], 'opaque', 'Classic container link requires explicit html_tag=a.');
            }
        }
        if ($family === 'image') {
            $fields['image.url'] = $this->flat($native, ['image', 'url'], 'string');
            $fields['image.attachment_id'] = $this->flat($native, ['image', 'id'], 'attachment-id');
            $fields['image.size'] = $this->flat($native, ['image_size'], 'string');
            if (($native['settings']['ps_image_alt_override'] ?? null) === 'yes') {
                $fields['image.alt'] = $this->flat($native, ['ps_image_alt'], 'string', true);
            }
        }
        $fields['css.id'] = $this->flat($native, ['_element_id'], 'string', true);
        $classes = $this->flat($native, [$family === 'container' ? 'css_classes' : '_css_classes'], 'string');
        if ($classes['state'] === 'literal') {
            $classes['value'] = preg_split('/\s+/', trim($classes['value']), -1, PREG_SPLIT_NO_EMPTY);
            $classes['format'] = 'class-tokens'; // View only: whitespace stays in native.
        }
        $fields['classes'] = $classes;
        return $fields;
    }

    private function flat(array $native, array $relative, string $format, bool $write = false, ?array $allowed = null): array
    {
        $field = $this->field($native, array_merge(['settings'], $relative), $format, $write, $allowed);
        foreach (['__dynamic__', '__globals__'] as $key) {
            $found = false;
            $bindings = Schema::at($native, ['settings', $key], $found);
            if ($found && (!is_array($bindings) || array_key_exists($relative[0], $bindings))) {
                return $this->block($field, 'bound', 'Classic ' . $key . ' binding is unresolved.');
            }
        }
        return $field;
    }

    protected function channelPaths(string $family): array
    {
        return [
            'children' => ['elements'], 'settings' => ['settings'],
            'classes' => ['settings', $family === 'container' ? 'css_classes' : '_css_classes'],
            'dynamic' => ['settings', '__dynamic__'], 'globals' => ['settings', '__globals__'],
            'interactions' => ['interactions'], 'styles' => ['styles'],
        ];
    }
}
