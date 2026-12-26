<?php
namespace PageSathi\Cloud;
defined( 'ABSPATH' ) || exit;

const BASE = 'https://appsathi.com/wp-json/appsathi-cloud/v1/designs';
const PALETTES = [
    'Ocean' => [ '#132955', '#ffffff', '#b9dcff' ],
    'Sunset' => [ '#ffdfce', '#402119', '#a5390c' ],
    'Mint' => [ '#d7f6e6', '#09372e', '#126750' ],
    'Ink' => [ '#241c36', '#ffffff', '#e3caff' ],
    'Paper' => [ '#f5f6fb', '#172238', '#3547ac' ],
];

function pro_active() {
    return defined( 'PAGESATHI_PRO_VERSION' )
        && is_callable( [ 'AppSathi_PageSathi_Activation', 'current_status' ] )
        && 'active' === \AppSathi_PageSathi_Activation::current_status()
        && ! empty( get_option( 'appsathi_ps_activation', [] )['key'] );
}

function requires_builder( $type ) {
    return is_string( $type ) && in_array( strtolower( $type ), [ 'header', 'footer' ], true );
}

add_action( 'pagesathi/editor/after_enqueue_scripts', static function () {
    wp_enqueue_script( 'pagesathi-cloud', plugins_url( 'assets/js/pagesathi-cloud.js', PAGESATHI__FILE__ ), [ 'pagesathi-v2-editor-app-bar' ], PAGESATHI_VERSION, true );
    wp_enqueue_style( 'pagesathi-cloud', plugins_url( 'assets/css/pagesathi-cloud.css', PAGESATHI__FILE__ ), [], PAGESATHI_VERSION );
    wp_localize_script( 'pagesathi-cloud', 'PageSathiCloud', [
        'endpoint' => admin_url( 'admin-ajax.php' ),
        'nonce' => wp_create_nonce( 'pagesathi_cloud' ),
        'canKit' => current_user_can( 'manage_options' ) && current_user_can( 'edit_pages' ),
        'favorites' => favorites(),
        'palette' => PALETTES,
        'hasPro' => pro_active(),
        'plans' => esc_url_raw( PAGESATHI_PLANS_URL ),
    ] );
} );

function favorites() {
    $saved = get_user_option( 'pagesathi_cloud_favorites' );
    return is_array( $saved ) ? array_values( array_filter( array_map( 'absint', $saved ) ) ) : [];
}

function fetch_design( $id, $pro ) {
    $params = [];
    if ( $id && $pro && ! pro_active() ) {
        return new \WP_Error( 'license', 'Connect an active PageSathi Pro license on this site.' );
    }
    if ( $id && $pro ) {
        $receipt = get_option( 'appsathi_ps_activation', [] );
        $params = [ 'key' => $receipt['key'] ?? '', 'site_id' => get_option( 'appsathi_ps_installation' ), 'site_url' => home_url( '/' ) ];
    }
    $path = $id ? '/' . $id : '';
    $method = $id ? 'POST' : 'GET';
    $json = $id ? wp_json_encode( $params ) : '';
    if ( 'https://appsathi.com' === untrailingslashit( home_url() ) && function_exists( 'AppSathi\Cloud\catalog' ) ) {
        $request = new \WP_REST_Request( $method, '/appsathi-cloud/v1/designs' . $path );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body( $json );
        $response = rest_do_request( $request );
        $status = $response->get_status();
        $data = $response->get_data();
    } else {
        $response = wp_safe_remote_request( BASE . $path, [
            'method' => $method, 'timeout' => 15, 'redirection' => 0,
            'limit_response_size' => 1048576, 'headers' => [ 'Content-Type' => 'application/json' ], 'body' => $json,
        ] );
        $status = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
    }
    if ( 403 === $status ) {
        return new \WP_Error( 'license', 'Connect an active PageSathi Pro license on this site.' );
    }
    if ( 200 !== $status || ! is_array( $data ) || ( $id && (int) ( $data['id'] ?? 0 ) !== $id ) ) {
        return new \WP_Error( 'offline', 'Cloud Library is unavailable. Try refreshing or use My Templates.' );
    }
    if ( $id && ( requires_builder( $data['group'] ?? '' ) || 'Pro' === ( $data['tier'] ?? '' ) ) && ( ! $pro || ! pro_active() ) ) {
        return new \WP_Error( 'license', 'This design requires PageSathi Pro.' );
    }
    return $data;
}

// Only build known native widgets. Never evaluate remote markup, shortcodes or scripts.
function plain( $value ) {
    return is_string( $value ) ? str_replace( [ '[', ']' ], '', sanitize_text_field( $value ) ) : '';
}
function element( $settings, $children = [], $widget = '' ) {
    $node = [ 'id' => substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 7 ), 'elType' => $widget ? 'widget' : 'container', 'settings' => $settings, 'elements' => $children ];
    if ( $widget ) {
        $node['widgetType'] = $widget;
    }
    return $node;
}

// Rebuild portable layouts from known controls. Never trust remote widget IDs, HTML or CSS.
function portable( $node, &$budget, $depth = 0 ) {
    if ( ! is_array( $node ) || --$budget < 0 || $depth > 10 ) {
        return null;
    }
    $type = $node['elType'] ?? '';
    $widget = 'container' === $type ? '' : ( $node['widgetType'] ?? null );
    if ( ! in_array( $type, [ 'container', 'widget' ], true ) || ! in_array( $widget, [ '', 'heading', 'button', 'text-editor', 'divider', 'spacer' ], true ) || ( 'widget' === $type && ! $widget ) ) {
        return null;
    }
    $raw = $node['settings'] ?? [];
    if ( ! is_array( $raw ) || ! empty( $raw['__dynamic__'] ) || ! is_array( $node['elements'] ?? [] ) ) {
        return null;
    }
    $children = [];
    foreach ( $node['elements'] ?? [] as $child ) {
        $item = portable( $child, $budget, $depth + 1 );
        if ( ! $item || $widget ) {
            return null;
        }
        $children[] = $item;
    }
    $out = [];
    foreach ( [ 'background_color', 'title_color', 'button_text_color', 'text_color', 'hover_color', 'button_background_hover_color', 'border_color', 'color' ] as $key ) {
        if ( isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) && preg_match( '/^#(?:[a-f0-9]{3}|[a-f0-9]{6}|[a-f0-9]{8})$/iD', $raw[ $key ] ) ) {
            $out[ $key ] = $raw[ $key ];
        }
    }
    $options = [
        'background_background' => [ 'classic' ], 'content_width' => [ 'boxed', 'full' ],
        'flex_direction' => [ 'row', 'column', 'row-reverse', 'column-reverse' ],
        'flex_wrap' => [ 'wrap', 'nowrap' ], 'flex_align_items' => [ 'flex-start', 'center', 'flex-end', 'stretch' ],
        'flex_justify_content' => [ 'flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly' ],
        'align' => [ 'left', 'center', 'right', 'justify', 'start', 'end' ],
        'header_size' => [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span' ],
        'typography_typography' => [ 'custom' ], 'typography_font_weight' => [ '100','200','300','400','500','600','700','800','900','bold','normal' ],
        'typography_text_transform' => [ 'uppercase', 'capitalize', 'lowercase', 'none' ],
        'border_border' => [ 'solid', 'dashed', 'dotted', 'double', 'none' ],
    ];
    foreach ( [ '', '_mobile', '_tablet' ] as $suffix ) {
        foreach ( $options as $key => $values ) {
            $k = $key . $suffix;
            if ( in_array( $raw[ $k ] ?? '', $values, true ) ) {
                $out[ $k ] = $raw[ $k ];
            }
        }
        foreach ( [ 'padding', '_padding', 'margin', '_margin', 'border_radius', 'border_width', 'text_padding', 'width', 'boxed_width', 'min_height', 'typography_font_size', 'typography_line_height', 'space', 'gap', 'flex_gap' ] as $key ) {
            $k = $key . $suffix;
            $v = $raw[ $k ] ?? null;
            if ( ! is_array( $v ) || ! in_array( $v['unit'] ?? '', [ 'px', '%', 'em', 'rem', 'vh', 'vw' ], true ) ) {
                continue;
            }
            $value = [ 'unit' => $v['unit'] ];
            foreach ( [ 'size', 'top', 'right', 'bottom', 'left', 'row', 'column' ] as $field ) {
                if ( isset( $v[ $field ] ) && is_numeric( $v[ $field ] ) && abs( (float) $v[ $field ] ) <= 4000 ) {
                    $value[ $field ] = (float) $v[ $field ];
                }
            }
            if ( count( $value ) > 1 ) {
                $value['isLinked'] = ! empty( $v['isLinked'] );
                $out[ $k ] = $value;
            }
        }
    }
    $field = [ 'heading' => 'title', 'button' => 'text', 'text-editor' => 'editor' ][ $widget ] ?? '';
    if ( $field ) {
        $text = $raw[ $field ] ?? '';
        if ( ! is_string( $text ) || strlen( $text ) > 12000 || false !== strpos( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ), '[' ) ) {
            return null;
        }
        $text = esc_html( plain( html_entity_decode( wp_strip_all_tags( str_replace( '</p>', ' ', $text ) ), ENT_QUOTES, 'UTF-8' ) ) );
        $out[ $field ] = 'editor' === $field ? '<p>' . $text . '</p>' : $text;
    }
    if ( in_array( $widget, [ 'button', 'heading' ], true ) && ! empty( $raw['link']['url'] ) ) {
        $url = plain( $raw['link']['url'] );
        if ( ! preg_match( '~^(?:https://|/(?!/)|#)~i', $url ) || false !== strpos( $url, '\\' ) ) {
            return null;
        }
        $out['link'] = [ 'url' => esc_url_raw( $url, [ 'https' ] ) ];
    }
    return element( $out, $children, $widget );
}


function model( $page, $group ) {
    if ( isset( $page['visual'] ) ) {
        $budget = 160;
        return portable( $page['visual'], $budget );
    }
    if ( ! is_array( $page ) || empty( $page['sections'] ) || ! is_array( $page['sections'] ) || count( $page['sections'] ) > 24 ) {
        return null;
    }
    $blocks = [];
    foreach ( $page['sections'] as $section ) {
        if ( ! is_array( $section ) || ! plain( $section['title'] ?? '' ) ) {
            return null;
        }
        $colors = PALETTES[ plain( $section['theme'] ?? '' ) ] ?? PALETTES['Paper'];
        $compact = in_array( $group, [ 'Header', 'Footer' ], true );
        $nodes = [];
        foreach ( [ 'label' => 'h6', 'title' => $compact ? 'h3' : 'h2' ] as $field => $tag ) {
            $text = plain( $section[ $field ] ?? '' );
            if ( $text ) {
                $nodes[] = element( [ 'title' => esc_html( $text ), 'header_size' => $tag, 'title_color' => 'title' === $field ? $colors[1] : $colors[2] ], [], 'heading' );
            }
        }
        $text = plain( $section['text'] ?? '' );
        if ( $text ) {
            $nodes[] = element( [ 'editor' => '<p>' . esc_html( $text ) . '</p>', 'text_color' => $colors[1] ], [], 'text-editor' );
        }
        $button = plain( $section['button'] ?? '' );
        if ( $button ) {
            $url = plain( $section['url'] ?? '' );
            $url = preg_match( '~^(?:https://|/(?!/)|#)~i', $url ) ? esc_url_raw( $url, [ 'https' ] ) : '#';
            $nodes[] = element( [ 'text' => esc_html( $button ), 'link' => [ 'url' => $url ], 'background_color' => $colors[1], 'button_text_color' => $colors[0] ], [], 'button' );
        }
        $pad = $compact ? '20' : '56';
        $blocks[] = element( [
            'background_background' => 'classic', 'background_color' => $colors[0],
            'flex_direction' => $compact ? 'row' : 'column', 'flex_direction_mobile' => 'column',
            'flex_align_items' => $compact ? 'center' : 'flex-start', 'flex_justify_content' => 'space-between',
            'padding' => [ 'unit' => 'px', 'top' => $pad, 'bottom' => $pad, 'left' => '32', 'right' => '32', 'isLinked' => false ],
        ], $nodes );
    }
    return count( $blocks ) === 1 ? $blocks[0] : element( [ 'flex_direction' => 'column', 'content_width' => 'full' ], $blocks );
}
function drafts( $id, $pages ) {
    $lock = 'pagesathi_cloud_kit_' . $id;
    $previous = get_option( $lock, [] );
    $links = [];
    foreach ( (array) $previous as $post_id ) {
        if ( $post_id && 'page' === get_post_type( $post_id ) && 'trash' !== get_post_status( $post_id ) && current_user_can( 'edit_post', $post_id ) ) {
            $links[] = $post_id;
        }
    }
    if ( ! $links ) {
        if ( $previous ) {
            delete_option( $lock );
        }
        if ( ! add_option( $lock, [], '', false ) ) {
            return new \WP_Error( 'busy', 'This kit is already being imported.' );
        }
        foreach ( $pages as $page ) {
            $json = wp_json_encode( [ $page['model'] ] );
            $post_id = wp_insert_post( wp_slash( [
                'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $page['title'],
                'meta_input' => [ '_pagesathi_data' => $json, '_pagesathi_version' => PAGESATHI_VERSION, '_pagesathi_edit_mode' => 'builder', '_pagesathi_document_type' => 'wp-page' ],
            ] ), true );
            if ( ! is_wp_error( $post_id ) && $post_id ) {
                $links[] = $post_id;
            }
            if ( is_wp_error( $post_id ) || ! $post_id || $json !== get_post_meta( $post_id, '_pagesathi_data', true ) ) {
                foreach ( $links as $created ) {
                    wp_delete_post( $created, true );
                }
                delete_option( $lock );
                return new \WP_Error( 'failed', 'Could not create all kit drafts.' );
            }
        }
        update_option( $lock, $links, false );
    }
    return array_map( static function ( $post_id ) {
        return [ 'title' => get_the_title( $post_id ), 'url' => admin_url( 'post.php?post=' . $post_id . '&action=pagesathi' ) ];
    }, $links );
}
add_action( 'wp_ajax_pagesathi_cloud', static function () {
    check_ajax_referer( 'pagesathi_cloud', 'nonce' );
    $post_id = absint( $_POST['document'] ?? 0 );
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! \PageSathi\User::is_current_user_can_edit( $post_id ) ) {
        wp_send_json_error( 'You cannot edit this document.', 403 );
    }
    $id = absint( $_POST['design'] ?? 0 );
    if ( isset( $_POST['favorite'] ) ) {
        if ( ! $id || ! in_array( $_POST['favorite'], [ '0', '1' ], true ) ) {
            wp_send_json_error( 'Invalid favorite.', 400 );
        }
        $saved = favorites();
        $next = array_values( array_diff( $saved, [ $id ] ) );
        if ( '1' === $_POST['favorite'] ) {
            $next[] = $id;
        }
        if ( count( $next ) > 300 ) {
            wp_send_json_error( 'Remove a favorite before adding another.' );
        }
        if ( $next !== $saved && ! update_user_option( get_current_user_id(), 'pagesathi_cloud_favorites', $next, false ) ) {
            wp_send_json_error( 'Could not save favorites. Try again.' );
        }
        wp_send_json_success( $next );
    }
    $kit = ! empty( $_POST['kit'] );
    if ( $kit && ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_pages' ) ) ) {
        wp_send_json_error( 'Only administrators can import kits.', 403 );
    }
    $data = fetch_design( $id, ! empty( $_POST['pro'] ) );
    if ( is_wp_error( $data ) ) {
        wp_send_json_error( $data->get_error_message() );
    }
    if ( ! $id ) {
        wp_send_json_success( $data );
    }
    if ( empty( $data['pages'] ) || ! is_array( $data['pages'] ) || count( $data['pages'] ) > 24 || $kit !== ( 'Website Kit' === ( $data['group'] ?? '' ) ) ) {
        wp_send_json_error( 'Refresh the library and try again.' );
    }
    $pages = [];
    foreach ( $data['pages'] as $page ) {
        $layout = model( $page, $data['group'] );
        if ( ! $layout || ! plain( $page['title'] ?? '' ) ) {
            wp_send_json_error( 'Invalid cloud layout.' );
        }
        $pages[] = [ 'title' => plain( $page['title'] ), 'model' => $layout ];
    }
    if ( ! $kit ) {
        wp_send_json_success( [ 'model' => $pages[0]['model'] ] );
    }
    $result = drafts( $id, $pages );
    if ( is_wp_error( $result ) ) {
        wp_send_json_error( $result->get_error_message() );
    }
    wp_send_json_success( [ 'links' => $result ] );
} );
