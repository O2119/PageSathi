<?php
/** PageSathi unified element registration. Native legacy registrations remain intact. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

// The picker describes capabilities rather than their internal rendering engine.
// Category identities and third-party metadata remain unchanged.
add_filter( 'pagesathi/elements/categories', static function ( array $categories ) {
    $titles = [ 'basic' => __( 'Elements', 'pagesathi' ),
        \PageSathi\Elements_Manager::CATEGORY_ATOMIC_ELEMENTS => __( 'Specialized elements', 'pagesathi' ),
        \PageSathi\Elements_Manager::CATEGORY_ATOMIC_FORM => __( 'Forms & fields', 'pagesathi' ) ];
    foreach ( $titles as $id => $title ) {
        if ( isset( $categories[ $id ] ) ) { $categories[ $id ]['title'] = $title; }
    }
    $first = [];
    foreach ( [ \PageSathi\Elements_Manager::CATEGORY_FAVORITES, 'basic', 'layout' ] as $id ) {
        if ( isset( $categories[ $id ] ) ) { $first[ $id ] = $categories[ $id ]; }
    }
    return $first + $categories;
}, 30 );

// Config-only picker adapters. Native types/readers remain registered, so old
// saved documents and their nested structures keep their original edit/render path.
add_filter( 'pagesathi/element/config', static function ( $config, $element ) {
    $replacements = [
        'heading' => 'ps-heading', 'e-heading' => 'ps-heading',
        'button' => 'ps-button', 'e-button' => 'ps-button',
        'image' => 'ps-image', 'e-image' => 'ps-image',
        'container' => 'ps-container', 'e-div-block' => 'ps-container',
        'e-flexbox' => 'ps-container', 'e-grid' => 'ps-container',
        'divider' => 'ps-divider', 'icon' => 'ps-icon', 'video' => 'ps-video',
        'google_maps' => 'ps-map',
    ];
    $replacement = $replacements[ $element->get_name() ] ?? null;
    if ( $replacement ) {
        $config['show_in_panel'] = false;
        $config['hide_on_search'] = true;
        $config['unified_replacement'] = $replacement;
    }
    // These are distinct semantic/source/structural capabilities, not alternate
    // implementations of the same picker card. Keep their native schemas and
    // required children, with names describing what the user can build.
    $titles = [
        'e-paragraph' => __( 'Inline text', 'pagesathi' ),
        'text-editor' => __( 'Rich text', 'pagesathi' ),
        'e-divider' => __( 'Rule (HTML)', 'pagesathi' ),
        'e-svg' => __( 'SVG / vector', 'pagesathi' ),
        'e-youtube' => __( 'YouTube embed', 'pagesathi' ),
        'e-self-hosted-video' => __( 'Video (HTML)', 'pagesathi' ),
        'e-google-maps' => __( 'Map embed (iframe)', 'pagesathi' ),
        'e-tabs' => __( 'Composable tabs', 'pagesathi' ),
        'nested-tabs' => __( 'Layout tabs', 'pagesathi' ),
        'tabs' => __( 'Text tabs', 'pagesathi' ),
        'e-accordion' => __( 'Composable accordion', 'pagesathi' ),
        'nested-accordion' => __( 'Layout accordion', 'pagesathi' ),
        'accordion' => __( 'Text accordion', 'pagesathi' ),
        'e-carousel' => __( 'Composable carousel', 'pagesathi' ),
        'nested-carousel' => __( 'Content carousel', 'pagesathi' ),
        'e-form' => __( 'Composable form', 'pagesathi' ),
        'form' => __( 'Form builder', 'pagesathi' ),
    ];
    if ( isset( $titles[ $element->get_name() ] ) ) { $config['title'] = $titles[ $element->get_name() ]; }
    return $config;
}, 30, 2 );

add_filter( 'script_loader_src', static function ( $src, $handle ) {
    if ( in_array( $handle, [ 'pagesathi-pro-frontend', 'pagesathi-pro-editor' ], true ) && defined( 'PAGESATHI_PRO_PATH' ) ) {
        $bundle = 'pagesathi-pro-editor' === $handle ? 'editor' : 'frontend';
        return add_query_arg( 'ps_unified', (string) filemtime( PAGESATHI_PRO_PATH . 'assets/js/' . $bundle . '.min.js' ), $src );
    }
    foreach ( [ 'editor', 'editor-modules' ] as $bundle ) {
        if ( 'pagesathi-' . $bundle === $handle ) {
            return add_query_arg( 'ps_unified', (string) filemtime( PAGESATHI_PATH . 'assets/js/' . $bundle . '.min.js' ), $src );
        }
    }
    foreach ( [ 'editor-editing-panel', 'editor-elements', 'editor-app-bar' ] as $package ) {
        if ( 'pagesathi-v2-' . $package === $handle ) {
            return add_query_arg( 'ps_unified', (string) filemtime( PAGESATHI_PATH . 'assets/js/packages/' . $package . '/' . $package . '.min.js' ), $src );
        }
    }
    return $src;
}, 20, 2 );

add_action( 'pagesathi/elements/elements_registered', static function ( $manager ) {
    require_once __DIR__ . '/unified-elements/elements.php';
    foreach ( \PageSathi\UnifiedElements\Family_Registry::classes() as $class ) {
        $manager->register_element_type( new $class() );
    }
}, 30 );

// Widget-only AJAX requests do not initialize the element picker/element-type
// manager. Register request-scoped rendering independently of picker hydration.
add_action( 'pagesathi/init', static function () {
    require_once __DIR__ . '/unified-elements/family-registry.php';
    require_once __DIR__ . '/unified-elements/ajax-owner-service.php';
    ( new \PageSathi\UnifiedElements\Ajax_Owner_Service( \PageSathi\Plugin::$instance->elements_manager ) )->register();
}, 40 );

// Native widget classes are included by Widgets_Manager rather than the Core
// class autoloader. Load adapter declarations after that native registration.
add_action( 'pagesathi/widgets/register', static function () {
    foreach ( [ 'Heading' => 'heading', 'Button' => 'button', 'Image' => 'image', 'Google_Maps' => 'google-maps' ] as $class => $file ) {
        if ( ! class_exists( '\\PageSathi\\Widget_' . $class, false ) ) {
            require_once PAGESATHI_PATH . 'includes/widgets/' . $file . '.php';
        }
    }
    require_once __DIR__ . '/unified-elements/content-adapters.php';
}, 1000 );

add_action( 'pagesathi/editor/after_enqueue_scripts', static function () {
    $file = 'assets/js/pagesathi-unified-elements.js';
    if ( ! is_file( PAGESATHI_PATH . $file ) ) { return; }
    wp_enqueue_script( 'pagesathi-unified-elements', plugins_url( $file, PAGESATHI__FILE__ ),
        [ 'pagesathi-editor', 'pagesathi-atomic-widgets-editor', 'pagesathi-v2-editor-editing-panel', 'react', 'react-dom' ],
        (string) filemtime( PAGESATHI_PATH . $file ), true );
    $choices = 'assets/js/pagesathi-element-choices.min.js';
    wp_enqueue_script( 'pagesathi-element-choices', plugins_url( $choices, PAGESATHI__FILE__ ),
        [ 'pagesathi-editor' ], (string) filemtime( PAGESATHI_PATH . $choices ), true );
    $types = 'assets/js/pagesathi-unified-types.js';
    $map = 'assets/js/pagesathi-unified-map.js';
    wp_enqueue_script( 'pagesathi-unified-map', plugins_url( $map, PAGESATHI__FILE__ ),
        [ 'pagesathi-unified-elements' ], (string) filemtime( PAGESATHI_PATH . $map ), true );
    wp_enqueue_script( 'pagesathi-unified-types', plugins_url( $types, PAGESATHI__FILE__ ),
        [ 'pagesathi-atomic-widgets-editor', 'pagesathi-unified-elements', 'pagesathi-unified-map' ],
        (string) filemtime( PAGESATHI_PATH . $types ), true );
    $inheritance = 'assets/js/pagesathi-unified-inheritance.js';
    wp_enqueue_script( 'pagesathi-unified-inheritance', plugins_url( $inheritance, PAGESATHI__FILE__ ),
        [ 'pagesathi-unified-types' ], (string) filemtime( PAGESATHI_PATH . $inheritance ), true );
} );

// Keep inspector styles in the editor. Only native unified roots need these layout rules.
add_filter( 'pagesathi/frontend/the_content', static function ( $html ) {
    static $printed = false;
    if ( $printed || ! is_string( $html ) || did_action( 'pagesathi/preview/enqueue_styles' )
        || ! preg_match( '~\bdata-e-type=["\x27]ps-(?:heading|button|image|container)["\x27]|\bps-(?:heading|button)-base\b~', $html ) ) {
        return $html;
    }
    $printed = true;
    $css = <<<'CSS'
/* Only new unified roots: legacy documents retain their existing CSS cascade. */
.pagesathi .ps-heading-base { color: var(--pagesathi-global-color-primary, var(--e-global-color-primary, #E66A2C)); }
.pagesathi .ps-button-base { color: #fff; font-size: 15px; }
.pagesathi :where([data-e-type="ps-heading"], [data-e-type="ps-button"], [data-e-type="ps-image"], [data-e-type="ps-container"]) > .pagesathi-element {
    max-width: 100%;
}
.pagesathi :is([data-e-type="ps-heading"], [data-e-type="ps-button"]):where([data-ps-inherit-color]) > :where([data-widget_type]) :is(.pagesathi-heading-title, .pagesathi-button),
.pagesathi [data-e-type="ps-heading"]:where([data-ps-inherit-color]) > .pagesathi-heading-title {
    color: inherit;
}
.pagesathi :is([data-e-type="ps-heading"], [data-e-type="ps-button"]):where([data-ps-inherit-typography]) > :where([data-widget_type]) :is(.pagesathi-heading-title, .pagesathi-button),
.pagesathi [data-e-type="ps-heading"]:where([data-ps-inherit-typography]) > .pagesathi-heading-title {
    font: inherit;
    letter-spacing: inherit;
    text-align: inherit;
    text-transform: inherit;
}
CSS;
    return '<style id="ps-unified-layout">' . $css . '</style>' . $html;
}, 20 );

add_action( 'pagesathi/preview/enqueue_styles', static function () {
    $file = 'assets/css/pagesathi-unified-elements.css';
    wp_enqueue_style( 'pagesathi-unified-elements', plugins_url( $file, PAGESATHI__FILE__ ), [],
        (string) filemtime( PAGESATHI_PATH . $file ) );
} );

add_action( 'pagesathi/editor/after_enqueue_styles', static function () {
    $file = 'assets/css/pagesathi-unified-elements.css';
    wp_enqueue_style( 'pagesathi-unified-elements', plugins_url( $file, PAGESATHI__FILE__ ), [],
        (string) filemtime( PAGESATHI_PATH . $file ) );
} );
