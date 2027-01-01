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
    wp_enqueue_script( 'pagesathi-cloud', plugins_url( 'assets/js/pagesathi-cloud.js', PAGESATHI__FILE__ ), [ 'pagesathi-v2-editor-app-bar' ], PAGESATHI_VERSION . '-float1', true );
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
    if ( 'heading' === $widget && ! empty( $raw['psh_items'] ) ) {
        $out['psh_items'] = dropdown_links( $raw['psh_items'] );
    }
    if ( 'button' === $widget ) {
        $icon = $raw['selected_icon']['value'] ?? '';
        if ( in_array( $icon, [ 'fab fa-whatsapp', 'fas fa-phone-alt', 'fas fa-calendar-check', 'fas fa-arrow-up' ], true ) ) {
            $out['selected_icon'] = [ 'value' => $icon, 'library' => ( 'fab fa-whatsapp' === $icon ? 'fa-brands' : 'fa-solid' ) ];
            $out['icon_indent'] = [ 'unit' => 'px', 'size' => 9 ];
        }
    }
    if ( ! $depth && ! $widget && 'fixed' === ( $raw['position'] ?? '' ) && 1 === count( $children ) && 'button' === ( $children[0]['widgetType'] ?? '' ) ) {
        $out['position'] = 'fixed';
        $out['z_index'] = min( 100, max( 1, (int) ( $raw['z_index'] ?? 30 ) ) );
        $out['_offset_orientation_v'] = 'end';
        $right = 'start' !== ( $raw['_offset_orientation_h'] ?? '' );
        $out['_offset_orientation_h'] = $right ? 'end' : 'start';
        foreach ( [ $right ? '_offset_x_end' : '_offset_x', '_offset_y_end' ] as $offset ) {
            foreach ( [ '', '_tablet', '_mobile' ] as $device ) {
                $key = $offset . $device;
                $value = $raw[ $key ]['size'] ?? ( '_mobile' === $device ? 16 : 24 );
                $out[ $key ] = [ 'unit' => 'px', 'size' => min( 96, max( 8, (int) $value ) ) ];
            }
        }
    }
    if ( 'button' === $widget && in_array( $raw['_css_classes'] ?? '', [ 'psh-fx-pulse', 'psh-fx-ring', 'psh-fx-glint', 'psh-fx-lift' ], true ) ) {
        $out['_css_classes'] = $raw['_css_classes'];
    }
    $class_key = $widget ? '_css_classes' : 'css_classes';
    $classes = $raw[ $class_key ] ?? '';
    if ( is_string( $classes ) && preg_match( '/^psh-(?:root|summit|olive|phase|terrace|pine|bar|extra|brand|action|link|aux|nav)(?: psh-(?:summit|olive|phase|terrace|pine|bar|aux)){0,2}$/D', $classes ) ) {
        $out[ $class_key ] = $classes;
    }
    if ( in_array( $classes, [ 'psh-launch', 'psh-row', 'psh-tools', 'psh-account', 'psh-start', 'psh-local-logo', 'psh-local-menu' ], true ) ) {
        $out[ $class_key ] = $classes;
    }
    foreach ( [ 'background_color', 'title_color', 'button_text_color', 'text_color', 'hover_color', 'button_background_hover_color', 'border_color', 'color' ] as $key ) {
        if ( isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) && preg_match( '/^#(?:[a-f0-9]{3}|[a-f0-9]{6}|[a-f0-9]{8})$/iD', $raw[ $key ] ) ) {
            $out[ $key ] = $raw[ $key ];
        }
    }
    $options = [
        '_element_width' => [ 'auto' ],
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
        $phone = 'button' === $widget && preg_match( '~^tel:\+?[0-9]{7,15}$~D', $url );
        if ( ! $phone && ! preg_match( '~^(?:https://|/(?!/)|#)~i', $url ) || false !== strpos( $url, '\\' ) ) {
            return null;
        }
        $out['link'] = [ 'url' => esc_url_raw( $url, $phone ? [ 'tel' ] : [ 'https' ] ) ];
    }
    return element( $out, $children, $widget );
}


// Resolve site resources only after validating the portable tree.
function header_menu_slug() {
    $locations = get_nav_menu_locations();
    $choice = apply_filters( 'pagesathi_cloud_header_menu', $locations['primary'] ?? $locations['header'] ?? $locations['menu-1'] ?? 0 );
    if ( ! $choice ) {
        $menus = wp_get_nav_menus( [ 'hide_empty' => true ] );
        if ( ! is_array( $menus ) || 1 !== count( $menus ) ) {
            return '';
        }
        $choice = reset( $menus );
    }
    $menu = wp_get_nav_menu_object( $choice );
    return $menu && wp_get_nav_menu_items( $menu->term_id ) ? $menu->slug : '';
}

// Only reconstruct native widgets from local resources after portable() validation.
function resolve_header_slots( &$node, $logo, $slug ) {
    $s = $node['settings'];
    $role = $s['_css_classes'] ?? '';
    if ( 'heading' === ( $node['widgetType'] ?? '' ) && in_array( $role, [ 'psh-local-logo', 'psh-local-menu' ], true ) ) {
        unset( $s['title'], $s['header_size'], $s['link'], $s['psh_items'] );
        if ( 'psh-local-logo' === $role && $logo ) {
            $node = element( $s + [ 'link_to' => 'site_url', 'align' => 'left' ], [], 'theme-site-logo' );
        } elseif ( 'psh-local-menu' === $role && $slug ) {
            $node = element( $s + [
                'menu' => $slug, 'menu_name' => __( 'Main navigation', 'pagesathi' ),
                'layout' => 'horizontal', 'dropdown' => 'tablet', 'toggle' => 'burger',
                'toggle_align' => 'right', 'pointer' => 'none', 'align_items' => 'center',
            ], [], 'nav-menu' );
        } else {
            $title = 'psh-local-logo' === $role ? plain( get_bloginfo( 'name' ) ) : __( 'Home', 'pagesathi' );
            $node = element( $s + [
                'title' => esc_html( $title ?: __( 'Home', 'pagesathi' ) ),
                'header_size' => 'span', 'link' => [ 'url' => home_url( '/' ) ],
            ], [], 'heading' );
        }
    }
    foreach ( $node['elements'] as &$child ) {
        resolve_header_slots( $child, $logo, $slug );
    }
    unset( $child );
}

function local_header( $root ) {
    $widgets = \PageSathi\Plugin::$instance->widgets_manager->get_widget_types();
    $slug = isset( $widgets['nav-menu'] ) ? header_menu_slug() : '';
    $logo = isset( $widgets['theme-site-logo'] ) && has_custom_logo();
    resolve_header_slots( $root, $logo, $slug );
    foreach ( $root['elements'] as &$child ) {
        if ( 'psh-extra' === ( $child['settings']['css_classes'] ?? '' ) ) {
            foreach ( $child['elements'] as &$note ) {
                if ( 'h6' === ( $note['settings']['header_size'] ?? '' ) ) {
                    $note['settings']['header_size'] = 'span';
                }
            }
            unset( $note );
        }
        if ( 'psh-bar' === ( $child['settings']['css_classes'] ?? '' ) ) {
            $child = header_bar( $child, $logo, $slug );
        }
    }
    unset( $child );
    return header_bar( $root, $logo, $slug );
}

function header_bar( $bar, $logo, $slug ) {
    foreach ( $bar['elements'] as &$node ) {
        $s = $node['settings'];
        if ( $logo && 'psh-brand' === ( $s['_css_classes'] ?? '' ) && 'heading' === ( $node['widgetType'] ?? '' ) ) {
            $node = element( [
                '_css_classes' => 'psh-brand psh-logo', 'link_to' => 'site_url',
                'width' => [ 'unit' => 'px', 'size' => 152 ], 'align' => 'left',
            ], [], 'theme-site-logo' );
        }
        if ( ! $slug || 'psh-nav' !== ( $s['css_classes'] ?? '' ) || ! $node['elements'] ) {
            continue;
        }
        foreach ( $node['elements'] as $link ) {
            if ( 'psh-link' !== ( $link['settings']['_css_classes'] ?? '' ) || ! empty( $link['settings']['psh_items'] ) ) {
                continue 2;
            }
        }
        $node['elements'] = [ element( [
            '_css_classes' => 'psh-wp', 'menu' => $slug, 'menu_name' => __( 'Main navigation', 'pagesathi' ),
            'layout' => 'horizontal', 'dropdown' => 'none', 'pointer' => 'none',
        ], [], 'nav-menu' ) ];
    }
    return $bar;
}


function model( $page, $group ) {
    if ( isset( $page['visual'] ) ) {
        $budget = 160;
        $tree = portable( $page['visual'], $budget );
        if ( 'Floating Buttons' === $group && ( ! $tree || 'fixed' !== ( $tree['settings']['position'] ?? '' ) ) ) {
            return null;
        }
        if ( 'Header' === $group && $tree && pro_active() ) {
            return local_header( $tree );
        }
        return $tree;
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

function dropdown_controls( $widget ) {
    $fields = new \PageSathi\Repeater();
    $fields->add_control( 'label', [
        'type' => 'text', 'label' => esc_html__( 'Link name', 'pagesathi' ), 'label_block' => true,
    ] );
    $fields->add_control( 'path', [
        'type' => 'text', 'label' => esc_html__( 'Destination', 'pagesathi' ),
        'placeholder' => '/events/', 'label_block' => true,
        'description' => esc_html__( 'Use a site path, #anchor or HTTPS URL.', 'pagesathi' ),
    ] );
    $widget->start_controls_section( 'psh_dropdown', [ 'label' => esc_html__( 'Dropdown', 'pagesathi' ) ] );
    $widget->add_control( 'psh_items', [
        'type' => 'repeater', 'fields' => $fields->get_controls(), 'default' => [],
        'label' => esc_html__( 'Menu links', 'pagesathi' ), 'prevent_empty' => false,
        'title_field' => '{{ label }}',
        'description' => esc_html__( 'Add a link to turn this heading into a menu. Include the original link here if needed. Remove all items to restore normal behavior.', 'pagesathi' ),
    ] );
    $widget->end_controls_section();
}
add_action( 'pagesathi/element/heading/section_title/after_section_end', __NAMESPACE__ . '\\dropdown_controls' );

function dropdown_links( $items ) {
    $links = [];
    foreach ( is_array( $items ) ? $items : [] as $item ) {
        if ( ! is_string( $item['label'] ?? null ) || ! is_string( $item['path'] ?? null ) ) {
            continue;
        }
        $label = sanitize_text_field( $item['label'] );
        $path = trim( $item['path'] );
        if ( '' === $label || ! preg_match( '~^(?:/(?!/)|#[\w-]+|https://[^/])~i', $path ) || preg_match( '~[\s\\\\]~', $path ) ) {
            continue;
        }
        $id = $item['_id'] ?? '';
        $links[] = [
            '_id' => is_string( $id ) && preg_match( '/^[a-z0-9]{1,16}$/iD', $id ) ? $id : substr( wp_generate_uuid4(), 0, 7 ),
            'label' => $label, 'path' => esc_url_raw( $path, [ 'https' ] ),
        ];
    }
    return $links;
}
function dropdown_marker( $settings ) {
    $links = dropdown_links( $settings['psh_items'] ?? [] );
    return $links ? '<span hidden class="psh-data" data-links="' . esc_attr( wp_json_encode( $links ) ) . '"></span>' : '';
}
add_filter( 'pagesathi/widget/render_content', static function ( $html, $widget ) {
    return 'heading' === $widget->get_name() ? $html . dropdown_marker( $widget->get_settings_for_display() ) : $html;
}, 10, 2 );
add_filter( 'pagesathi/widget/print_template', static function ( $html, $widget ) {
    if ( 'heading' === $widget->get_name() && $html ) {
        $html .= '<# if ( settings.psh_items && settings.psh_items.length ) { #><span hidden class="psh-data" data-links="{{ JSON.stringify(settings.psh_items) }}"></span><# } #>';
    }
    return $html;
}, 10, 2 );


function header_css() {
    return launch_css() . navigation_css() . "\n" . floating_css();
}

function launch_css() {
    return <<<'CSS'
.psh-launch .psh-row:is(.e-con,.as-container){width:min(89%,1240px)!important;margin-inline:auto;justify-content:space-between!important;flex-flow:row nowrap!important;align-items:center;gap:22px!important;min-height:84px}
.psh-launch .psh-row :is(.psh-local-logo,.psh-local-menu,.psh-tools,.psh-account,.psh-start){width:auto;flex:0 0 auto}
.psh-launch .psh-tools:is(.e-con,.as-container){flex-direction:row;align-items:center;gap:24px!important}
.psh-launch .psh-local-logo img{max-width:min(175px,48vw);height:auto;display:block}
.psh-launch .psh-local-menu .pagesathi-nav-menu--main ul.pagesathi-nav-menu{gap:clamp(8px,2vw,36px)}
.psh-launch .psh-local-menu a.pagesathi-item{color:#172438;padding:12px 0}
.psh-launch .psh-local-menu .pagesathi-menu-toggle{padding:10px;border:1px solid #d8dbde;border-radius:10px;background:white;color:#172438}
.psh-launch .psh-local-menu nav.pagesathi-nav-menu--dropdown{position:absolute;right:0;width:min(88vw,380px);background:white;z-index:10}
.psh-launch .psh-local-menu nav.pagesathi-nav-menu--dropdown a{padding:14px 20px}
@media(max-width:1024px){
.psh-launch .psh-row:is(.e-con,.as-container){min-height:72px;gap:16px!important;width:89%!important;padding:0!important}
.psh-launch .psh-tools:is(.e-con,.as-container){display:none!important}
.psh-launch .psh-local-menu.as-widget{font-size:0!important}
.psh-launch .psh-local-menu.as-widget:after{content:"\2630";font-size:22px}
}
CSS;
}

function navigation_css() {
    return <<<'CSS'
.psh-root{--psh-ink:#101d35;--psh-accent:#2546c6;--psh-line:#18243b22;--psh-hover:#2546c60c;--psh-pad:clamp(18px,4vw,74px);position:relative;isolation:isolate;box-shadow:0 1px 0 var(--psh-line);font-family:system-ui,sans-serif;box-sizing:border-box}
.psh-phase{--psh-ink:#fff;--psh-accent:#cefa77;--psh-line:#ffffff40;--psh-hover:#cefa7715}
.psh-olive,.psh-pine{--psh-ink:#133e31;--psh-accent:#196648;--psh-hover:#1464460d}
.psh-terrace{--psh-ink:#522419;--psh-accent:#963719;--psh-hover:#9637190e}
.psh-root.psh-bar,.psh-root .psh-bar,.psh-root .psh-nav,.psh-root .psh-extra{display:flex!important;flex-direction:row!important;align-items:center!important;flex-wrap:wrap!important;box-sizing:border-box;min-width:0!important}
.psh-root.psh-bar,.psh-root .psh-bar{width:100%!important;justify-content:space-between!important;gap:16px!important;padding:16px max(var(--psh-pad),calc((100% - 1410px)/2))!important}
.psh-root:not(.psh-bar){display:flex!important;flex-direction:column!important;gap:0!important;padding:0!important;width:100%!important}
.psh-root .psh-extra{padding:8px max(var(--psh-pad),calc((100% - 1410px)/2))!important;gap:6px!important;justify-content:space-between!important;width:100%!important}
.psh-root .psh-nav{flex:0 1 auto!important;width:fit-content!important;max-width:100%!important;gap:clamp(4px,1vw,18px)!important;justify-content:center!important;padding:0!important}
.psh-summit .psh-nav{padding:2px 16px!important}
.psh-root .psh-brand,.psh-root .psh-action,.psh-root .psh-link{width:auto!important;max-width:100%!important;min-width:0!important;flex:0 0 auto!important;margin:0!important;line-height:1.25}
.psh-root .psh-brand,.psh-root .psh-link{display:flex!important;align-items:center;overflow-wrap:anywhere}
.psh-root .psh-brand{gap:10px;letter-spacing:-.04em}
.psh-root .psh-brand::before{content:"";width:31px;height:31px;flex:none;background:var(--psh-accent);display:block}
.psh-summit .psh-brand::before{clip-path:polygon(0% 89%,39% 8%,53% 37%,29% 89%,40% 89%,69% 27%,100% 89%)}
.psh-phase .psh-brand::before{border-radius:50%;background:repeating-linear-gradient(123deg,#cefa77 0 4px,transparent 4px 6px)}
.psh-olive .psh-brand::before{border-radius:85% 0 85% 0;clip-path:polygon(0 0,100% 0,27% 74%,100% 10%,100% 100%,0 100%)}
.psh-pine .psh-brand::before{clip-path:polygon(50% 0,90% 55%,73% 55%,100% 90%,57% 90%,57% 100%,43% 100%,43% 90%,0 90%,27% 55%,10% 55%)}
.psh-terrace .psh-brand{letter-spacing:.06em;font-family:Georgia,serif}
.psh-terrace .psh-brand::before{border-radius:50% 50% 0 0;background:repeating-radial-gradient(ellipse at bottom,transparent 0 3px,#963719 4px 5px);height:24px}
.psh-root .psh-link a,.psh-root .psh-brand a{color:inherit;text-decoration:none;display:flex;align-items:center;min-height:44px}
.psh-root .psh-link a{padding-inline:10px;border-radius:8px;justify-content:center}
.psh-root .psh-link a:hover,.psh-root .psh-link a:focus-visible{background:var(--psh-hover);text-decoration:underline;text-underline-offset:5px}
.psh-root .psh-action a,.psh-root .psh-action.as-widget{display:inline-flex;align-items:center;justify-content:center;min-height:44px;max-width:100%;text-align:center;overflow-wrap:anywhere;box-sizing:border-box}
.psh-root .psh-action:hover{filter:brightness(.93)}
.psh-root :focus-visible{outline:3px solid currentColor!important;outline-offset:3px}
.psh-root .psh-extra a{min-height:28px}
.psh-olive .psh-extra{justify-content:center!important}
.psh-terrace .psh-nav{width:100%!important;gap:32px!important}
.psh-terrace .psh-bar{display:grid!important;grid-template-columns:1fr auto 1fr}
.psh-terrace .psh-action{justify-self:end}
.psh-root button.psh-toggle{display:none;box-sizing:border-box;cursor:pointer;color:var(--psh-ink);background:transparent;border:1px solid var(--psh-line);border-radius:12px;width:44px;height:44px;padding:0;margin:0;align-items:center;justify-content:center;flex:none}
.psh-root button.psh-toggle::before{content:"";height:2px;width:19px;background:currentColor;box-shadow:0 -6px,0 6px;border-radius:2px}
.psh-root button.psh-toggle[aria-expanded=true]::before,.psh-root button.psh-toggle[aria-expanded=true]::after{content:"";position:absolute;background:currentColor;width:19px;height:2px;box-shadow:none;transform:rotate(45deg)}
.psh-root button.psh-toggle[aria-expanded=true]::after{transform:rotate(-45deg)}
.psh-root.psh-small.psh-bar,.psh-root.psh-small .psh-bar{display:flex!important;padding:12px 16px!important;gap:10px!important}
.psh-root.psh-small .psh-brand{order:0;flex:1 1 110px!important;font-size:20px!important;gap:7px}
.psh-root.psh-small .psh-brand .pagesathi-heading-title{font-size:20px!important}
.psh-root.psh-small .psh-brand::before{width:24px;height:24px}
.psh-root.psh-small .psh-action{order:1;font-size:14px!important}
.psh-root.psh-small .psh-action a,.psh-root.psh-small .psh-action.as-widget{padding:10px 14px!important;font-size:14px!important}
.psh-root.psh-small button.psh-toggle{display:inline-flex;order:2}
.psh-root.psh-small .psh-nav{order:3;width:100%!important;flex-direction:column!important;align-items:stretch!important;gap:0!important;padding:8px 12px!important;border-radius:12px!important}
.psh-root.psh-small .psh-nav .psh-link{width:100%!important;justify-content:center}
.psh-root.psh-small .psh-nav .psh-link :is(.pagesathi-widget-container,.pagesathi-heading-title,a){width:100%}
.psh-root.psh-small .psh-nav .psh-link+.psh-link{border-top:1px solid var(--psh-line)}
.psh-root.psh-small:not(.psh-expanded) .psh-nav{display:none!important}
.psh-root.psh-small .psh-extra{padding:6px 12px!important;justify-content:center!important;gap:10px!important}
.psh-root.psh-small .psh-extra .psh-link a{font-size:13px!important;padding:0 5px}
.psh-root.psh-small .psh-aux{display:none!important}
.psh-root.psh-compact .psh-action{order:4;width:100%!important;justify-content:center}
.psh-root.psh-compact .psh-action :is(a,.pagesathi-widget-container,.pagesathi-button-wrapper){width:100%}
.psh-root.psh-compact:not(.psh-expanded) .psh-action{display:none!important}
.psh-root.psh-small.psh-terrace .psh-nav{border-radius:0!important;--psh-line:#ffffff38}
.psh-root.psh-small.psh-terrace .psh-nav .psh-aux{display:flex!important;color:#fcf5eb!important}
.psh-root.psh-small.psh-terrace .psh-nav .psh-aux .pagesathi-heading-title{color:#fcf5eb!important}

.psh-holder:has(.psh-edit-toggle){display:flex;align-items:center;flex-wrap:wrap}
.psh-holder button.psh-edit-toggle{position:relative;z-index:3;margin:0 22px 0 4px;padding:0;width:36px;min-width:36px;height:36px;display:grid;place-items:center;border:1px solid #cbd5e1;border-radius:9px;color:#152940;background:white}
.psh-holder button.psh-edit-toggle::after{margin:0}
.psh-small .psh-nav .psh-holder:has(.psh-edit-toggle){flex-direction:row;flex-wrap:wrap}
.psh-small .psh-nav .psh-holder:has(.psh-edit-toggle) .pagesathi-heading-title{width:auto!important}
.psh-holder{position:relative;overflow:visible!important}
.psh-holder:has(.psh-sub:not([hidden])),.psh-root:has(.psh-sub:not([hidden])){z-index:100}
.psh-trigger{cursor:pointer}
.psh-trigger::after{content:"";display:inline-block;width:7px;height:7px;border:solid currentColor;border-width:0 2px 2px 0;margin-inline-start:10px;transform:translateY(-2px) rotate(45deg)}
.psh-trigger[aria-expanded=true]::after{transform:translateY(2px) rotate(225deg)}
.psh-sub[hidden]{display:none!important}
.psh-sub{box-sizing:border-box;position:absolute;top:calc(100% + 4px);left:0;width:min(248px,calc(100vw - 24px));max-height:55vh;overflow:auto;background:#fff;color:#182338;padding:6px;border:1px solid #18233822;border-radius:14px;box-shadow:0 14px 32px #11182725;z-index:101;text-align:start}
.psh-holder .psh-sub a,.psh-root .psh-link .psh-sub a{display:flex;align-items:center;justify-content:flex-start;min-height:44px;box-sizing:border-box;padding:9px 14px;font:600 15px/1.4 system-ui;color:#182338;border-radius:9px;overflow-wrap:anywhere;text-decoration:none}
.psh-holder .psh-sub a:is(:hover,:focus-visible){background:#ecf1f7;text-decoration:underline}
.psh-small .psh-nav .psh-holder{flex-direction:column}
.psh-small .psh-nav .psh-sub{position:static;width:100%;margin:4px 0 10px;box-shadow:none}

.psh-root .psh-logo::before{display:none}
.psh-root .psh-logo img{display:block;max-width:min(42vw,190px);max-height:54px;object-fit:contain}
.psh-phase .psh-logo img{background:white;border-radius:8px;padding:5px}
.psh-root .psh-wp{width:auto!important;max-width:100%}
.psh-root .psh-wp .pagesathi-menu-toggle,.psh-root .psh-wp nav.pagesathi-nav-menu--dropdown{display:none!important}
.psh-root .psh-wp nav.pagesathi-nav-menu--main{display:flex!important;width:100%}
.psh-root .psh-wp nav>ul{display:flex;flex-wrap:wrap;justify-content:center;margin:0;padding:0;list-style:none}
.psh-root .psh-wp nav>ul>li>a{display:flex;justify-content:center;align-items:center;min-height:44px;padding:9px 12px;color:var(--psh-ink);font:600 15px/1.4 system-ui;overflow-wrap:anywhere;white-space:normal}
.psh-terrace .psh-wp nav>ul>li>a{color:#fff}
.psh-root .psh-wp nav>ul>li>a:is(:hover,:focus-visible){text-decoration:underline;text-underline-offset:5px;background:var(--psh-hover)}
.psh-root.psh-small .psh-wp nav>ul{width:100%;flex-direction:column}
.psh-root.psh-small .psh-wp nav>ul>li{width:100%}
.psh-root.psh-small .psh-wp nav ul.sub-menu{position:static!important;width:100%!important;max-width:100%!important;margin:0!important}
.psh-root.psh-expanded{z-index:100}
CSS;
}

function floating_css() {
    return <<<'CSS'
[class*="psh-fx-"].as-widget,[class*="psh-fx-"] .pagesathi-button{position:relative;isolation:isolate;box-shadow:0 5px 15px #13223e24}
[class*="psh-fx-"].as-widget{display:inline-flex;align-items:center;justify-content:center;gap:9px}
[class*="psh-fx-"].as-widget svg{width:1em;height:1em;fill:currentColor}
[class*="psh-fx-"] .pagesathi-button:focus-visible{outline:3px solid #1460cc;outline-offset:4px}
@media (prefers-reduced-motion:no-preference){
@keyframes ps-mint{0%,100%{box-shadow:0 5px 15px #13223e24,0 0 0 0 #079c7600}12%{box-shadow:0 5px 15px #13223e24,0 0 0 1px #079c764d}85%{box-shadow:0 5px 15px #13223e24,0 0 0 11px #079c7600}}
@keyframes ps-ring{0%,46%,100%{transform:rotate(0)}9%,27%{transform:rotate(-12deg)}18%,36%{transform:rotate(10deg)}}
@keyframes ps-glint{from{background-position:120% 0}to{background-position:-20% 0}}
@keyframes ps-lift{0%,52%,100%{transform:translateY(0)}25%{transform:translateY(-3px)}}
.psh-fx-pulse.as-widget,.psh-fx-pulse .pagesathi-button{animation:ps-mint 1.8s ease-out .25s 2}
.psh-fx-ring .pagesathi-button-icon{animation:ps-ring 1.9s ease .3s 2}
.psh-fx-lift .pagesathi-button-icon{animation:ps-lift 1.9s ease .3s 2}
.psh-fx-glint.as-widget::after,.psh-fx-glint .pagesathi-button::after{content:"";position:absolute;inset:0;border-radius:inherit;pointer-events:none;background:linear-gradient(115deg,transparent 43%,#ffffff55 50%,transparent 57%) 120% 0/300% 100% no-repeat;animation:ps-glint 1.85s ease-in-out .2s 2}
[class*="psh-fx-"] .pagesathi-button:is(:hover,:focus-visible),[class*="psh-fx-"].as-widget:hover{filter:brightness(1.06);box-shadow:0 6px 20px #13223e36}
.psh-fx-ring:is(:hover,:focus-within) .pagesathi-button-icon{rotate:-10deg}
.psh-fx-lift:is(:hover,:focus-within) .pagesathi-button-icon{translate:0 -3px}
[class*="psh-fx-"] .pagesathi-button-icon{transition:rotate .22s,translate .22s}
}
@media (prefers-reduced-motion:reduce){[class*="psh-fx-"] .pagesathi-button,[class*="psh-fx-"] .pagesathi-button-icon{transition:none!important}}

CSS;
}

function header_js() {
    return <<<'JS'
(()=>{
    if(window.pshNavigationReady)return;
    window.pshNavigationReady=true;
    let serial=0;
    function setup(root){
        const bar=root.matches('.psh-bar')?root:root.querySelector('.psh-bar');
        const menu=root.querySelector('.psh-nav');
        const brand=root.querySelector('.psh-brand');
        const cta=root.querySelector('.psh-action');
        const aux=root.querySelector('.psh-aux');
        if(!bar||!menu||!brand||!cta||root.querySelector('.psh-toggle'))return;
        const toggle=document.createElement('button');
        toggle.className='psh-toggle';
        toggle.type='button';
        if(!menu.id)menu.id='psh-menu-'+(++serial);
        toggle.setAttribute('aria-controls',menu.id);
        const logo=brand.querySelector('img');
        if(logo&&!logo.alt)logo.alt=document.querySelector('meta[property="og:site_name"]')?.content||'Home';
        if(!menu.querySelector('.psh-wp')){
        menu.setAttribute('role','navigation');
        menu.setAttribute('aria-label','Main navigation');
        }
        const edit=document.body.classList.contains('pagesathi-editor-active')||document.body.classList.contains('pagesathi-editor-preview');
        const set=open=>{
            if(!open&&active&&root.contains(active.host))closeSub();
            root.classList.toggle('psh-expanded',open);
            toggle.setAttribute('aria-expanded',String(open));
            toggle.setAttribute('aria-label',open?'Close menu':'Open menu');
        };
        const sync=()=>{
            const w=root.getBoundingClientRect().width;
            const small=w<1025,compact=w<420;
            if(root.classList.contains('psh-small')===small&&root.classList.contains('psh-compact')===compact&&toggle.isConnected)return;
            root.classList.toggle('psh-small',small);
            root.classList.toggle('psh-compact',compact);
            if(!edit){
                if(small){
                    if(aux)menu.prepend(aux);
                    if(compact){
                        brand.after(toggle);
                        menu.after(cta);
                    }else{
                        brand.after(cta);
                        cta.after(toggle);
                    }
                }else{
                    if(aux)brand.before(aux);
                    bar.append(cta,toggle);
                }
            }else if(!toggle.isConnected)bar.append(toggle);
            set(false);
        };
        toggle.addEventListener('click',()=>set(!root.classList.contains('psh-expanded')));
        root.addEventListener('keydown',e=>{
            if(e.key==='Escape'&&root.classList.contains('psh-expanded')){
                set(false);
                toggle.focus();
            }
        });
        if(!edit){
            root.addEventListener('focusout',e=>{if(e.relatedTarget&&!root.contains(e.relatedTarget))set(false);});
            root.addEventListener('click',e=>{if(e.target.closest('a')&&!e.target.closest('.psh-trigger,.has-submenu,.sub-arrow'))set(false);});
        }
        sync();
        if(window.ResizeObserver)new ResizeObserver(sync).observe(root);
        else window.addEventListener('resize',sync);
    }
    let active=null;
    function closeSub(){
        if(!active)return;
        active.panel.hidden=true;
        active.trigger.setAttribute('aria-expanded','false');
        active=null;
    }
    function dropdown(data){
        const host=data.parentElement;
        const trigger=host.querySelector('.pagesathi-heading-title a,.pagesathi-heading-title,a');
        if(!trigger||data.dataset.bound)return;
        const editing=!!data.closest('.pagesathi-element-edit-mode');
        const target=editing?document.createElement('button'):(trigger.querySelector('a')||trigger);
        let items;
        try{items=JSON.parse(data.dataset.links);}catch{return;}
        if(!Array.isArray(items))return;
        const panel=document.createElement('div');
        panel.className='psh-sub';
        panel.id='psh-sub-'+(++serial);
        panel.hidden=true;
        for(const item of items){
            const path=item?.path?.trim?.();
            if(!path||!item.label?.trim?.()||!/^(?:\/(?!\/)|#[\w-]+|https:\/\/[^/])/i.test(path)||/[\s\\]/.test(path))continue;
            const link=document.createElement('a');
            link.textContent=item.label;
            link.href=path;
            if(host.closest('.as-widget')||document.body.matches('.pagesathi-editor-active,.pagesathi-editor-preview'))link.addEventListener('click',e=>e.preventDefault());
            panel.append(link);
        }
        if(!panel.childElementCount)return;
        if(editing){
            target.type='button';
            target.setAttribute('aria-label','Toggle dropdown');
            target.className='psh-edit-toggle';
            target.addEventListener('mousedown',e=>e.stopPropagation());
            trigger.closest('.pagesathi-heading-title').after(target);
        }
        data.dataset.bound='1';
        host.classList.add('psh-holder');
        target.classList.add('psh-trigger');
        target.tabIndex=0;
        target.removeAttribute('aria-disabled');
        target.setAttribute('role','button');
        target.setAttribute('aria-expanded','false');
        target.setAttribute('aria-controls',panel.id);
        host.append(panel);
        const open=()=>{
            closeSub();
            active={panel,trigger:target,host};
            target.setAttribute('aria-expanded','true');
            panel.hidden=false;
            panel.style.transform='';
            if(getComputedStyle(panel).position==='absolute'){
                const rect=panel.getBoundingClientRect();
                panel.style.transform='translateX('+Math.max(8-rect.left,Math.min(0,document.documentElement.clientWidth-8-rect.right))+'px)';
            }
        };
        target.addEventListener('click',e=>{
            e.preventDefault();
            if(editing)e.stopPropagation();
            if(active?.trigger===target)closeSub();else open();
        });
        host.addEventListener('keydown',e=>{
            if(e.key==='Escape'&&active?.trigger===target){
                e.stopPropagation();closeSub();target.focus();
            }else if(e.target===target&&[' ','Enter','ArrowDown'].includes(e.key)){
                e.preventDefault();
                if(e.key==='ArrowDown'){open();panel.firstElementChild.focus();}
                else target.click();
            }
        });
        host.addEventListener('focusout',e=>{if(active?.host===host&&e.relatedTarget&&!host.contains(e.relatedTarget))closeSub();});
    }
    document.addEventListener('click',e=>{if(active&&!active.trigger.contains(e.target))closeSub();},true);
    window.addEventListener('resize',closeSub);
    function start(){
        document.querySelectorAll('.psh-root').forEach(setup);
        document.querySelectorAll('.psh-data:not([data-bound])').forEach(dropdown);
    }
    if(window.MutationObserver)new MutationObserver(records=>{
        if(records.some(row=>Array.from(row.addedNodes).some(el=>el.nodeType===1&&(el.matches('.psh-data,.psh-root')||el.querySelector('.psh-data,.psh-root')))))start();
    }).observe(document.documentElement,{childList:true,subtree:true});

    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
    document.addEventListener('click',e=>document.querySelectorAll('.psh-root.psh-expanded').forEach(root=>{
        if(!root.contains(e.target)&&!document.body.classList.contains('pagesathi-editor-active'))root.querySelector('.psh-toggle')?.click();
    }));
    if(window.jQuery)window.jQuery(window).on('pagesathi/frontend/init',()=>window.pagesathiFrontend?.hooks?.addAction('frontend/element_ready/container',start));
})();

JS;
}

function header_styles() {
    static $added = false;
    if ( ! $added && wp_style_is( 'pagesathi-frontend', 'registered' ) ) {
        $added = wp_add_inline_style( 'pagesathi-frontend', header_css() );
    }
}
function header_script() {
    static $added = false;
    if ( ! $added && wp_script_is( 'pagesathi-frontend', 'registered' ) ) {
        $added = wp_add_inline_script( 'pagesathi-frontend', header_js() );
    }
}
add_action( 'pagesathi/preview/enqueue_styles', __NAMESPACE__ . '\\header_styles' );
add_action( 'pagesathi/preview/enqueue_scripts', __NAMESPACE__ . '\\header_script' );
// Use rendered markup, including cached elements and Theme Builder documents.
// The editor preview keeps the full bundle for widgets inserted after page load.
add_filter( 'pagesathi/frontend/the_content', static function ( $html ) {
    static $nav = false, $motion = false;
    if ( ! is_string( $html ) || did_action( 'pagesathi/preview/enqueue_styles' ) || false === strpos( $html, 'psh-' ) ) {
        return $html;
    }
    static $launch = false;
    if ( ! $launch && false !== strpos( $html, 'psh-launch' ) ) {
        $launch = true;
        $html = '<style id="ps-cloud-launch">' . launch_css() . '</style>' . $html;
    }
    if ( ! $nav && preg_match( '~\bclass=["\x27][^"\x27<>]*\bpsh-(?:root|data)\b~', $html ) ) {
        $nav = true;
        $html = '<style id="ps-cloud-navigation">' . navigation_css() . '</style>' . $html
            . wp_get_inline_script_tag( header_js(), [ 'id' => 'ps-cloud-menu' ] );
    }
    if ( ! $motion && preg_match( '~\bclass=["\x27][^"\x27<>]*\bpsh-fx-(?:ring|glint|pulse|lift)\b~', $html ) ) {
        $motion = true;
        $html = '<style id="ps-cloud-motion">' . floating_css() . '</style>' . $html;
    }
    return $html;
}, 20 );
