<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/pagesathi-admin-slugs.php';
require_once __DIR__ . '/pagesathi-canonical-markup.php';
require_once __DIR__ . '/pagesathi-openai.php';
require_once __DIR__ . '/pagesathi-cloud.php';
require_once __DIR__ . '/pagesathi-code-view.php';
require_once __DIR__ . '/pagesathi-inspector.php';

add_action('pagesathi/editor/after_enqueue_scripts', static function () {
    $file = 'assets/js/pagesathi-code-view.js';
    wp_enqueue_script('pagesathi-code-view', plugins_url($file, PAGESATHI__FILE__), ['pagesathi-v2-editor-app-bar'], (string) filemtime(PAGESATHI_PATH . $file), true);
});
add_action('pagesathi/editor/after_enqueue_styles', static function () {
    $file = 'assets/css/pagesathi-code-view.css';
    wp_enqueue_style('pagesathi-code-view', plugins_url($file, PAGESATHI__FILE__), [], (string) filemtime(PAGESATHI_PATH . $file));
});

function pagesathi_print_edit_button_icon() {
    printf(
        '<img class="pagesathi-edit-button-icon" src="%s" width="20" height="20" alt="">',
        esc_url(plugins_url('assets/images/pagesathi-monogram.svg', PAGESATHI__FILE__))
    );
}

function pagesathi_help_center_url() {
    $help_page = get_page_by_path('pagesathi-help');
    if ($help_page && 'publish' === $help_page->post_status) {
        $url = get_permalink($help_page);
        if (is_string($url) && esc_url_raw($url)) {
            return esc_url_raw($url);
        }
    }
    return admin_url('admin.php?page=pagesathi-help-center');
}

function pagesathi_render_help_center() {
    if (!current_user_can('read')) {
        wp_die(esc_html__('You are not allowed to access this page.', 'pagesathi'));
    }
    echo '<div class="wrap"><h1>' . esc_html__('PageSathi Help Center', 'pagesathi') . '</h1>';
    echo '<h2>' . esc_html__('Edit a page', 'pagesathi') . '</h2><p>' . esc_html__('Open a page with PageSathi, select an element, and use Content, Style and Advanced to change it. Preview responsive layouts before saving.', 'pagesathi') . '</p>';
    echo '<h2>' . esc_html__('Templates', 'pagesathi') . '</h2><p>' . esc_html__('Use Theme Builder for headers, footers and page templates. Check display conditions and preview context when a template is not visible.', 'pagesathi') . '</p>';
    echo '<h2>' . esc_html__('Saved changes', 'pagesathi') . '</h2><p>' . esc_html__('Save or publish your document, then reload to verify it. Back up your site before updating plugins.', 'pagesathi') . '</p>';
    if (current_user_can('view_site_health_checks')) {
        printf('<p><a href="%s">%s</a></p>', esc_url(admin_url('site-health.php')), esc_html__('Open WordPress Site Health', 'pagesathi'));
    }
    echo '</div>';
}

add_action('admin_menu', static function () {
    global $menu;
    $url = pagesathi_help_center_url();
    $local_help = admin_url('admin.php?page=pagesathi-help-center');
    foreach (['pagesathi-home', 'pagesathi-dashboard'] as $parent) {
        if (!in_array($parent, array_column($menu, 2), true)) {
            continue;
        }
        $hook = add_submenu_page($parent, 'PageSathi Help Center', 'Help Center', 'read', 'pagesathi-help-center', 'pagesathi_render_help_center');
        if ($hook && $url !== $local_help) {
            add_action('load-' . $hook, static function () use ($url) {
                wp_safe_redirect($url);
                exit;
            });
        }
        break;
    }
}, 10010);

function pagesathi_brand_label($label) {
    // Compatibility shim: brand owned UI in its source, never rewrite provider or user text.
    return $label;
}

function pagesathi_register_editor_branding() {
    // Compatibility shim. Global translation replacement is intentionally no longer registered.
}

function pagesathi_app_asset_tag_attributes($attributes) {
    // Compatibility shim: each owned producer supplies its canonical ID.
    return $attributes;
}


function pagesathi_enqueue_brand_icon() {
    $file = 'assets/css/pagesathi-branding.css';
    wp_enqueue_style(
        'pagesathi-branding',
        plugins_url($file, PAGESATHI__FILE__),
        [],
        (string) filemtime(PAGESATHI_PATH . $file)
    );
}

add_action('admin_enqueue_scripts', 'pagesathi_enqueue_brand_icon');
add_action('pagesathi/frontend/after_enqueue_styles', 'pagesathi_enqueue_brand_icon');
add_action('pagesathi/editor/after_enqueue_styles', 'pagesathi_enqueue_brand_icon');
add_action('pagesathi/app/init', 'pagesathi_enqueue_brand_icon');

function pagesathi_enqueue_template_library_ui() {
    $file = 'assets/css/pagesathi-template-library-ui.css';
    wp_enqueue_style(
        'pagesathi-template-library-ui',
        plugins_url($file, PAGESATHI__FILE__),
        ['pagesathi-editor', 'pagesathi-branding'],
        (string) filemtime(PAGESATHI_PATH . $file)
    );
}
add_action('pagesathi/editor/after_enqueue_styles', 'pagesathi_enqueue_template_library_ui', 20);


add_action('pagesathi/editor/after_enqueue_scripts', static function () {
    $file = 'assets/js/pagesathi-spacing-guides.js';
    wp_enqueue_script('pagesathi-spacing-guides', plugins_url($file, PAGESATHI__FILE__), ['pagesathi-v2-editor-app-bar'], (string) filemtime(PAGESATHI_PATH . $file), true);
});

add_action('pagesathi/editor/after_enqueue_styles', static function () {
    $file = 'assets/css/pagesathi-spacing-guides.css';
    wp_enqueue_style('pagesathi-spacing-guides', plugins_url($file, PAGESATHI__FILE__), [], (string) filemtime(PAGESATHI_PATH . $file));
});

function pagesathi_owned_asset_cache_version(): string {
    return '270';
}

/** Publish owned Home assets through PageSathi's public distribution path. */
/** Emit one canonical Component catalog; stored aliases remain backend readers. */
function pagesathi_public_app_ui_config(array $config): array {
    if (!\PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state()) {
        return $config;
    }
    $component = \PageSathi\Modules\Components\Documents\Component::TYPE;
    $legacy = \PageSathi\Modules\Components\Documents\Component::LEGACY_TYPE;
    foreach (['import-export', 'import-export-customization'] as $key) {
        if (!isset($config[$key]) || !is_array($config[$key])) {
            continue;
        }
        $types = $config[$key]['pagesathiPostTypes'] ?? [];
        if (is_array($types) && in_array($component, $types, true)) {
            $config[$key]['pagesathiPostTypes'] = array_values(array_filter($types, static function ($type) use ($legacy) {
                return $type !== $legacy;
            }));
        }
        if (isset($config[$key]['summaryTitles']['content'][$component])) {
            unset($config[$key]['summaryTitles']['content'][$legacy]);
        }
    }
    return $config;
}

function pagesathi_accent_asset_version($src) {
    $path = wp_parse_url($src, PHP_URL_PATH);
    if (!is_string($path)) {
        return $src;
    }
    if (preg_match('~/(?:pagesathi/assets|pagesathi-pro/assets|pagesathi/vendor/elementor/wp-one-package/assets)/.+\.(?:js|css)$~', $path)) {
        $src = add_query_arg('ps_assets', pagesathi_owned_asset_cache_version(), $src);
    }
    $button_asset = '~/(?:pagesathi|pagesathi-pro)/assets/(?:css/(?:templates/)?(?:frontend|widget-(?:posts|form|loop-grid|woocommerce-menu-cart))(?:-rtl)*(?:\.min)?\.css|js/(?:app|editor|elements-handlers)(?:\.min)?\.js)$~';
    if (preg_match($button_asset, $path)) {
        $src = add_query_arg('ps_button', '1', $src);
    }
    $heading_asset = '~/(?:pagesathi/assets/(?:css/(?:templates/)?(?:frontend|widget-heading(?:-rtl)?)(?:\.min)?\.css|js/(?:editor|app)(?:\.min)?\.js)|hostinger-ai-theme/assets/css/style\.min\.css)$~';
    if (preg_match($heading_asset, $path)) {
        $src = add_query_arg('ps_heading', '1', $src);
    }
    $text_image_asset = '~/(?:pagesathi/assets/css/(?:templates/)?(?:frontend|widget-(?:text-editor|image)(?:-rtl)?)(?:\.min)?\.css|hostinger-ai-theme/assets/css/style\.min\.css)$~';
    if (preg_match($text_image_asset, $path)) {
        $src = add_query_arg('ps_text_image', '1', $src);
    }
    if (preg_match('~/pagesathi/assets/css/(?:templates/)?(?:frontend|widget-icon-list)(?:-rtl)?(?:\.min)?\.css$~', $path)) {
        $src = add_query_arg('ps_icons', '1', $src);
    }
    if (preg_match('~/pagesathi-pro/assets/(?:css/(?:templates/)?widget-(?:off-canvas|nav-menu)(?:-rtl)*(?:\.min)?\.css|js/(?:elements-handlers|editor)(?:\.min)?\.js)$~', $path)) {
        $src = add_query_arg('ps_menu', '1', $src);
    }
    if (preg_match('~/(?:pagesathi|pagesathi-pro)/assets/(?:css/(?:templates/)?widget-(?:image-gallery|gallery)(?:-rtl)*(?:\.min)?\.css|js/elements-handlers(?:\.min)?\.js)$~', $path)) {
        $src = add_query_arg('ps_gallery', '1', $src);
    }
    if (preg_match('~/pagesathi/assets/css/widget-image-carousel(?:-rtl)?(?:\.min)?\.css$~', $path)) {
        $src = add_query_arg('ps_carousel', '1', $src);
    }
    if (preg_match('~/pagesathi/assets/(?:css/(?:templates/)?widget-(?:nested-)?tabs(?:-rtl)?(?:\.min)?\.css|js/editor(?:\.min)?\.js)$~', $path)) {
        $src = add_query_arg('ps_tabs', '1', $src);
    }
    $ui_asset = '~/(?:pagesathi|pagesathi-pro)/assets/(?:'
        . 'css/(?:[^/]+/)*(?:admin|app|conversion-banner|custom-code|editor(?:-one(?:-common)?|-preview)?|preview|theme-(?:light|dark))(?:-rtl)?(?:\.min)?\.css'
        . '|js/packages/(?:ui/ui|editor-mcp/editor-mcp)(?:\.min)?\.js)$~';
    return preg_match($ui_asset, $path) ? add_query_arg('ps_accent', 'e66a2c', $src) : $src;
}

add_filter('style_loader_src', 'pagesathi_accent_asset_version');
add_filter('script_loader_src', 'pagesathi_accent_asset_version');

add_filter('script_loader_src', static function ($src, $handle) {
    $path = wp_parse_url($src, PHP_URL_PATH);
    if (is_string($path) && preg_match('~/pagesathi/assets/js/packages/editor-current-user/editor-current-user(?:\.min)?\.js$~', $path)) {
        return add_query_arg('ps_routes', '1', $src);
    }
    if (is_string($path) && preg_match('~/pagesathi/assets/js/(?:common|app|app-packages|checklist)(?:\.min)?\.js$~', $path)) {
        return add_query_arg('ps_routes', '2', $src);
    }
    if ($handle === 'pagesathi-v2-editor-global-classes') {
        return add_query_arg('ps_intro', '1', $src);
    }
    return in_array($handle, ['pagesathi-pro-editor', 'e-wc-product-editor'], true) ? add_query_arg('ps_edit_action', '1', $src) : $src;
}, 10, 2);
