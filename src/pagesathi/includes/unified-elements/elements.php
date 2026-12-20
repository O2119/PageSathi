<?php
namespace PageSathi\UnifiedElements;

use PageSathi\Modules\AtomicWidgets\Elements\Div_Block\Div_Block;
use PageSathi\Modules\AtomicWidgets\Controls\Base\Element_Control_Base;
use PageSathi\Modules\AtomicWidgets\Controls\Section;
use PageSathi\Modules\AtomicWidgets\Controls\Types\Text_Control;
use PageSathi\Modules\AtomicWidgets\PropTypes\Classes_Prop_Type;
use PageSathi\Modules\AtomicWidgets\PropTypes\Attributes_Prop_Type;
use PageSathi\Modules\AtomicWidgets\PropTypes\Size_Prop_Type;
use PageSathi\Modules\AtomicWidgets\PropTypes\Primitives\String_Prop_Type;
use PageSathi\Modules\AtomicWidgets\Styles\Style_Definition;
use PageSathi\Modules\AtomicWidgets\Styles\Style_Variant;

if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/family-registry.php';

/** An element control deliberately has no dummy stored property. */
final class Content_Control extends Element_Control_Base {
    private string $active_tab = 'content';
    public function get_type(): string { return 'unified-content'; }
    public function set_tab( string $tab ): self { $this->active_tab = $tab; return $this; }
    public function get_props(): array { return [ 'activeTab' => $this->active_tab ]; }
}

/**
 * The root is a native typed element. Its first child is a real native content
 * node, not serialized HTML or a flattened copy of its settings. This preserves
 * frontend handlers, dynamic bindings and native CSS/save pipelines.
 */
abstract class Element extends Div_Block {
    const FAMILY = '';
    const TITLE = '';
    const ICON = '';

    public function __construct( $data = [], $args = null ) {
        parent::__construct( $data, $args );
        // This is already a layout-capable root. Treating the compatibility
        // slot as a compound widget makes the native document drop path add
        // another legacy Flexbox around every insertion.
        $this->meta( 'is_compound', false );
        $this->meta( 'unified_family', static::FAMILY );
    }

    public static function get_type() { return 'ps-' . static::FAMILY; }
    public static function get_element_type(): string { return static::get_type(); }
    public function get_title() { switch ( static::TITLE ) {
            case 'Heading': return esc_html__( 'Heading', 'pagesathi' );
            case 'Button': return esc_html__( 'Button', 'pagesathi' );
            case 'Image': return esc_html__( 'Image', 'pagesathi' );
            case 'Container': return esc_html__( 'Container', 'pagesathi' );
            case 'Map': return esc_html__( 'Map', 'pagesathi' );
            case 'Divider': return esc_html__( 'Divider', 'pagesathi' );
            case 'Icon': return esc_html__( 'Icon', 'pagesathi' );
            case 'Video player': return esc_html__( 'Video player', 'pagesathi' );
            default: return esc_html( static::TITLE );
        } }
    public function get_icon() { return static::ICON; }
    public function get_keywords() { return array_merge( Family_Registry::get( static::FAMILY )['keywords'], [ 'unified', 'pagesathi' ] ); }
    protected function define_panel_categories(): array { return [ 'basic' ]; }

    // Foundation gates: native content, targeted styles, responsive/state CSS,
    // insertion, save/reload and server-rendered frontend checks are complete.
    protected function should_show_in_panel() { return true; }

    public static function get_computed_html_tag( array $settings ): string {
        return 'container' === static::FAMILY ? parent::get_computed_html_tag( $settings ) : 'div';
    }

    // The Twig template emits identity attributes in both PHP and the live
    // client renderer. Do not append a second server-only set through attributes.
    protected function get_initial_attributes() { return Attributes_Prop_Type::generate( [] ); }

    protected static function define_props_schema(): array {
        $schema = [
            'classes' => Classes_Prop_Type::make()->default( [] ),
            'content-classes' => Classes_Prop_Type::make()->default( [] ),
            'attributes' => Attributes_Prop_Type::make(),
        ];
        if ( ! Family_Registry::get( static::FAMILY )['content_target'] ) { unset( $schema['content-classes'] ); }
        if ( 'image' === static::FAMILY ) { $schema['caption-classes'] = Classes_Prop_Type::make()->default( [] ); }
        return 'container' === static::FAMILY ? array_merge( parent::define_props_schema(), $schema ) : $schema;
    }

    protected function define_atomic_controls(): array {
        if ( 'container' === static::FAMILY ) {
            return array_merge( [ Content_Control::make()->set_label( __( 'Content', 'pagesathi' ) )->set_meta( [ 'layout' => 'custom' ] ) ],
                parent::define_atomic_controls(),
                [ Content_Control::make()->set_tab( 'advanced' )->set_label( __( 'Content advanced', 'pagesathi' ) )->set_meta( [ 'layout' => 'custom' ] ) ] );
        }
        return [
            Content_Control::make()->set_label( __( 'Content', 'pagesathi' ) )->set_meta( [ 'layout' => 'custom' ] ),
            Content_Control::make()->set_tab( 'advanced' )->set_label( __( 'Content advanced', 'pagesathi' ) )->set_meta( [ 'layout' => 'custom' ] ),
            Section::make()->set_id( 'unified-identity' )->set_label( __( 'Element identity', 'pagesathi' ) )->set_items( [
                Text_Control::bind_to( '_cssid' )->set_label( __( 'Element ID', 'pagesathi' ) )
                    ->set_meta( $this->get_css_id_control_meta() ),
            ] ),
        ];
    }

    protected function define_default_children() {
        return [ Family_Registry::defaultChild( static::FAMILY ) ];
    }

    protected function define_allowed_child_types() {
        return [ Family_Registry::get( static::FAMILY )['content_type'] ];
    }

    protected function _get_default_child_type( array $element_data ) {
        $native = parent::_get_default_child_type( $element_data );
        $spec = Family_Registry::get( static::FAMILY );
        if ( ! $native || get_class( $native ) !== $spec['native_class'] || ! Family_Registry::matches( $spec, $element_data ) || ! $spec['adapter'] ) { return $native; }
        require_once __DIR__ . '/content-adapters.php';
        $adapter = __NAMESPACE__ . '\\' . $spec['adapter'];
        if ( class_exists( $adapter ) ) { return new $adapter(); }
        return $native;
    }

    protected function define_base_styles(): array {
        $variant = Style_Variant::make()->add_prop( 'display', String_Prop_Type::generate( 'block' ) );
        if ( 'heading' === static::FAMILY ) {
            $variant->add_prop( 'font-size', Size_Prop_Type::generate( [ 'size' => 32, 'unit' => 'px' ] ) );
            $variant->add_prop( 'font-weight', String_Prop_Type::generate( '600' ) );
        }
        return [ static::BASE_STYLE_KEY => Style_Definition::make()->add_variant( $variant ) ];
    }

    public function get_initial_config() {
        $config = parent::get_initial_config();
        $config['unified_family'] = static::FAMILY;
        $config['unified_model_version'] = '1.1.0';
        $spec = Family_Registry::get( static::FAMILY );
        $config['unified_content_type'] = $spec['content_type'];
        $config['unified_content_spec'] = $spec['content_spec'];
        $config['unified_clear_implicit_globals'] = $spec['clear_implicit_globals'];
        $config['unified_navigator_content_visible'] = $spec['navigator_content_visible'];
        $config['unified_targets'] = [
            [ 'id' => 'content', 'label' => 'container' === static::FAMILY ? __( 'Content layout', 'pagesathi' ) : ( 'video' === static::FAMILY ? __( 'Player frame', 'pagesathi' ) : $this->get_title() ), 'classesProp' => 'content-classes' ],
            [ 'id' => 'element', 'label' => __( 'Element box', 'pagesathi' ), 'classesProp' => 'classes' ],
        ];
        if ( ! $spec['content_target'] ) {
            $config['unified_targets'] = [ [ 'id' => 'element', 'label' => __( 'Element box', 'pagesathi' ), 'classesProp' => 'classes' ] ];
        }
        if ( 'image' === static::FAMILY ) {
            $config['unified_targets'][] = [ 'id' => 'caption', 'label' => __( 'Caption', 'pagesathi' ), 'classesProp' => 'caption-classes' ];
        }
        return $config;
    }

    /** Target-aware normalized data for integrations; native save validation runs first. */
    public function get_unified_data(): array {
        require_once __DIR__ . '/model/bootstrap.php';
        return ( new Model\CompositeAdapter() )->read( $this->get_data_for_save() )->toArray();
    }

    protected function get_templates(): array {
        return [ 'pagesathi/unified/element' => __DIR__ . '/element.html.twig' ];
    }

    protected function build_base_template_context(): array {
        $context = parent::build_base_template_context();
        require_once __DIR__ . '/inheritance.php';
        $children = $this->get_data( 'elements' );
        [ $color, $typography ] = Inheritance::flags( $children[0]['settings'] ?? [], static::FAMILY );
        return array_merge( $context, [ 'inherit_color' => $color, 'inherit_typography' => $typography ] );
    }

    protected function render_children_to_html(): string {
        $html = parent::render_children_to_html();
        // Only families with an explicit native target contract decorate their content.
        if ( ! Family_Registry::get( static::FAMILY )['content_target'] ) { return $html; }
        require_once __DIR__ . '/style-targets.php';
        $settings = $this->get_atomic_settings();
        $classes = [ 'content-classes' => $settings['content-classes'] ?? [] ];
        if ( 'image' === static::FAMILY ) { $classes['caption-classes'] = $settings['caption-classes'] ?? []; }
        $html = Styling\StyleTargets::decorate( static::FAMILY, $html, $classes );
        if ( in_array( static::FAMILY, [ 'heading', 'button' ], true ) ) {
            require_once __DIR__ . '/text-cascade.php';
            $html .= Text_Cascade::render( $classes['content-classes'], $this->styles, $this->get_id() );
        }
        return $html;
    }
}

final class Heading extends Element {
    const FAMILY = 'heading'; const TITLE = 'Heading'; const ICON = 'eicon-t-letter';

    protected function render() {
        $plugin = \PageSathi\Plugin::$instance;
        $children = $this->get_children();
        $child = count( $children ) === 1 ? reset( $children ) : null;
        if ( $plugin->editor->is_edit_mode() || $plugin->preview->is_preview_mode() || ! $child instanceof Heading_Content
            || $this->interactions || array_filter( $this->get_atomic_settings(), [ Heading_Content::class, 'configured' ] )
            || ! $child->request_compact_output( true ) ) { parent::render(); return; }
        $level = ob_get_level();
        ob_start( function ( $html ) use ( $child ) {
            if ( $child->was_compacted() ) {
                $processor = new \WP_HTML_Tag_Processor( $html );
                if ( $processor->next_tag( 'DIV' ) && $processor->get_attribute( 'data-id' ) === $this->get_id() ) {
                    // Native Heading CSS still sees its ancestor; saved/editor identities stay unchanged.
                    $processor->add_class( 'pagesathi-widget-heading' );
                    $processor->set_attribute( 'data-widget_type', 'heading.default' );
                    $processor->remove_attribute( 'data-ps-target-content-classes' );
                    $processor->remove_attribute( 'data-interaction-id' );
                    foreach ( [ 'data-ps-inherit-color', 'data-ps-inherit-typography' ] as $attr ) {
                        if ( $processor->get_attribute( $attr ) !== null ) { $processor->set_attribute( $attr, true ); }
                    }
                    $html = $processor->get_updated_html();
                }
            }
            return $html;
        } );
        try {
            parent::render();
            ob_end_flush();
        } finally {
            while ( ob_get_level() > $level ) { ob_end_clean(); }
            $child->request_compact_output( false );
        }
    }
}
final class Button extends Element {
    const FAMILY = 'button'; const TITLE = 'Button'; const ICON = 'eicon-button';
}
final class Image extends Element {
    const FAMILY = 'image'; const TITLE = 'Image'; const ICON = 'eicon-image';
}
final class Container extends Element {
    const FAMILY = 'container'; const TITLE = 'Container'; const ICON = 'eicon-container';
}

// Native content, common inspector and save/reload gates are verified for these families.
abstract class Remaining_Element extends Element {
    protected function should_show_in_panel() { return true; }
}
final class Map extends Remaining_Element {
    const FAMILY = 'map'; const TITLE = 'Map'; const ICON = 'eicon-google-maps';
}
final class Divider extends Remaining_Element {
    const FAMILY = 'divider'; const TITLE = 'Divider'; const ICON = 'eicon-divider';
}
final class Icon extends Remaining_Element {
    const FAMILY = 'icon'; const TITLE = 'Icon'; const ICON = 'eicon-icon';
}
final class Video extends Remaining_Element {
    const FAMILY = 'video'; const TITLE = 'Video player'; const ICON = 'eicon-video-camera';
}
