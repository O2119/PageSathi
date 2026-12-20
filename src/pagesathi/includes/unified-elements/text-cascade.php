<?php
namespace PageSathi\UnifiedElements;

use PageSathi\Modules\AtomicWidgets\Styles\Styles_Renderer;
use PageSathi\Modules\AtomicWidgets\Styles\Atomic_Widget_Styles;
use PageSathi\Modules\GlobalClasses\Global_Classes_Repository;
use PageSathi\Plugin;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Native style declarations, scoped above legacy widget defaults only on new text roots. */
final class Text_Cascade {
    public static function render( array $names, array $local, string $element_id ): string {
        if ( ! $names || Plugin::$instance->editor->is_edit_mode() || Plugin::$instance->preview->is_preview() ) { return ''; }
        $wanted = array_fill_keys( $names, true );
        $local = array_filter( $local, static fn( $style ) => isset( $wanted[ $style['cssName'] ?? $style['id'] ?? '' ] ) );
        $unresolved = $wanted;
        foreach ( $local as $style ) { unset( $unresolved[ $style['cssName'] ?? $style['id'] ] ); }
        $styles = [];
        if ( $unresolved ) {
            static $repositories = [], $all_labels = [], $known_items = [];
            $preview = Plugin::$instance->preview->is_editor_or_preview();
            $context = Plugin::$instance->kits_manager->get_active_id() . ':' . (int) $preview;
            if ( ! isset( $repositories[ $context ] ) ) {
                $repositories[ $context ] = Global_Classes_Repository::make()->set_preview( $preview );
                $all_labels[ $context ] = $repositories[ $context ]->all_labels();
                $known_items[ $context ] = [];
            }
            $repository = $repositories[ $context ];
            $labels = array_filter( $all_labels[ $context ], static fn( $name ) => isset( $unresolved[ $name ] ) );
            $ids = array_reverse( array_keys( $labels ) );
            $missing = array_diff( $ids, array_keys( $known_items[ $context ] ) );
            if ( $missing ) {
                $found = $repository->get_by_ids( array_values( $missing ) );
                foreach ( $missing as $id ) { $known_items[ $context ][ $id ] = $found[ $id ] ?? null; }
            }
            $items = $known_items[ $context ];
            foreach ( $ids as $id ) {
                if ( isset( $items[ $id ] ) ) {
                    $style = $items[ $id ]; $style['cssName'] = $labels[ $id ]; $styles[] = $style;
                }
            }
        }
        $styles = Atomic_Widget_Styles::get_license_based_filtered_styles( array_merge( $styles, array_values( $local ) ) );
        $quoted_id = preg_replace_callback( '/[\x00-\x20\x7f"\\\\]/', static fn( $match ) => '\\' . dechex( ord( $match[0] ) ) . ' ', $element_id );
        $css = Styles_Renderer::make( Plugin::$instance->breakpoints->get_breakpoints_config(),
            '.pagesathi :is([data-e-type="ps-heading"],[data-e-type="ps-button"])[data-ps-target-content-classes]:where([data-id="' . $quoted_id . '"])' )->render( $styles );
        if ( '' === $css ) { return ''; }
        // Keep CSS as CSS; prevent a custom CSS value from terminating an inline style tag.
        return '<style data-ps-unified-text-style>' . str_ireplace( '</style', '<\\/style', $css ) . '</style>';
    }
}
