<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

/** Explicit composite entry point; existing ElementDto dispatch stays unchanged. */
final class CompositeAdapter
{
    public function read(array $root, array $source = []): CompositeDto
    {
        return CompositeDto::toCommonDTO($root, $source);
    }

    public function toCommonDTO(array $root, array $source = []): CompositeDto
    {
        return $this->read($root, $source);
    }

    public function write(CompositeDto $dto, array $changes = []): array
    {
        return $dto->write($changes);
    }
}
