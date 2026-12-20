<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

/** Native identity/capability map only. No parent root IDs or element registrations. */
final class FamilyRegistry
{
    public static function all(): array
    {
        $out = [];
        foreach ([
            'classic' => ['heading'=>'heading','button'=>'button','image'=>'image','container'=>'container',
                'google_maps'=>'map','divider'=>'divider','video'=>'video','icon'=>'icon',
                'tabs'=>'tabs','nested-tabs'=>'tabs','accordion'=>'accordion','nested-accordion'=>'accordion'],
            'atomic' => ['e-heading'=>'heading','e-button'=>'button','e-image'=>'image',
                'e-div-block'=>'container','e-flexbox'=>'container','e-grid'=>'container',
                'e-google-maps'=>'map','e-divider'=>'divider','e-youtube'=>'video','e-self-hosted-video'=>'video',
                'e-svg'=>'icon','e-tabs'=>'tabs','e-accordion'=>'accordion'],
        ] as $engine => $types) {
            foreach ($types as $type => $family) {
                $collection = in_array($family, ['tabs','accordion'], true);
                $out[$engine][$type] = [
                    'family'=>$family,
                    'elType'=>$type === 'container' || ($engine === 'atomic' && ($collection || $family === 'container')) ? $type : 'widget',
                    'widgetType'=>$type === 'container' || ($engine === 'atomic' && ($collection || $family === 'container')) ? null : $type,
                    'normalization'=>$collection ? 'read-only-native-collection' : 'guarded-native-fields',
                    'collection_read_only'=>$collection,
                    'native_creation'=>false, 'structural_rewrite'=>false, 'cross_engine_conversion'=>false,
                ];
            }
        }
        foreach (StructuralCatalog::all() as $engine=>$types) {
            $out[$engine] = array_merge($out[$engine], $types);
        }
        return $out;
    }

    public static function identify(string $engine, array $native): array
    {
        foreach (self::all()[$engine] ?? [] as $type => $definition) {
            if (($native['elType'] ?? null) !== $definition['elType']) { continue; }
            if (StructuralCatalog::hasFamily($definition['family']) && $definition['widgetType'] === null
                && array_key_exists('widgetType',$native) && $native['widgetType'] !== null && $native['widgetType'] !== '') { continue; }
            if ($definition['widgetType'] === null ? !empty($native['widgetType']) : ($native['widgetType'] ?? null) !== $type) { continue; }
            return [$type, $definition['family']];
        }
        throw new \InvalidArgumentException(esc_html( 'Unsupported ' . $engine . ' native element identity.' ));
    }

    public static function profile(string $engine, string $type, array $native): array
    {
        $definition = self::all()[$engine][$type] ?? null;
        if ($definition === null) { throw new \InvalidArgumentException('Unknown registered native variant.'); }
        $family = $definition['family'];
        if (StructuralCatalog::hasFamily($family)) { return $definition; }
        $variant = $type;
        $provider = $sourceMode = null;
        if ($engine === 'classic' && $family === 'video') {
            $provider = self::literalSetting($native, 'video_type');
            if (!in_array($provider, ['youtube','vimeo','dailymotion','hosted','videopress'], true)) { $provider = null; }
            $sourceMode = in_array($provider, ['hosted','videopress'], true) ? self::literalSetting($native, 'insert_url') : null;
            $variant = $provider ?? 'unresolved-provider';
            if (in_array($provider, ['hosted','videopress'], true)) {
                $variant .= $sourceMode === '' ? '-media' : ($sourceMode === 'yes' ? '-external' : '-unresolved-source');
            }
        } elseif ($family === 'video') {
            $provider = $type === 'e-youtube' ? 'youtube' : 'hosted';
            $variant = $provider;
        } elseif ($family === 'map') {
            $provider = 'google'; $variant = 'google';
        } elseif ($family === 'icon') {
            if ($engine === 'classic') {
                $selection = $native['settings']['selected_icon'] ?? null;
                $variant = self::hasBinding($native, 'selected_icon') ? 'bound' :
                    (!is_array($selection) ? 'unresolved' :
                    (($selection['library'] ?? null) === 'svg' && is_array($selection['value'] ?? null) ? 'svg-asset' :
                    (is_string($selection['library'] ?? null) && $selection['library'] !== '' && $selection['library'] !== 'svg'
                        && is_string($selection['value'] ?? null) ? 'font-icon' : 'unresolved')));
            } else {
                $svg = $native['settings']['svg'] ?? null;
                $branch = is_array($svg) ? ($svg['$$type'] ?? null) : null;
                $variant = is_string($branch) && Schema::isBindingType($branch) ? 'bound' :
                    ($branch === 'icon' ? 'font-icon' : ($branch === 'svg-src' ? 'svg-asset' : 'unresolved'));
                if (is_array($svg) && array_key_exists('disabled', $svg) && $svg['disabled'] !== false) { $variant = 'disabled'; }
            }
        } elseif ($family === 'divider') {
            if ($engine === 'classic') {
                $look = self::literalSetting($native, 'look');
                $style = self::literalSetting($native, 'style');
                $variant = $look === 'line_text' ? 'line-text' : ($look === 'line_icon' ? 'line-icon' :
                    ($look !== 'line' || !is_string($style) ? 'unresolved' :
                    (in_array($style, ['','solid','double','dotted','dashed'], true) ? 'plain-line' : 'pattern-line')));
            } else { $variant = 'plain-hr'; }
        }
        $structure = $definition['collection_read_only'] ? ($engine === 'atomic' ? 'atomic-compound-tree' :
            (strpos($type, 'nested-') === 0 ? 'repeater-and-index-paired-containers' : 'rich-text-repeater')) :
            ($definition['widgetType'] === null ? 'native-element' : 'native-widget');
        return array_merge($definition, [
            'variant'=>$variant, 'provider'=>$provider, 'source_mode'=>$sourceMode,
            'structure_model'=>$structure, 'write_policy'=>$definition['collection_read_only'] ? 'read-only-native-preservation' : 'existing-literal-string-leaves-only',
            'preservation'=>'complete-native-payload-including-inactive-settings-extensions-and-children',
        ]);
    }

    public static function literalSetting(array $native, string $key): ?string
    {
        $value = $native['settings'][$key] ?? null;
        return is_string($value) && !self::hasBinding($native, $key) ? $value : null;
    }

    public static function hasBinding(array $native, string $key): bool
    {
        foreach (['__dynamic__','__globals__'] as $kind) {
            $found = false; $bindings = Schema::at($native, ['settings',$kind], $found);
            if ($found && (!is_array($bindings) || array_key_exists($key, $bindings))) { return true; }
        }
        return false;
    }
}
