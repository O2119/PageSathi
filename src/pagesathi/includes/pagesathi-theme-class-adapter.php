<?php
if (!defined('ABSPATH')) { exit; }

/** Migrate this registered theme widget's owned markup without editing theme files or form API contracts. */
add_filter('pagesathi/widget/render_content', static function ($content, $widget) {
    if ('hostinger-contact-form' !== $widget->get_name() || !class_exists('WP_HTML_Tag_Processor')) { return $content; }
    $processor = new WP_HTML_Tag_Processor($content);
    while ($processor->next_tag()) {
        $classes = $processor->get_attribute('class');
        if (!is_string($classes)) { continue; }
        $tokens = preg_split('/[\t\n\f\r ]+/', trim($classes), -1, PREG_SPLIT_NO_EMPTY);
        $canonical = array_values(array_unique(array_map('pagesathi_canonical_class_token', $tokens)));
        if (implode(' ', $canonical) !== $classes) { $processor->set_attribute('class', implode(' ', $canonical)); }
    }
    return $processor->get_updated_html();
}, 100, 2);

add_action('pagesathi/frontend/after_register_scripts', static function () {
    $scripts = wp_scripts();
    $legacy = $scripts->registered['hostinger-elementor-widgets'] ?? null;
    if (!$legacy || 'hostinger-ai-theme' !== get_template()) { return; }
    $file = 'assets/js/pagesathi-theme-contact-form.js';
    wp_register_script('pagesathi-theme-contact-form', plugins_url($file, PAGESATHI__FILE__), ['pagesathi-frontend'], (string) filemtime(PAGESATHI_PATH . $file), true);
    $scripts->registered['pagesathi-theme-contact-form']->extra = $legacy->extra;
    $legacy->src = false;
    $legacy->deps = ['pagesathi-theme-contact-form'];
    $legacy->extra = ['group' => 1];
}, 100);

add_action('pagesathi/frontend/after_register_styles', static function () {
    if ('hostinger-ai-theme' !== get_template()) { return; }
    $file = 'assets/css/pagesathi-theme-contact-form.css';
    wp_register_style('pagesathi-theme-contact-form', plugins_url($file, PAGESATHI__FILE__), [], (string) filemtime(PAGESATHI_PATH . $file));
    wp_register_style('hostinger-elementor-contact-form-styles', false, ['pagesathi-theme-contact-form'], null);
}, 100);
