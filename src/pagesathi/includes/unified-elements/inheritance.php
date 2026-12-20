<?php
namespace PageSathi\UnifiedElements;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Native content overrides take priority over inherited shared text styles. */
final class Inheritance {
    private static function configured( $value ): bool {
        if ( is_array( $value ) ) {
            if ( array_key_exists( 'size', $value ) ) { return '' !== $value['size'] && null !== $value['size']; }
            foreach ( $value as $item ) { if ( self::configured( $item ) ) { return true; } }
            return false;
        }
        return null !== $value && '' !== $value && false !== $value;
    }

    public static function flags( array $settings, string $family ): array {
        if ( ! in_array( $family, [ 'heading', 'button' ], true ) ) { return [ false, false ]; }
        foreach ( [ 'custom_css', '_custom_css', '_css_classes', 'css_classes', '_attributes', 'custom_attributes' ] as $name ) {
            if ( self::configured( $settings[ $name ] ?? null ) ) { return [ false, false ]; }
        }
        $color_names = 'heading' === $family ? [ 'title_color', 'title_hover_color' ] : [ 'button_text_color', 'hover_color' ];
        $color = true;
        $typography = true;
        $default_size = 'button' === $family ? 'sm' : 'default';
        if ( ! empty( $settings['size'] ) && $settings['size'] !== $default_size ) { $typography = false; }
        foreach ( [ $settings, $settings['__globals__'] ?? [], $settings['__dynamic__'] ?? [] ] as $values ) {
            foreach ( $values as $name => $value ) {
                if ( ! self::configured( $value ) ) { continue; }
                if ( in_array( $name, $color_names, true ) ) { $color = false; }
                if ( 0 === strpos( $name, 'typography_' ) ) { $typography = false; }
            }
        }
        return [ $color, $typography ];
    }
}
