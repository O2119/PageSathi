<?php
/**
 * Select the small core bundles only for self-contained Canvas documents.
 * Widget assets continue to use the native dependency loader.
 */
namespace PageSathi\Layout_Assets;

defined( 'ABSPATH' ) || exit;

function classify( $raw ) {
    if ( ! is_string( $raw ) || ! $raw || strlen( $raw ) > 500000 ||
        preg_match( '~__dynamic__|shortcode|woocommerce|wc-block|add-to-cart|pagesathi-(?:reverse|column|grid|action)|psh-(?:root|data|items)|ps-ai-header-row|<form|<script|<iframe|<video|\[[a-zA-Z_][\w-]*(?:\s|\])~i', $raw ) ) {
        return false;
    }
    $queue = json_decode( $raw, true );
    if ( ! is_array( $queue ) || ! $queue ) {
        return false;
    }
    $static = [ 'heading', 'text-editor', 'button', 'divider', 'spacer', 'icon', 'icon-box', 'icon-list', 'image-box', 'image' ];
    $interactive = [ 'nav-menu', 'form', 'counter', 'progress', 'testimonial', 'alert', 'rating' ];
    $profile = [ 'form' => false, 'js' => false, 'heading' => false ];
    while ( $queue ) {
        $node = array_pop( $queue );
        $kind = $node['elType'] ?? '';
        $settings = $node['settings'] ?? [];
        if ( ! is_array( $settings ) || ! is_array( $node['elements'] ?? [] ) ) {
            return false;
        }
        if ( 'widget' === $kind ) {
            $type = $node['widgetType'] ?? '';
            if ( in_array( $type, $interactive, true ) ) {
                $profile['js'] = true;
                if ( 'form' === $type ) {
                    $profile['form'] = true;
                }
            } elseif ( ! in_array( $type, $static, true ) ) {
                return false;
            }
            if ( 'heading' === $type && ( ! empty( $settings['link']['url'] ) || ! in_array( $settings['size'] ?? '', [ '', 'default' ], true ) ) ) {
                $profile['heading'] = true;
            }
            if ( in_array( $type, [ 'image', 'image-box' ], true ) && 'none' !== ( $settings['link_to'] ?? 'none' ) ) {
                $profile['js'] = true;
            }
        } elseif ( 'container' !== $kind ) {
            return false;
        }
        foreach ( $node['elements'] ?? [] as $child ) {
            $queue[] = $child;
        }
    }
    if ( preg_match( '~animation|motion_fx|sticky|lightbox|carousel|popup|swiper|lottie|background_image|background_overlay|background_video|background_gradient|slideshow|scroll_snap|lazyload|parallax|<a\b|<img\b|\.pdf|custom_css|data-settings~i', $raw ) ) {
        $profile['js'] = true;
    }
    return $profile;
}

function setup() {
    if ( is_admin() || ! is_singular() || is_feed() || is_rtl() || is_preview() || is_customize_preview() || wp_doing_ajax() || is_admin_bar_showing() || isset( $_GET['pagesathi-preview'] ) || ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ) {
        return;
    }
    $id = get_queried_object_id();
    if ( ! $id || 'pagesathi_canvas' !== get_page_template_slug( $id ) || 'builder' !== get_post_meta( $id, '_pagesathi_edit_mode', true ) || post_password_required( $id ) ) {
        return;
    }
    foreach ( [ 'is_cart', 'is_checkout', 'is_account_page', 'is_woocommerce', 'is_wc_endpoint_url' ] as $conditional ) {
        if ( function_exists( $conditional ) && $conditional() ) {
            return;
        }
    }
    if ( ! apply_filters( 'pagesathi/layout_assets/enabled', true, $id ) ) {
        return;
    }
    if ( 'auto' !== get_option( 'pagesathi_speed_mode', 'auto' ) ) {
        return;
    }
    $profile = \PageSathi\Performance\layout( get_post_meta( $id, '_pagesathi_data', true ) );
    if ( ! $profile ) {
        return;
    }
    do_action( 'pagesathi/speed/profile', $profile );
    $seen = 0;
    $dynamic = false;
    add_filter( 'pagesathi/frontend/the_content', static function ( $html ) use ( &$seen, &$dynamic ) {
        ++$seen;
        if ( ! is_string( $html ) || preg_match( '~<script|<iframe|<form|data-settings=|pagesathi-invisible|data-pagesathi-open-lightbox|psh-data|pagesathi-popup|pagesathi-action|data-e-type="ps-|pagesathi-motion|pagesathi-sticky~i', $html ) ) {
            $dynamic = true;
        }
        return $html;
    }, 99 );
    add_filter( 'style_loader_src', static function ( $src, $handle ) use ( $profile ) {
        if ( ! \PageSathi\Performance\enabled( 'css' ) ) {
            return $src;
        }
        if ( ! $profile['heading'] && ! $profile['js'] && in_array( $handle, [ 'widget-heading', 'pagesathi-widget-heading' ], true )
            && is_string( $src ) && ! did_action( 'pagesathi/preview/enqueue_styles' )
            && wp_parse_url( $src, PHP_URL_PATH ) === wp_parse_url( PAGESATHI_URL . 'assets/css/widget-heading.min.css', PHP_URL_PATH ) ) {
            return false;
        }
        if ( 'pagesathi-frontend' !== $handle || ! is_string( $src ) || did_action( 'pagesathi/preview/enqueue_styles' ) ) {
            return $src;
        }
        $path = wp_parse_url( $src, PHP_URL_PATH );
        $original = wp_parse_url( PAGESATHI_URL . 'assets/css/frontend.min.css', PHP_URL_PATH );
        if ( ! $original || $path !== $original ) {
            return $src;
        }
        $name = $profile['form'] ? 'frontend-canvas-form.min.css' : 'frontend-canvas.min.css';
        return str_replace( '/frontend.min.css', '/' . $name, $src );
    }, 25, 2 );
    add_action( 'wp_print_footer_scripts', static function () use ( &$seen, &$dynamic, $profile, $id ) {
        if ( ! \PageSathi\Performance\enabled( 'js' ) || 1 !== $seen || $dynamic || did_action( 'pagesathi/preview/enqueue_scripts' ) ) {
            return;
        }
        if ( $profile['js'] || ! apply_filters( 'pagesathi/layout_assets/static_scripts', true, $id ) ) {
            return;
        }
        // Keep shared runtimes when a third-party script declares a dependency or adds inline code.
        $handles = [ 'pro-elements-handlers', 'pagesathi-pro-frontend', 'pagesathi-frontend' ];
        $scripts = wp_scripts();
        foreach ( $scripts->queue as $handle ) {
            $item = $scripts->registered[ $handle ] ?? null;
            if ( ! $item ) {
                continue;
            }
            if ( in_array( $handle, $handles, true ) ) {
                if ( ! empty( $item->extra['after'] ) || wp_script_is( $handle, 'done' ) ) {
                    return;
                }
            } elseif ( array_intersect( $handles, $item->deps ) ) {
                return;
            }
        }
        foreach ( $handles as $handle ) {
            wp_dequeue_script( $handle );
        }
    }, 1 );
}
add_action( 'wp', __NAMESPACE__ . '\setup', 30 );

