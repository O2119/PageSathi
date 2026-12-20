<?php
/** Presentation adapters for the existing Classic and Atomic inspectors. */
if (!defined('ABSPATH')) { exit; }

add_action('pagesathi/editor/before_enqueue_scripts', static function () {
    static $registered = false;
    if ($registered) { return; }
    $registered = true;
    $file = 'assets/js/pagesathi-common-inspector' . (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : '.min') . '.js';
    wp_register_script('pagesathi-common-inspector', plugins_url($file, PAGESATHI__FILE__), ['react','react-dom','wp-i18n'], (string) filemtime(PAGESATHI_PATH . $file), true);
    wp_add_inline_script('pagesathi-common-inspector', 'window.pagesathiInspectorConfig = {scope:"all"};', 'before');
    foreach (['pagesathi-editor','pagesathi-v2-editor-editing-panel'] as $handle) {
        $script = wp_scripts()->registered[$handle] ?? null;
        if ($script && !in_array('pagesathi-common-inspector', $script->deps, true)) {
            $script->deps[] = 'pagesathi-common-inspector';
        }
    }
    wp_enqueue_script('pagesathi-common-inspector');
}, 5);

add_action('pagesathi/editor/after_enqueue_styles', static function () {
    $file = 'assets/css/pagesathi-common-inspector.css';
    wp_enqueue_style('pagesathi-common-inspector', plugins_url($file, PAGESATHI__FILE__), ['pagesathi-editor'], (string) filemtime(PAGESATHI_PATH . $file));
});
