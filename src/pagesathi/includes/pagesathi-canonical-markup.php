<?php
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/pagesathi-class-selectors.php';
require_once __DIR__ . '/pagesathi-theme-class-adapter.php';

/** Owned output uses one class namespace; historical metadata remains readable. */
function pagesathi_uses_canonical_markup($document = null): bool { return true; }

function pagesathi_markup_classes(string $canonical, string $legacy = '', $document = null): string {
    return implode(' ', array_unique(preg_split('/[\t\n\f\r ]+/', trim($canonical), -1, PREG_SPLIT_NO_EMPTY)));
}

add_filter('pagesathi/document/config', static function (array $config, $post_id): array {
    $config['canonical_markup'] = true;
    return $config;
}, 10, 2);

add_action('pagesathi/editor/after_enqueue_scripts', static function () {
    $file = 'assets/js/pagesathi-canonical-markup.js';
    wp_enqueue_script('pagesathi-canonical-markup', plugins_url($file, PAGESATHI__FILE__), ['pagesathi-editor'], (string) filemtime(PAGESATHI_PATH . $file), true);
}, 1);

/** Preserve the theme's AOS attributes and visibility rules under its canonical class. */
function pagesathi_canonicalize_theme_animation_class($element): void {
    if (!pagesathi_uses_canonical_markup()) {
        return;
    }
    $classes = $element->get_render_attributes('_wrapper', 'class');
    if (!in_array('hostinger-elementor-aos', (array) $classes, true)) {
        return;
    }
    $element->remove_render_attribute('_wrapper', 'class', 'hostinger-elementor-aos');
    if (!in_array('hostinger-pagesathi-aos', (array) $classes, true)) {
        $element->add_render_attribute('_wrapper', 'class', 'hostinger-pagesathi-aos');
    }
}

add_action('pagesathi/frontend/section/before_render', 'pagesathi_canonicalize_theme_animation_class', PHP_INT_MAX);
add_action('pagesathi/frontend/container/before_render', 'pagesathi_canonicalize_theme_animation_class', PHP_INT_MAX);
add_action('pagesathi/frontend/after_enqueue_styles', static function () {
    wp_add_inline_style('pagesathi-frontend', '.hostinger-pagesathi-aos{opacity:0}.hostinger-pagesathi-aos.aos-animate{opacity:1}');
});
