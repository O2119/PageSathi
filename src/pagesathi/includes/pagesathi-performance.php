<?php
/**
 * Performance controls for the PageSathi editor and frontend.
 */
namespace PageSathi\Performance;

defined( 'ABSPATH' ) || exit;

function enabled( $feature ) {
    return 'auto' === get_option( 'pagesathi_speed_mode', 'auto' )
        && '1' === get_option( 'pagesathi_speed_' . $feature, '1' );
}

function settings( $page ) {
    $on_off = [ '1' => __( 'Enable', 'pagesathi' ), '0' => __( 'Disable', 'pagesathi' ) ];
    $choices = [
        'mode' => [ __( 'Automatic optimization', 'pagesathi' ), __( 'Compatibility mode restores full Canvas assets and disables the smart options below. Existing WordPress and editor settings stay unchanged.', 'pagesathi' ) ],
        'images' => [ __( 'Responsive images', 'pagesathi' ), __( 'Use available Media Library sizes on PageSathi pages. To create smaller WebP copies, choose Optimize for PageSathi in Media Library list view. Original files stay available.', 'pagesathi' ) ],
        'css' => [ __( 'Smart CSS', 'pagesathi' ), __( 'Choose a smaller stylesheet for supported Canvas layouts. Keep the full stylesheet for older layouts and unfamiliar widgets.', 'pagesathi' ) ],
        'critical' => [ __( 'Critical widget CSS', 'pagesathi' ), __( 'Inline small widget styles that would block the first paint on optimized Canvas pages. Turn off if your security policy blocks inline styles.', 'pagesathi' ) ],
        'js' => [ __( 'Smart JavaScript', 'pagesathi' ), __( 'Skip shared scripts for static Canvas pages. Keep them for interactive widgets and animations.', 'pagesathi' ) ],
        'fonts' => [ __( 'Google Font weights', 'pagesathi' ), __( 'On simple Canvas pages, request explicit font weights plus regular and bold from the Google Fonts CDN. Local fonts are unchanged.', 'pagesathi' ) ],
        'cache' => [ __( 'Layout cache', 'pagesathi' ), __( 'Reuse layout decisions with the WordPress object cache. Editing a page automatically refreshes its decision.', 'pagesathi' ) ],
    ];
    foreach ( $choices as $key => $labels ) {
        $mode = 'mode' === $key;
        $desc = $labels[1];
        if ( $mode ) {
            $compact = \PageSathi\Plugin::$instance->experiments->is_feature_active( 'e_optimized_markup' );
            $desc .= '<br>' . ( $compact ? esc_html__( 'Optimized Markup is active. It removes extra HTML wrappers.', 'pagesathi' ) : esc_html__( 'Optimized Markup is off. Test custom selectors before changing it.', 'pagesathi' ) );
        }
        if ( 'cache' === $key && current_user_can( 'manage_options' ) ) {
            $url = wp_nonce_url( admin_url( 'admin-post.php?action=pagesathi_site_clear_cache' ), 'pagesathi_site_clear_cache' );
            $desc .= '<br><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Clear PageSathi cache', 'pagesathi' ) . '</a>';
        }
        $page->add_field( 'performance', 'performance', 'speed_' . $key, [
            'full_field_id' => 'pagesathi_speed_' . $key,
            'label' => $labels[0],
            'field_args' => [
                'type' => 'select', 'std' => $mode ? 'auto' : '1',
                'options' => $mode ? [ 'auto' => __( 'Automatic', 'pagesathi' ), 'compatibility' => __( 'Compatibility mode', 'pagesathi' ) ] : $on_off,
                'desc' => $desc,
            ],
        ] );
    }
}
add_action( 'pagesathi/admin/after_create_settings/pagesathi-dashboard', __NAMESPACE__ . '\settings' );

function reset_cache() {
    update_option( 'pagesathi_layout_generation', wp_generate_uuid4(), false );
}
add_action( 'pagesathi/core/files/clear_cache', __NAMESPACE__ . '\reset_cache' );

function layout( $raw ) {
    if ( ! is_string( $raw ) || ! enabled( 'cache' ) || strlen( $raw ) > 500000 ) {
        return \PageSathi\Layout_Assets\classify( $raw );
    }
    $key = PAGESATHI_VERSION . ':' . get_option( 'pagesathi_layout_generation', '1' ) . ':' . hash( 'sha256', $raw );
    $value = wp_cache_get( $key, 'pagesathi_layouts', false, $found );
    if ( ! $found ) {
        $value = \PageSathi\Layout_Assets\classify( $raw );
        wp_cache_set( $key, $value, 'pagesathi_layouts', DAY_IN_SECONDS );
    }
    return $value;
}

// Only inline known, local, small widget rules. Preserve the original tag on any mismatch.
function critical( $tag, $handle, $href, $media ) {
    if ( ! doing_action( 'wp_head' ) || 'all' !== $media || ! preg_match( '/^(?:pagesathi-)?widget-(image|heading|spacer|counter|progress|testimonial|alert|rating|image-box)$/D', $handle, $matches ) ) {
        return $tag;
    }
    $file = 'assets/css/widget-' . $matches[1] . '.min.css';
    if ( wp_parse_url( $href, PHP_URL_PATH ) !== wp_parse_url( PAGESATHI_URL . $file, PHP_URL_PATH ) || ! is_readable( PAGESATHI_PATH . $file ) || filesize( PAGESATHI_PATH . $file ) > 3072 ) {
        return $tag;
    }
    $css = file_get_contents( PAGESATHI_PATH . $file );
    if ( ! $css || preg_match( '~url\s*\(|@import|</style~i', $css ) ) {
        return $tag;
    }
    return '<style id="' . esc_attr( $handle ) . '-css">' . $css . "</style>\n";
}

function font_weights( $src, $handle ) {
    if ( ! is_string( $src ) || ! str_starts_with( $handle, 'pagesathi-gf-' ) || 'fonts.googleapis.com' !== wp_parse_url( $src, PHP_URL_HOST ) ) {
        return $src;
    }
    $raw = get_post_meta( get_queried_object_id(), '_pagesathi_data', true );
    if ( ! is_string( $raw ) || preg_match( '/__globals__|__dynamic__|italic|<em|<i\b|font-weight|custom_css|font_weight":"(?:[a-z]|[0-9]{4})/i', $raw ) ) {
        return $src;
    }
    preg_match_all( '/"[^"]*font_weight"\s*:\s*"?([1-9]00)"?[,}]/', $raw, $found );
    if ( ! $found[1] ) {
        return $src;
    }
    $weights = array_unique( array_merge( [ '400', '700' ], $found[1] ) );
    sort( $weights, SORT_NUMERIC );
    return str_replace( ':100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic', ':' . implode( ',', $weights ), $src );
}
function optimize( $profile ) {
    if ( enabled( 'css' ) && enabled( 'critical' ) ) {
        add_filter( 'style_loader_tag', __NAMESPACE__ . '\critical', 10, 4 );
    }
    if ( enabled( 'fonts' ) && ! $profile['js'] ) {
        add_filter( 'style_loader_src', __NAMESPACE__ . '\font_weights', 20, 2 );
    }
}
add_action( 'pagesathi/speed/profile', __NAMESPACE__ . '\optimize' );

// WebP variants are created explicitly in the media library, never during a page view.
function create_sizes( $id, $widths = [ 360, 640, 960, 1280, 1600 ] ) {
    $file = get_attached_file( $id );
    $meta = wp_get_attachment_metadata( $id );
    $uploads = wp_get_upload_dir();
    $base = realpath( $uploads['basedir'] );
    if ( ! $file || ! $base || ! is_readable( $file ) || ! realpath( $file ) || ! str_starts_with( realpath( $file ), $base . DIRECTORY_SEPARATOR )
        || ! in_array( get_post_mime_type( $id ), [ 'image/jpeg', 'image/png' ], true ) || empty( $meta['width'] ) || ! wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] ) ) {
        return false;
    }
    $sizes = [];
    $widths[] = min( 1920, (int) $meta['width'] );
    $prefix = 'ps-' . absint( $id ) . '-' . substr( hash_file( 'sha256', $file ), 0, 12 ) . '-';
    foreach ( array_unique( $widths ) as $width ) {
        if ( $width > $meta['width'] || $width < 96 ) {
            continue;
        }
        $target = dirname( $file ) . '/' . $prefix . (int) $width . '.webp';
        if ( ! is_file( $target ) ) {
            $editor = wp_get_image_editor( $file, [ 'output_mime_type' => 'image/webp' ] );
            if ( is_wp_error( $editor ) || ( $width < $meta['width'] && is_wp_error( $editor->resize( $width, null, false ) ) ) ) {
                continue;
            }
            $editor->set_quality( 86 );
            $saved = $editor->save( $target, 'image/webp' );
            unset( $editor );
            if ( is_wp_error( $saved ) || 'image/webp' !== $saved['mime-type'] ) {
                continue;
            }
        }
        $info = wp_getimagesize( $target );
        if ( $info && 'image/webp' === $info['mime'] && $info[0] === $width && filesize( $target ) < filesize( $file ) ) {
            $sizes[ $width ] = basename( $target );
        }
    }
    if ( ! $sizes || max( array_keys( $sizes ) ) < min( 1280, $meta['width'] ) ) {
        return false;
    }
    ksort( $sizes );
    update_post_meta( $id, '_pagesathi_webp', [ 'original' => $meta['file'], 'sizes' => $sizes ] );
    return $sizes;
}

add_action( 'delete_attachment', static function ( $id ) {
    $info = get_post_meta( $id, '_pagesathi_webp', true );
    $source = get_attached_file( $id );
    if ( empty( $info['sizes'] ) || ! $source ) {
        return;
    }
    $dir = dirname( $source );
    foreach ( $info['sizes'] as $name ) {
        if ( is_string( $name ) && preg_match( '/^ps-' . absint( $id ) . '-[a-f0-9]{12}-[0-9]+\.webp$/D', $name ) ) {
            wp_delete_file_from_directory( $dir . '/' . $name, $dir );
        }
    }
} );

add_filter( 'media_row_actions', static function ( $links, $post ) {
    if ( enabled( 'images' ) && current_user_can( 'manage_options' ) && current_user_can( 'edit_post', $post->ID )
        && in_array( $post->post_mime_type, [ 'image/png', 'image/jpeg' ], true ) && wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] ) ) {
        $url = admin_url( 'admin-post.php?action=pagesathi_make_sizes&attachment_id=' . absint( $post->ID ) );
        $links['pagesathi_sizes'] = '<a href="' . esc_url( wp_nonce_url( $url, 'pagesathi_sizes_' . $post->ID ) ) . '">' . esc_html__( 'Optimize for PageSathi', 'pagesathi' ) . '</a>';
    }
    return $links;
}, 10, 2 );
add_action( 'admin_post_pagesathi_make_sizes', static function () {
    $id = absint( $_GET['attachment_id'] ?? 0 );
    check_admin_referer( 'pagesathi_sizes_' . $id );
    if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $id ) || 'attachment' !== get_post_type( $id ) ) {
        wp_die( esc_html__( 'Permission denied.', 'pagesathi' ), '', [ 'response' => 403 ] );
    }
    $result = create_sizes( $id );
    wp_safe_redirect( add_query_arg( 'ps_sizes', $result ? 'done' : 'skip', wp_get_referer() ?: admin_url( 'upload.php' ) ) );
    exit;
} );
add_action( 'admin_notices', static function () {
    if ( 'upload' !== ( get_current_screen()->id ?? '' ) || ! isset( $_GET['ps_sizes'] ) ) {
        return;
    }
    $done = 'done' === $_GET['ps_sizes'];
    wp_admin_notice( $done ? __( 'WebP sizes prepared. The original image is unchanged.', 'pagesathi' ) : __( 'No smaller WebP set was available. The original image is unchanged.', 'pagesathi' ), [ 'type' => $done ? 'success' : 'info', 'dismissible' => true ] );
} );

function responsive( $html ) {
    if ( ! is_string( $html ) || ! str_contains( $html, '<img' ) || ! enabled( 'images' ) || is_admin() || is_feed() || did_action( 'pagesathi/preview/enqueue_styles' ) ) {
        return $html;
    }
    $tags = new \WP_HTML_Tag_Processor( $html );
    $picture = false;
    while ( $tags->next_tag( [ 'tag_closers' => 'visit' ] ) ) {
        if ( 'PICTURE' === $tags->get_tag() ) {
            $picture = ! $tags->is_tag_closer();
        }
        if ( $picture || 'IMG' !== $tags->get_tag() || $tags->get_attribute( 'data-src' ) || $tags->get_attribute( 'data-srcset' ) ||
            ! preg_match( '/\bwp-image-(\d+)\b/', (string) $tags->get_attribute( 'class' ), $match ) ) {
            continue;
        }
        $id = (int) $match[1];
        $src = $tags->get_attribute( 'src' );
        if ( ! is_string( $src ) || ! $src || $src !== wp_get_attachment_url( $id ) || str_contains( $src, '?' ) ) {
            continue;
        }
        $meta = wp_get_attachment_metadata( $id );
        if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
            continue;
        }
        $set = [];
        $info = get_post_meta( $id, '_pagesathi_webp', true );
        if ( isset( $info['original'], $info['sizes'] ) && $info['original'] === $meta['file'] && is_array( $info['sizes'] ) ) {
            foreach ( $info['sizes'] as $width => $name ) {
                if ( is_string( $name ) && preg_match( '/^ps-' . $id . '-[a-f0-9]{12}-[0-9]+\.webp$/D', $name ) ) {
                    $set[] = dirname( $src ) . '/' . $name . ' ' . absint( $width ) . 'w';
                }
            }
        }
        if ( ! $set && $tags->get_attribute( 'srcset' ) ) {
            continue;
        }
        $srcset = $set ? implode( ', ', $set ) : wp_get_attachment_image_srcset( $id, 'full', $meta );
        if ( ! $srcset ) {
            continue;
        }
        $sizes = $tags->get_attribute( 'sizes' ) ?: wp_get_attachment_image_sizes( $id, 'full', $meta );
        $sizes = apply_filters( 'pagesathi/speed/image_sizes', $sizes, $id );
        if ( ! $sizes ) {
            continue;
        }
        $tags->set_attribute( 'srcset', $srcset );
        $tags->set_attribute( 'sizes', $sizes );
        if ( ! $tags->get_attribute( 'decoding' ) ) {
            $tags->set_attribute( 'decoding', 'async' );
        }
    }
    return $tags->get_updated_html();
}
add_filter( 'pagesathi/frontend/the_content', __NAMESPACE__ . '\responsive', 14 );
