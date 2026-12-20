<?php
namespace PageSathi\UnifiedElements;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * A native heading inside a unified root inherits the root's reusable visual
 * styles. Remove only implicit global defaults from the instance's control
 * projection. Explicit saved globals, dynamic values and content styles remain
 * native, and ordinary saved Heading widgets use their original class.
 */
trait Content_Controls {
    public function get_controls( $control_id = null ) {
        $controls = parent::get_controls( $control_id );
        if ( null !== $control_id ) {
            if ( isset( $controls['global']['default'] ) ) {
                $controls['global']['default'] = '';
            }
            return $controls;
        }
        foreach ( $controls as &$control ) {
            if ( isset( $control['global']['default'] ) ) {
                $control['global']['default'] = '';
            }
        }
        return $controls;
    }
}

final class Heading_Content extends \PageSathi\Widget_Heading {
    use Content_Controls;
    private bool $compact_requested = false;
    private bool $compact_printed = false;

    public static function configured( $value ): bool {
        if ( is_array( $value ) ) {
            foreach ( $value as $item ) { if ( self::configured( $item ) ) { return true; } }
            return false;
        }
        return null !== $value && '' !== $value && false !== $value;
    }

    public function request_compact_output( bool $requested ): bool {
        $this->compact_printed = false;
        $this->compact_requested = false;
        if ( ! $requested ) { return false; }
        $settings = $this->get_data( 'settings' ) ?? [];
        if ( ! is_string( $settings['title'] ?? '' ) || strpos( $settings['title'] ?? '', '<' ) !== false
            || ! in_array( $settings['header_size'] ?? 'h2', [ 'h1','h2','h3','h4','h5','h6' ], true )
            || ! in_array( $settings['size'] ?? 'default', [ '', 'default' ], true ) ) { return false; }
        foreach ( $settings as $name => $value ) {
            if ( ! in_array( $name, [ 'title', 'header_size', 'link', 'size', '_title' ], true ) && self::configured( $value ) ) { return false; }
        }
        return $this->compact_requested = true;
    }

    public function was_compacted(): bool { return $this->compact_printed; }

    public function before_render() {
        $attrs = $this->get_render_attributes( '_wrapper' ) ?? [];
        $classes = preg_split( '/\s+/', trim( implode( ' ', (array) ( $attrs['class'] ?? [] ) ) ), -1, PREG_SPLIT_NO_EMPTY );
        // Unknown hook-added attributes/classes and native inner wrappers keep their original structure.
        $this->compact_printed = $this->compact_requested && ! $this->has_widget_inner_wrapper()
            && ! array_diff( array_keys( $attrs ), [ 'class','data-id','data-element_type','data-e-type','data-widget_type' ] )
            && ! array_diff( $classes, [ 'pagesathi-element', 'pagesathi-widget-heading' ] )
            && array_values( array_unique( (array) ( $attrs['data-id'] ?? [] ) ) ) === [ $this->get_id() ]
            && array_values( array_unique( (array) ( $attrs['data-widget_type'] ?? [] ) ) ) === [ 'heading.default' ];
        if ( ! $this->compact_printed ) { parent::before_render(); }
    }

    public function after_render() { if ( ! $this->compact_printed ) { parent::after_render(); } }
}
final class Button_Content extends \PageSathi\Widget_Button { use Content_Controls; }
final class Image_Content extends \PageSathi\Widget_Image { use Content_Controls; }
final class Container_Content extends \PageSathi\Includes\Elements\Container { use Content_Controls; }

require_once __DIR__ . '/map-content.php';
