<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

/** Saved typed class props only. This class never resolves IDs, deduplicates or generates CSS. */
final class TargetChannels
{
    public static function fromNative(array $native, string $family): array
    {
        $props = ['content-classes'=>'content'];
        if ($family === 'image') { $props['caption-classes'] = 'caption'; }
        $channels = [];
        foreach ($props as $prop => $renderScope) {
            $found = false; $raw = Schema::at($native, ['settings',$prop], $found);
            if (!$found) { continue; }
            $state = 'opaque';
            if (is_array($raw) && is_string($raw['$$type'] ?? null) && Schema::isBindingType($raw['$$type'])) {
                $state = 'bound';
            } elseif (is_array($raw) && ($raw['$$type'] ?? null) === 'classes'
                && is_array($raw['value'] ?? null) && array_values($raw['value']) === $raw['value']
                && count(array_filter($raw['value'], 'is_string')) === count($raw['value'])
                && (!array_key_exists('disabled', $raw) || $raw['disabled'] === false)) {
                $state = 'literal';
            }
            $type = ($native['elType'] ?? null) === 'widget' ? ($native['widgetType'] ?? null) : ($native['elType'] ?? null);
            $channels[$prop] = [
                'path'=>['settings',$prop], 'native'=>$raw,
                'storage_scope'=>'shell', 'render_scope'=>$renderScope,
                'provenance'=>['engine'=>'atomic','native_type'=>$type,'native_prop'=>$prop,'element_id'=>$native['id'] ?? null],
                'state'=>$state, 'resolution'=>'unresolved-native-class-ids',
                'resolved_classnames'=>null, 'writable'=>false,
            ];
        }
        return $channels;
    }
}
