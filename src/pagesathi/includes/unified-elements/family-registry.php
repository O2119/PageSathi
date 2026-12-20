<?php
declare(strict_types=1);
namespace PageSathi\UnifiedElements;

if (!defined('ABSPATH')) { exit; }

/** Owned root identity and native content identity are separate contracts. */
final class Family_Registry
{
    public static function all(): array
    {
        return [
            'heading' => self::spec('heading', 'Heading', 'Heading', 'eicon-t-letter', 'widget', 'heading', 'PageSathi\\Widget_Heading', true, 'Heading_Content',
                ['__globals__' => ['title_color' => '', 'typography_typography' => '']]),
            'button' => self::spec('button', 'Button', 'Button', 'eicon-button', 'widget', 'button', 'PageSathi\\Widget_Button', true, 'Button_Content',
                ['ps_button_tag' => 'auto', 'link' => ['url' => '']]),
            'image' => self::spec('image', 'Image', 'Image', 'eicon-image', 'widget', 'image', 'PageSathi\\Widget_Image', true, 'Image_Content'),
            'container' => self::spec('container', 'Container', 'Container', 'eicon-container', 'container', null, 'PageSathi\\Includes\\Elements\\Container', true, 'Container_Content',
                ['content_width' => 'full', 'flex_direction' => 'column']),
            'map' => self::spec('map', 'Map', 'Map', 'eicon-google-maps', 'widget', 'google_maps', 'PageSathi\\Widget_Google_Maps', true, 'Map_Content'),
            'divider' => self::spec('divider', 'Divider', 'Divider', 'eicon-divider', 'widget', 'divider', 'PageSathi\\Widget_Divider', true),
            'icon' => self::spec('icon', 'Icon', 'Icon', 'eicon-icon', 'widget', 'icon', 'PageSathi\\Widget_Icon', true),
            'video' => self::spec('video', 'Video', 'Video player', 'eicon-video-camera', 'widget', 'video', 'PageSathi\\Widget_Video', true),
        ];
    }

    private static function spec(string $family, string $class, string $title, string $icon, string $elType, ?string $widgetType,
        string $nativeClass, bool $contentTarget = false, ?string $adapter = null, array $settings = []): array
    {
        return [
            'family' => $family, 'root_type' => 'ps-' . $family,
            'class' => __NAMESPACE__ . '\\' . $class, 'title' => $title, 'icon' => $icon,
            'content_type' => $widgetType ?? $elType, 'content_spec' => ['elType' => $elType, 'widgetType' => $widgetType],
            'native_class' => $nativeClass, 'adapter' => $adapter,
            'keywords' => [
                'map' => ['google', 'map', 'embed', 'location'],
                'divider' => ['divider', 'hr', 'line', 'border'],
                'icon' => ['icon'],
                'video' => ['video', 'player', 'embed', 'youtube', 'vimeo', 'dailymotion', 'videopress'],
            ][$family] ?? [$family],
            'default_settings' => $settings, 'content_target' => $contentTarget,
            'clear_implicit_globals' => in_array($family, ['heading','button','image','container'], true),
            'navigator_content_visible' => $elType === 'container',
            // New families use native Content/Style/Advanced and typed shell styles.
            // A semantic Content target requires its own reviewed HTML/CSS decoration.
            'picker_default_visible' => true,
        ];
    }

    public static function get(string $family): array
    {
        $all = self::all();
        if (!isset($all[$family])) { throw new \InvalidArgumentException(esc_html( 'Unknown unified family: ' . $family )); }
        return $all[$family];
    }

    public static function fromRoot(string $type): ?array
    {
        foreach (self::all() as $spec) { if ($spec['root_type'] === $type) { return $spec; } }
        return null;
    }

    public static function fromNative(array $child): ?array
    {
        foreach (self::all() as $spec) { if (self::matches($spec, $child)) { return $spec; } }
        return null;
    }

    public static function matches(array $spec, array $child): bool
    {
        return ($child['elType'] ?? null) === $spec['content_spec']['elType']
            && ($spec['content_spec']['elType'] === 'container'
                ? empty($child['widgetType']) : ($child['widgetType'] ?? null) === $spec['content_spec']['widgetType']);
    }

    /** Native buildElement assigns unique IDs recursively. Never mint IDs here. */
    public static function defaultChild(string $family): array
    {
        $spec = self::get($family);
        return $spec['content_spec'] + ['settings' => $spec['default_settings'], 'elements' => [], 'isLocked' => true];
    }

    public static function classes(): array
    {
        return array_column(self::all(), 'class');
    }
}
