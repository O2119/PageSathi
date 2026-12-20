<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

/** A projection contract, not a renderer or an installed plugin. */
final class Schema
{
    public const VERSION = '1.2.0';
    public const PROFILE_VERSION = '1.1.0';
    public const LEGACY_VERSION = '1.0.0';
    public const SUPPORTED_VERSIONS = ['1.0.0', '1.1.0', '1.2.0'];
    public const FOUNDATION_FAMILIES = ['heading', 'button', 'image', 'container'];
    public const FAMILIES = ['heading', 'button', 'image', 'container', 'map', 'divider', 'video', 'icon', 'tabs', 'accordion', 'list', 'carousel', 'form', 'background-video', 'collection-loop', 'component', 'rich-text'];

    public static function versionForFamily(string $family): string
    {
        return StructuralCatalog::hasFamily($family) ? self::VERSION
            : (in_array($family, self::FOUNDATION_FAMILIES, true) ? self::LEGACY_VERSION : self::PROFILE_VERSION);
    }

    public static function versionForNative(string $family, string $engine, array $native): string
    {
        return !StructuralCatalog::hasFamily($family) && $engine === 'atomic' && TargetChannels::fromNative($native, $family) !== []
            ? self::PROFILE_VERSION : self::versionForFamily($family);
    }

    public static function assertValue($value, int $depth = 0): void
    {
        if ($depth > 100) {
            throw new \InvalidArgumentException('Payload exceeds 100 levels (or contains a cycle).');
        }
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                if (\ReflectionReference::fromArrayElement($value, $key) !== null) {
                    throw new \InvalidArgumentException('PHP references/cycles are not supported; pass a value tree.');
                }
                self::assertValue($child, $depth + 1);
            }
        } elseif (!is_null($value) && !is_scalar($value)) {
            throw new \InvalidArgumentException('Use PHP arrays/scalars/null; objects and resources are not supported.');
        } elseif (is_float($value) && !is_finite($value)) {
            throw new \InvalidArgumentException('Non-finite numbers are not supported.');
        }
    }

    public static function adapter(string $engine): NativeAdapter
    {
        if ($engine === 'classic') {
            return new ClassicAdapter();
        }
        if ($engine === 'atomic') {
            return new AtomicAdapter();
        }
        throw new \InvalidArgumentException(esc_html( 'Unknown engine: ' . $engine ));
    }

    /** Paths are arrays, so dots/slashes in native keys are never interpreted. */
    public static function at(array $data, array $path, bool &$found)
    {
        $current = $data;
        foreach ($path as $key) {
            if (!is_array($current) || !array_key_exists($key, $current)) {
                $found = false;
                return null;
            }
            $current = $current[$key];
        }
        $found = true;
        return $current;
    }

    public static function set(array &$data, array $path, $value): void
    {
        $target =& $data;
        foreach ($path as $key) {
            $target =& $target[$key];
        }
        $target = $value;
    }

    public static function remove(array &$data, array $path): void
    {
        $last = array_pop($path);
        $target =& $data;
        foreach ($path as $key) {
            $target =& $target[$key];
        }
        unset($target[$last]); // Keep empty parents and envelope metadata.
    }

    public static function isBindingType(string $type): bool
    {
        return in_array($type, ['dynamic', 'overridable'], true)
            || strpos($type, 'global-') === 0;
    }

    public static function references(array $data, array $path = []): array
    {
        $refs = [];
        foreach ($data as $key => $value) {
            $here = array_merge($path, [$key]);
            if (in_array($key, ['__dynamic__', '__globals__'], true)) {
                $refs[] = ['path' => $here, 'kind' => $key, 'native' => $value];
            }
            if (is_array($value)) {
                $type = $value['$$type'] ?? null;
                if (is_string($type) && self::isBindingType($type)) {
                    $refs[] = ['path' => $here, 'kind' => $type, 'native' => $value];
                }
                $refs = array_merge($refs, self::references($value, $here));
            }
        }
        return $refs;
    }
}
