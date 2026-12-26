<?php

if (!defined('ABSPATH')) {
    exit;
}

function pagesathi_admin_slugs() {
    return [
        'elementor' => 'pagesathi-dashboard',
        'elementor-home' => 'pagesathi-home',
        'elementor-app' => 'pagesathi-app',
        'elementor-theme-builder' => 'pagesathi-site-editor',
        'elementor-license' => 'pagesathi-license',
        'elementor-tools' => 'pagesathi-tools',
        'elementor-settings' => 'pagesathi-settings',
        'elementor-system-info' => 'pagesathi-system-info',
        'elementor-role-manager' => 'pagesathi-role-manager',
        'elementor-element-manager' => 'pagesathi-element-manager',
        'elementor-apps' => 'pagesathi-apps',
        'elementor-connect' => 'pagesathi-connect',
        'elementor-connect-account' => 'pagesathi-connect-account',
        'elementor-mcp' => 'pagesathi-mcp',
        'elementor-agents-ready' => 'pagesathi-agents-ready',
        'elementor-agent-access' => 'pagesathi-agent-access',
        'elementor-pro-notes-proxy' => 'pagesathi-pro-notes-proxy',
        'elementor-one-upgrade' => 'pagesathi-one-upgrade',
        'go_elementor_pro' => 'pagesathi-upgrade',
        'elementor_custom_code' => 'pagesathi-custom-code',
        'elementor_custom_fonts' => 'pagesathi-custom-fonts',
        'elementor_custom_icons' => 'pagesathi-custom-icons',
        'elementor-custom-elements' => 'pagesathi-custom-elements',
        'elementor-third-party-pages' => 'pagesathi-third-party-pages',
        'elementor_pro_renew_license_menu_link' => 'pagesathi-renew-license',
        'elementor_pro_upgrade_license_menu_link' => 'pagesathi-upgrade-license',
    ];
}

function pagesathi_admin_route_values() {
    $post_types = [
        'elementor_library' => 'pagesathi_library',
        'elementor_font' => 'pagesathi_font',
        'elementor_icons' => 'pagesathi_icons',
        'elementor_snippet' => 'pagesathi_snippet',
        'elementor_component' => 'pagesathi_component',
    ];
    $taxonomies = [
        'elementor_font_type' => 'pagesathi_font_type',
        'elementor_library_type' => 'pagesathi_library_type',
        'elementor_library_category' => 'pagesathi_library_category',
    ];
    return [
        'admin.php' => ['page' => pagesathi_admin_slugs()],
        'post.php' => ['action' => ['elementor' => 'pagesathi']],
        'edit.php' => ['post_type' => $post_types],
        'post-new.php' => ['post_type' => $post_types],
        'edit-tags.php' => ['post_type' => $post_types, 'taxonomy' => $taxonomies],
        'term.php' => ['post_type' => $post_types, 'taxonomy' => $taxonomies],
    ];
}

function pagesathi_admin_route_keys($screen) {
    return $screen === 'edit.php' ? [
        'elementor_library_type' => 'pagesathi_library_type',
        'elementor_library_category' => 'pagesathi_library_category',
    ] : [];
}

function pagesathi_branded_admin_url($url, $nested = false) {
    if (defined('ELEMENTOR_VERSION')) {
        return $url;
    }
    if (!is_string($url) || strpos($url, '?') === false) {
        return $url;
    }
    $parts = wp_parse_url($url);
    $site = wp_parse_url(get_option('siteurl'));
    $screen = basename($parts['path'] ?? '');
    $routes = pagesathi_admin_route_values();
    if (!$parts || !isset($parts['query'])
        || !isset($routes[$screen])
        || (isset($parts['host']) && (strcasecmp($parts['host'], $site['host'] ?? '') !== 0 || ($parts['port'] ?? null) !== ($site['port'] ?? null)))) {
        return $url;
    }
    $keys = pagesathi_admin_route_keys($screen);
    [$address, $tail] = explode('?', $url, 2);
    [$query, $fragment] = array_pad(explode('#', $tail, 2), 2, null);
    $pairs = explode('&', $query);
    foreach ($pairs as &$pair) {
        [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
        $decoded = urldecode($value);
        if (isset($routes[$screen][$key][$decoded])) {
            $pair = $key . '=' . $routes[$screen][$key][$decoded];
        } elseif (isset($keys[$key])) {
            $pair = $keys[$key] . '=' . $value;
        } elseif ($key === 'return_to' && !$nested) {
            $destination = pagesathi_branded_admin_url($decoded, true);
            if ($destination !== $decoded) {
                $pair = 'return_to=' . rawurlencode($destination);
            }
        }
    }
    return $address . '?' . implode('&', $pairs) . ($fragment === null ? '' : '#' . $fragment);
}

add_filter('admin_url', 'pagesathi_branded_admin_url');
add_filter('wp_redirect', 'pagesathi_branded_admin_url');
add_filter('pagesathi/document/urls/edit', 'pagesathi_branded_admin_url', PHP_INT_MAX);

function pagesathi_branded_preview_url($url) {
    return preg_replace(
        ['/(?<=[?&])elementor_library(?=[=&]|$)/', '/(?<=[?&]post_type=)elementor_library(?=[&#]|$)/', '/(?<=[?&])elementor_component(?=[=&]|$)/', '/(?<=[?&]post_type=)elementor_component(?=[&#]|$)/'],
        ['pagesathi_library', 'pagesathi_library', 'pagesathi_component', 'pagesathi_component'],
        $url
    );
}

add_filter('pagesathi/document/urls/preview', 'pagesathi_branded_preview_url', PHP_INT_MAX);
add_filter('pagesathi/document/urls/wp_preview', 'pagesathi_branded_preview_url', PHP_INT_MAX);
add_filter('pagesathi/document/wp_preview_url', 'pagesathi_branded_preview_url', PHP_INT_MAX);

// Only routing information is read here. Actions still require their own permissions and nonce.
/**
 * Read-only UI selectors. Never use a URL selector to authorize a write.
 * Read the current request each time because the coexistence router can remap slugs.
 * Reject arrays and invalid strings instead of silently turning them into valid IDs.
 */
final class PageSathi_View_Query {
    public static function token( string $name ): ?string {
        return self::validate_token( self::inputs( [ $name ] )[ $name ] ?? null );
    }

    /** Strict, read-only routing for both GET and POST. Authorization belongs to the handler. */
    public static function request_choice( string $name, array $allowed ): ?string {
        if ( ! in_array( $name, [ 'action', 'mode' ], true ) ) {
            return null;
        }
        $fields = array_intersect_key( $_REQUEST, [ 'action' => true, 'mode' => true ] );
        if ( ! is_string( $fields[ $name ] ?? null ) ) {
            return null;
        }
        $value = filter_var( wp_unslash( $fields[ $name ] ), FILTER_VALIDATE_REGEXP, [
            'options' => [ 'regexp' => '/\A[a-zA-Z0-9_.:-]+\z/' ],
        ] );
        return false !== $value && in_array( $value, $allowed, true ) ? $value : null;
    }

    private static function inputs( array $names ): array {
        return array_intersect_key( $_GET, array_fill_keys( $names, true ) );
    }

    private static function validate_token( $raw ): ?string {
        if ( ! is_string( $raw ) && ! is_int( $raw ) ) {
            return null;
        }
        $value = filter_var( wp_unslash( $raw ), FILTER_VALIDATE_REGEXP, [
            'options' => [ 'regexp' => '/\A[A-Za-z0-9_.-]{0,191}\z/' ],
        ] );
        return false === $value ? null : $value;
    }

    public static function id( string $name ): int {
        $value = self::token( $name );
        return $value && ctype_digit( $value ) ? (int) filter_var( $value, FILTER_VALIDATE_INT, [
            'options' => [ 'min_range' => 1 ],
        ] ) : 0;
    }

    public static function admin_path(): ?string {
        $raw = self::inputs( [ 'path' ] )['path'] ?? null;
        if ( ! is_string( $raw ) ) {
            return null;
        }
        $path = wp_unslash( $raw );
        return preg_match( '~\A/[a-zA-Z0-9/_-]+\z~', $path ) ? $path : null;
    }

    public static function routes( array $names ): array {
        $routes = [];
        foreach ( self::inputs( $names ) as $name => $raw ) {
            if ( 'post_type' === $name && is_array( $raw ) ) {
                $types = filter_var( wp_unslash( $raw ), FILTER_VALIDATE_REGEXP, [
                    'flags' => FILTER_REQUIRE_ARRAY,
                    'options' => [ 'regexp' => '/\A[a-z0-9_-]+\z/' ],
                ] );
                $routes[ $name ] = array_values( array_filter( $types, 'is_string' ) );
            } else {
                $value = self::validate_token( $raw );
                $routes[ $name ] = null === $value || '' === $value ? false : $value;
            }
        }
        return $routes;
    }
}

function pagesathi_route_query() {
    $routes = pagesathi_admin_route_values();
    $keys = array_merge(
        ['action','page','elementor','elementor-preview','pagesathi-preview','post_type','taxonomy','elementor-clear-log','elementor_usage_recalc'],
        array_keys($routes['edit.php']['post_type']),
        array_keys($routes['edit-tags.php']['taxonomy'])
    );
    return PageSathi_View_Query::routes( $keys );
}

add_action('plugins_loaded', static function () {
    // The upstream plugin owns its editor, admin routes and preview iframe.
    if (defined('ELEMENTOR_VERSION')) {
        return;
    }
    $query = pagesathi_route_query();
    // Reject legacy editor and preview URLs.
    $legacy_component_path = preg_match('~(?:^|/)elementor_component(?:/|$)~', (string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '', PHP_URL_PATH)) === 1;
    $legacy_edit = isset($query['elementor']) || $legacy_component_path;
    $legacy_iframe = isset($query['elementor-preview']);
    $routes = pagesathi_admin_route_values();
    $legacy_post_types = array_keys($routes['edit.php']['post_type']);
    $legacy_taxonomies = array_keys($routes['edit-tags.php']['taxonomy']);
    $legacy_query = array_intersect(array_keys($query), array_merge($legacy_post_types, $legacy_taxonomies));
    $requested_types = $query['post_type'] ?? [];
    $requested_types = is_array($requested_types) ? array_filter($requested_types, 'is_string') : [$requested_types];
    $legacy_type = array_intersect(array_filter($requested_types, 'is_string'), $legacy_post_types);
    $requested_taxonomy = $query['taxonomy'] ?? null;
    $legacy_taxonomy = is_string($requested_taxonomy) && in_array($requested_taxonomy, $legacy_taxonomies, true);
    // Reject owned legacy public routes; stored data and REST readers remain independent.
    if (!is_admin() && ($legacy_edit || $legacy_iframe || $legacy_query || $legacy_type || $legacy_taxonomy)) {
        add_action('template_redirect', static function () {
            wp_die('This PageSathi editor or preview URL is no longer available.', 'Page not found', ['response' => 404]);
        }, 0);
    }

    $preview = $query['pagesathi-preview'] ?? null;
    $is_editor_preview = is_string($preview) && ctype_digit($preview);
    if (isset($query['pagesathi-preview']) && !$is_editor_preview) {
        unset($_GET['pagesathi-preview'], $_REQUEST['pagesathi-preview']);
    }
}, -100);

function pagesathi_legacy_url_not_found() {
    add_action('admin_init', static function () {
        wp_die('This PageSathi admin URL is no longer available.', 'Page not found', ['response' => 404]);
    }, -100);
}

add_action('plugins_loaded', static function () {
    // The upstream plugin owns its editor, admin routes and preview iframe.
    if (defined('ELEMENTOR_VERSION')) {
        return;
    }
    $query = pagesathi_route_query();
    if (!is_admin()) {
        return;
    }
    $screen = $GLOBALS['pagenow'] ?? '';
    foreach (pagesathi_admin_route_keys($screen) as $legacy_key => $canonical_key) {
        if (array_key_exists($legacy_key, $query)) {
            pagesathi_legacy_url_not_found();
            return;
        }
    }
    if (isset($query['elementor-clear-log']) || isset($query['elementor_usage_recalc'])) {
        pagesathi_legacy_url_not_found();
        return;
    }
    if ($screen === 'edit.php' && ($query['action'] ?? '') === 'elementor_new_post') {
        pagesathi_legacy_url_not_found();
        return;
    }
    if ($screen === 'post.php') {
        $action = $query['action'] ?? '';
        if ($action === 'elementor') {
            pagesathi_legacy_url_not_found();
        }
        return;
    }
    foreach (pagesathi_admin_route_values()[$screen] ?? [] as $key => $aliases) {
        $value = $query[$key] ?? null;
        if (!is_string($value)) {
            continue;
        }
        if ($screen === 'admin.php' && isset($aliases[$value])) {
            pagesathi_legacy_url_not_found();
            return;
        }
        if (in_array($key, ['post_type', 'taxonomy'], true)) {
            if (isset($aliases[$value])) {
                pagesathi_legacy_url_not_found();
                return;
            }
            continue;
        }
        $legacy = array_flip($aliases)[$value] ?? null;
        if ($legacy !== null && !($screen === 'admin.php' && in_array($value, ['pagesathi-dashboard', 'pagesathi-element-manager', 'pagesathi-app', 'pagesathi-apps', 'pagesathi-home', 'pagesathi-custom-fonts', 'pagesathi-custom-icons', 'pagesathi-custom-code', 'pagesathi-system-info', 'pagesathi-role-manager', 'pagesathi-tools', 'pagesathi-settings', 'pagesathi-agents-ready', 'pagesathi-agent-access', 'pagesathi-pro-notes-proxy', 'pagesathi-connect', 'pagesathi-connect-account', 'pagesathi-mcp', 'pagesathi-license', 'pagesathi-renew-license', 'pagesathi-upgrade-license'], true))) {
            $_GET[$key] = $_REQUEST[$key] = $legacy;
        }
    }
}, -100);

function pagesathi_enqueue_admin_slug_links() {
    if (defined('ELEMENTOR_VERSION')) {
        return;
    }
    $file = 'assets/js/pagesathi-admin-slugs.js';
    wp_enqueue_script('pagesathi-admin-slugs', plugins_url($file, PAGESATHI__FILE__), [], (string) filemtime(PAGESATHI_PATH . $file), true);
    // The static legacy-input contract lives with its only client consumer.
    // Keep admin HTML free of a duplicate legacy route/config payload.
}

add_action('admin_enqueue_scripts', 'pagesathi_enqueue_admin_slug_links');
add_action('wp_enqueue_scripts', static function () {
    if (is_admin_bar_showing()) {
        pagesathi_enqueue_admin_slug_links();
    }
});
add_action('pagesathi/app/init', 'pagesathi_enqueue_admin_slug_links');
add_action('pagesathi/editor/after_enqueue_scripts', 'pagesathi_enqueue_admin_slug_links');
