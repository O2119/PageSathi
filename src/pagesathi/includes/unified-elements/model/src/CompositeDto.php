<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

/**
 * Parent Atomic shell + native Classic compatibility child, explicitly scoped.
 * This helper never creates native children, assigns IDs, or edits shell props.
 */
final class CompositeDto implements \JsonSerializable
{
    public const VERSION = '1.1.0';
    public const LEGACY_VERSION = '1.0.0';
    private array $data;

    private function __construct(array $data) { $this->data = $data; }

    /**
     * The parent creates the shell and assigns IDs. Exactly one compatibility
     * child is the first raw child, at elements[0]; never search or reorder.
     */
    public static function toCommonDTO(array $root, array $source = [], ?string $requestedVersion = null): self
    {
        Schema::assertValue($root);
        Schema::assertValue($source);
        [$type, $family] = self::identifyRoot($root);
        $targetChannels = TargetChannels::fromNative($root, $family);
        $foundation = in_array($family, Schema::FOUNDATION_FAMILIES, true);
        $version = $requestedVersion ?? ($foundation && $targetChannels === [] ? self::LEGACY_VERSION : self::VERSION);
        if (!in_array($version, [self::LEGACY_VERSION,self::VERSION], true)) {
            throw new \InvalidArgumentException('Unsupported composition version.');
        }
        if (!$foundation && $version === self::LEGACY_VERSION) {
            throw new \InvalidArgumentException('Remaining composite families require schema v1.1.');
        }
        if (!is_string($root['id'] ?? null) || $root['id'] === '') {
            throw new \InvalidArgumentException('The parent must assign the shell id before normalization.');
        }
        if (!is_array($root['elements'] ?? null) || array_key_first($root['elements']) !== 0
            || !is_array($root['elements'][0] ?? null)) {
            throw new \InvalidArgumentException('Missing first native Classic compatibility child at elements[0].');
        }
        $path = ['elements', 0];
        $child = $root['elements'][0];
        $rootSpec = self::registeredRootSpec($type);
        if ($rootSpec !== null && !\PageSathi\UnifiedElements\Family_Registry::matches($rootSpec, $child)) {
            throw new \InvalidArgumentException('Compatibility child does not match the parent-owned root specification.');
        }
        if (!is_string($child['id'] ?? null) || $child['id'] === '') {
            throw new \InvalidArgumentException('The parent must assign the native compatibility child id.');
        }
        $contentSlot = ['path' => $path, 'id' => $child['id']];
        foreach ($root['elements'] as $index => $sibling) {
            if ($index !== 0 && is_array($sibling)
                && ($version === self::LEGACY_VERSION ? self::isClassicFoundation($sibling) : self::isClassicCandidate($sibling))) {
                throw new \InvalidArgumentException('Multiple immediate Classic compatibility candidates; retain only the first content slot.');
            }
        }
        if (self::countId($root, $root['id']) !== 1 || self::countId($root, $contentSlot['id']) !== 1) {
            throw new \InvalidArgumentException('Shell and content-slot IDs must be distinct and unique in this element tree.');
        }
        $legacy = (new ClassicAdapter())->read($child, $source);
        $content = $legacy->toArray();
        if ($content['family'] !== $family) {
            throw new \InvalidArgumentException('Classic content family does not match the parent shell family.');
        }
        $shell = (new AtomicAdapter())->compositionShellView($root, $family, $version === self::VERSION);
        $shell['provenance'] = ['engine' => 'atomic', 'native_type' => $type, 'source' => $source];
        $shellReads = [];
        $unmapped = $root;
        foreach ($shell['common'] as $name => $field) {
            if ($field['state'] === 'literal') {
                $shellReads[] = $name;
                Schema::remove($unmapped, $field['path']);
            }
        }
        foreach ($content['common'] as $field) {
            if ($field['state'] === 'literal') {
                Schema::remove($unmapped, array_merge($path, $field['path']));
            }
        }
        $shell['capabilities'] = [
            'canonical_read' => $shellReads, 'canonical_write' => [],
            'preserved_channels' => array_keys($shell['channels']),
            'schema_validation' => 'recognized-envelope-shapes-only',
        ];
        return new self([
            'schema_version' => $version,
            'kind' => 'unified-composite', 'family' => $family,
            'provenance' => ['engine' => 'unified-composite', 'native_type' => $type, 'source' => $source],
            'contentSlot' => ['path' => $path, 'id' => $contentSlot['id']],
            'scopes' => ['shell' => $shell, 'content' => $content],
            'raw_children' => ['path' => ['elements'], 'native' => $root['elements']],
            'references' => Schema::references($root),
            'capabilities' => [
                'round_trip' => 'strict-php-array-value',
                'canonical_write' => ['shell' => [], 'content' => $content['capabilities']['canonical_write']],
                'id_generation' => false, 'native_child_creation' => false,
                'runtime_feature_union' => false,
            ],
            'native' => $root, 'unmapped' => $unmapped,
        ]);
    }

    public static function fromArray(array $data): self
    {
        if (!in_array($data['schema_version'] ?? null, [self::LEGACY_VERSION,self::VERSION], true) || ($data['kind'] ?? null) !== 'unified-composite'
            || !is_array($data['native'] ?? null) || !is_array($data['contentSlot'] ?? null)
            || !is_array($data['provenance']['source'] ?? null)) {
            throw new \InvalidArgumentException('Invalid composition envelope or unsupported composition version.');
        }
        $dto = self::toCommonDTO($data['native'], $data['provenance']['source'], $data['schema_version']);
        if ($dto->toArray() !== $data) {
            throw new \InvalidArgumentException('Composition projection differs from native data; use explicit scoped changes.');
        }
        return $dto;
    }

    public function toArray(): array { return $this->data; }
    public function jsonSerialize(): array { return $this->data; }

    /** A scope is mandatory. path is scope-relative; root_path is always absolute. */
    public function field(string $scope, string $name): array
    {
        if (!isset($this->data['scopes'][$scope]['common'][$name])) {
            throw new \InvalidArgumentException(esc_html( 'Unknown scoped field: ' . $scope . '/' . $name ));
        }
        $field = $this->data['scopes'][$scope]['common'][$name];
        return array_merge($field, [
            'scope' => $scope,
            'root_path' => array_merge($scope === 'content' ? $this->data['contentSlot']['path'] : [], $field['path']),
        ]);
    }

    /** Example: ['content' => ['content' => 'New title', 'tag' => 'h3']]. */
    public function write(array $changes = []): array
    {
        Schema::assertValue($changes);
        foreach ($changes as $scope => $fields) {
            if (!in_array($scope, ['shell', 'content'], true) || !is_array($fields)) {
                throw new \DomainException('Composition writes require explicit shell/content scopes.');
            }
            if ($scope === 'shell' && $fields !== []) {
                throw new \DomainException('Shell writes require the parent wrapper PropsSchema and native write path.');
            }
        }
        $root = $this->data['native'];
        if (($changes['content'] ?? []) !== []) {
            $child = (new ClassicAdapter())->write(ElementDto::fromArray($this->data['scopes']['content']), $changes['content']);
            Schema::set($root, $this->data['contentSlot']['path'], $child);
        }
        return $root;
    }

    private static function identifyRoot(array $root): array
    {
        $map = ['ps-heading' => 'heading', 'ps-button' => 'button', 'ps-image' => 'image', 'ps-container' => 'container'];
        $type = $root['elType'] ?? null;
        if (is_string($type) && empty($root['widgetType'])) {
            $spec = self::registeredRootSpec($type);
            if ($spec !== null && in_array($spec['family'] ?? null,
                ['heading','button','image','container','map','divider','video','icon'], true)) {
                return [$type, $spec['family']];
            }
        }
        if (is_string($type) && isset($map[$type]) && empty($root['widgetType'])) {
            return [$type, $map[$type]];
        }
        throw new \InvalidArgumentException('Unsupported parent composite root identity.');
    }

    private static function registeredRootSpec(string $type): ?array
    {
        $registry = '\\PageSathi\\UnifiedElements\\Family_Registry';
        if (!class_exists($registry, false) || !method_exists($registry, 'fromRoot') || !method_exists($registry, 'matches')) {
            return null;
        }
        $spec = $registry::fromRoot($type);
        return is_array($spec) && ($spec['root_type'] ?? null) === $type && is_array($spec['content_spec'] ?? null) ? $spec : null;
    }

    private static function isClassicCandidate(array $element): bool
    {
        try { [, $family] = FamilyRegistry::identify('classic', $element); return !StructuralCatalog::hasFamily($family); }
        catch (\InvalidArgumentException $error) { return false; }
    }

    private static function countId(array $element, string $id): int
    {
        $count = ($element['id'] ?? null) === $id ? 1 : 0;
        foreach (is_array($element['elements'] ?? null) ? $element['elements'] : [] as $child) {
            if (is_array($child)) { $count += self::countId($child, $id); }
        }
        return $count;
    }

    private static function isClassicFoundation(array $element): bool
    {
        return (($element['elType'] ?? null) === 'widget'
                && in_array($element['widgetType'] ?? null, ['heading', 'button', 'image'], true))
            || (($element['elType'] ?? null) === 'container' && empty($element['widgetType']));
    }
}
