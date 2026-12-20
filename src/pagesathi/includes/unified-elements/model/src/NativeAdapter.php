<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

abstract class NativeAdapter
{
    abstract public function engine(): string;
    /** @return array{0:string,1:string} native type and canonical family */
    abstract protected function identify(array $native): array;
    abstract protected function fields(array $native, string $family, string $type): array;
    abstract protected function channelPaths(string $family): array;

    final public function read(array $native, array $source = []): ElementDto
    {
        return ElementDto::read($this->engine(), $native, $source);
    }

    /** @internal ElementDto is the public construction boundary. */
    final public function project(array $native, array $source, ?string $requestedVersion = null): array
    {
        Schema::assertValue($native);
        Schema::assertValue($source);
        [$type, $family] = $this->identify($native);
        $version = $requestedVersion ?? Schema::versionForNative($family, $this->engine(), $native);
        if (!in_array($version, Schema::SUPPORTED_VERSIONS, true)
            || ($version === Schema::LEGACY_VERSION && !in_array($family, Schema::FOUNDATION_FAMILIES, true))) {
            throw new \InvalidArgumentException('Schema version does not support this native family.');
        }
        if (StructuralCatalog::hasFamily($family) !== ($version === Schema::VERSION)) {
            throw new \InvalidArgumentException('New read-only families require v1.2; existing families retain v1.0/v1.1.');
        }
        $common = $this->fields($native, $family, $type);
        $unmapped = $native;
        $readable = $writable = [];
        foreach ($common as $key => $field) {
            if ($field['state'] === 'literal') {
                $readable[] = $key;
                Schema::remove($unmapped, $field['path']);
            }
            if ($field['writable']) {
                $writable[] = $key;
            }
        }
        $channels = [];
        foreach (array_merge($this->channelPaths($family), StructuralCatalog::channelPaths($this->engine(), $type)) as $name => $path) {
            $found = false;
            $value = Schema::at($native, $path, $found);
            if ($found) {
                $channels[$name] = ['path' => $path, 'native' => $value];
            }
        }
        if ($version === Schema::PROFILE_VERSION && $this->engine() === 'atomic') {
            $channels = array_merge($channels, TargetChannels::fromNative($native, $family));
        }
        $dto = [
            'schema_version' => $version,
            'family' => $family,
            'provenance' => [
                'engine' => $this->engine(), 'native_type' => $type,
                'source' => $source, // Caller label only; not inferred license/runtime capability.
            ],
            'common' => $common,
            'channels' => $channels,
            'references' => Schema::references($native),
            'capabilities' => [
                'round_trip' => 'strict-php-array-value',
                'canonical_read' => $readable,
                'canonical_write' => $writable,
                'preserved_channels' => array_keys($channels),
                'cross_engine_write' => false,
                'runtime_feature_union' => false,
            ],
            'native' => $native,
            'unmapped' => $unmapped,
        ];
        if ($dto['schema_version'] !== Schema::LEGACY_VERSION) {
            $profile = FamilyRegistry::profile($this->engine(), $type, $native);
            $dto['provenance']['variant'] = $profile['variant'];
            $dto['capabilities']['native_profile'] = $profile;
            $dto['capabilities']['target_channels'] = array_keys($version === Schema::PROFILE_VERSION && $this->engine() === 'atomic' ? TargetChannels::fromNative($native, $family) : []);
        }
        return $dto;
    }

    /**
     * No changes: strict native round trip. Changes: all-or-nothing literal leaf edits.
     * Missing fields are deliberately not synthesized. No cross-engine export.
     */
    final public function write(ElementDto $dto, array $changes = []): array
    {
        Schema::assertValue($changes);
        $data = $dto->toArray();
        if ($data['provenance']['engine'] !== $this->engine()) {
            throw new \DomainException('Cross-engine write requires an explicit conversion policy.');
        }
        $native = $data['native'];
        foreach ($changes as $name => $value) {
            $field = $data['common'][$name] ?? null;
            if (!$field || !$field['writable'] || $field['state'] !== 'literal') {
                throw new \DomainException(esc_html( 'Unsupported or nonliteral write: ' . $name ));
            }
            if (!is_string($value)) {
                throw new \DomainException(esc_html( 'Writable fields require strings: ' . $name ));
            }
            if ($field['allowed_values'] !== null && !in_array($value, $field['allowed_values'], true)) {
                throw new \DomainException(esc_html( 'Value outside native tag enum: ' . $name ));
            }
            Schema::set($native, $field['path'], $value);
        }
        // No mutation escapes if a later change fails validation.
        return $native;
    }

    protected function field(array $native, array $path, string $format, bool $write = false, ?array $allowed = null): array
    {
        $found = false;
        $value = Schema::at($native, $path, $found);
        $valid = $found && (
            ($format === 'string' && is_string($value))
            || ($format === 'boolean' && is_bool($value))
            || ($format === 'native-number' && (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))))
            || ($format === 'native-switcher' && in_array($value, ['', 'yes'], true))
            || ($format === 'attachment-id' && (is_int($value) || (is_string($value) && preg_match('/^[0-9]+$/D', $value) === 1)))
            || ($format === 'class-list' && is_array($value) && array_values($value) === $value
                && count(array_filter($value, 'is_string')) === count($value))
        );
        return [
            'state' => !$found ? 'absent' : ($valid ? 'literal' : 'opaque'),
            'value' => $valid ? $value : null,
            'path' => $path,
            'format' => $format,
            'writable' => $valid && $write && ($allowed === null || in_array($value, $allowed, true)),
            'allowed_values' => $allowed,
        ];
    }

    protected function block(array $field, string $state, string $reason): array
    {
        $field['state'] = $state;
        $field['value'] = null;
        $field['writable'] = false;
        $field['reason'] = $reason;
        return $field;
    }
}
