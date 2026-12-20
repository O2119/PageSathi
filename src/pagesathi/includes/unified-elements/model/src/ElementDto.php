<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

/** Immutable read projection. Edits go through NativeAdapter::write(). */
final class ElementDto implements \JsonSerializable
{
    private array $data;

    private function __construct(array $data)
    {
        $this->data = $data;
    }

    public static function read(string $engine, array $native, array $source = []): self
    {
        return new self(Schema::adapter($engine)->project($native, $source));
    }

    /** Refuse edited/stale projections instead of silently ignoring DTO changes. */
    public static function fromArray(array $data): self
    {
        if (!in_array($data['schema_version'] ?? null, Schema::SUPPORTED_VERSIONS, true)
            || !is_array($data['native'] ?? null)
            || !is_string($data['provenance']['engine'] ?? null)
            || !is_array($data['provenance']['source'] ?? null)) {
            throw new \InvalidArgumentException('Invalid DTO or unsupported schema version.');
        }
        $dto = new self(Schema::adapter($data['provenance']['engine'])->project(
            $data['native'], $data['provenance']['source'], $data['schema_version']));
        if ($dto->toArray() !== $data) {
            throw new \InvalidArgumentException('DTO projection differs from native data. Use explicit write changes.');
        }
        return $dto;
    }

    public function toArray(): array
    {
        return $this->data;
    }

    public function jsonSerialize(): array
    {
        return $this->data;
    }

    public function field(string $name): array
    {
        if (!array_key_exists($name, $this->data['common'])) {
            throw new \InvalidArgumentException(esc_html( 'Unknown common field: ' . $name ));
        }
        return $this->data['common'][$name];
    }
}
