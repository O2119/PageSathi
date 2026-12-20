<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

foreach (['Schema', 'StructuralCatalog', 'StructuralFields', 'ElementDto', 'NativeAdapter', 'FamilyRegistry', 'TargetChannels', 'RemainingFields', 'ClassicAdapter', 'AtomicAdapter', 'CompositeDto', 'CompositeAdapter'] as $pagesathi_class) {
    require_once __DIR__ . '/src/' . $pagesathi_class . '.php';
}
