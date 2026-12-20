<?php
namespace PageSathi\Modules\Gutenberg;

use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\Core\Experiments\Manager as Experiments_Manager;
use PageSathi\Plugin;
use PageSathi\User;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseModule {

	public const OPTIMIZED_LOADING_OPTION = 'pagesathi_optimized_gutenberg_loading';

	protected $is_gutenberg_editor_active = false;

	/**
	 * @since 2.1.0
	 * @access public
	 */
	public function get_name() {
		return 'gutenberg';
	}

	/**
	 * @since 2.1.0
	 * @access public
	 * @static
	 */
	public static function is_active() {
		return function_exists( 'register_block_type' );
	}

	/**
	 * @since 2.1.0
	 * @access public
	 */
	public function register_pagesathi_rest_field() {
		register_rest_field( get_post_types( '', 'names' ),
			'gutenberg_pagesathi_mode', [
				'update_callback' => function( $request_value, $obj ) {
					if ( ! User::is_current_user_can_edit( $obj->ID ) ) {
						return false;
					}

					$document = Plugin::$instance->documents->get( $obj->ID );

					if ( ! $document ) {
						return false;
					}

					if ( ! is_bool( $request_value ) ) {
						return new \WP_Error( 'pagesathi_invalid_builder_mode', __( 'Builder mode must be true or false.', 'pagesathi' ), [ 'status' => 400 ] );
					}

					$document->set_is_built_with_pagesathi( $request_value );

					return true;
				},
			]
		);
	}

	/**
	 * @since 2.1.0
	 * @access public
	 */
	public function enqueue_assets() {
		$document = Plugin::$instance->documents->get( get_the_ID() );

		if ( ! $document || ! $document->is_editable_by_current_user() ) {
			return;
		}

		$this->is_gutenberg_editor_active = true;

		$suffix = Utils::is_script_debug() ? '' : '.min';

		wp_enqueue_script( 'pagesathi-gutenberg', PAGESATHI_ASSETS_URL . 'js/gutenberg' . $suffix . '.js', [ 'jquery' ], PAGESATHI_VERSION, true );

		$pagesathi_settings = [
			'isPageSathiMode' => $document->is_built_with_pagesathi(),
			'editLink' => $document->get_edit_url(),
		];
		Utils::print_js_config( 'pagesathi-gutenberg', 'PageSathiGutenbergSettings', $pagesathi_settings );
	}

	/**
	 * @since 2.1.0
	 * @access public
	 */
	public function print_admin_js_template() {
		if ( ! $this->is_gutenberg_editor_active ) {
			return;
		}

		?>
		<script id="pagesathi-gutenberg-button-switch-mode" type="text/html">
			<div id="pagesathi-switch-mode">
				<button id="pagesathi-switch-mode-button" type="button" class="button button-primary button-large">
					<span class="pagesathi-switch-mode-on">
						<i class="eicon-wordpress" aria-hidden="true"></i>
						<span class="pagesathi-edit-button-label"><?php echo esc_html__( 'Edit with WordPress', 'pagesathi' ); ?></span>
					</span>
					<span class="pagesathi-switch-mode-off">
						<?php pagesathi_print_edit_button_icon(); ?>
						<span class="pagesathi-edit-button-label"><?php echo esc_html__( 'Edit with PageSathi', 'pagesathi' ); ?></span>
						<span class="pagesathi-edit-button-short-label" aria-hidden="true">PageSathi</span>
					</span>
				</button>
			</div>
		</script>

		<script id="pagesathi-gutenberg-panel" type="text/html">
			<div id="pagesathi-editor">
				<div id="pagesathi-go-to-edit-page-link">
					<button id="pagesathi-editor-button" class="button button-primary button-hero">
						<?php pagesathi_print_edit_button_icon(); ?>
						<span class="pagesathi-edit-button-label"><?php echo esc_html__( 'Edit with PageSathi', 'pagesathi' ); ?></span>
					</button>
					<div class="pagesathi-loader-wrapper">
						<div class="pagesathi-loader">
							<div class="pagesathi-loader-boxes">
								<div class="pagesathi-loader-box"></div>
								<div class="pagesathi-loader-box"></div>
								<div class="pagesathi-loader-box"></div>
								<div class="pagesathi-loader-box"></div>
							</div>
						</div>
						<div class="pagesathi-loading-title"><?php echo esc_html__( 'Loading', 'pagesathi' ); ?></div>
					</div>
				</div>
			</div>
		</script>

		<script id="pagesathi-gutenberg-button-tmpl" type="text/html">
			<div id="pagesathi-edit-button-gutenberg">
				<button id="pagesathi-edit-mode-button" type="button" class="button button-primary button-large">
					<span class="pagesathi-edit-mode-gutenberg">
						<?php pagesathi_print_edit_button_icon(); ?>
						<span class="pagesathi-edit-button-label"><?php echo esc_html__( 'Edit with PageSathi', 'pagesathi' ); ?></span>
						<span class="pagesathi-edit-button-short-label" aria-hidden="true">PageSathi</span>
					</span>
				</button>
			</div>
		</script>
		<?php
	}

	/**
	 * @since 2.1.0
	 * @access public
	 */
	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_pagesathi_rest_field' ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_footer', [ $this, 'print_admin_js_template' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'dequeue_assets' ], 999 );
	}

	public function dequeue_assets() {
		if ( ! static::is_optimized_gutenberg_loading_enabled() ) {
			return;
		}

		if ( ! static::should_dequeue_gutenberg_assets() ) {
			return;
		}

		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'wp-block-library-theme' );
		wp_dequeue_style( 'wc-block-style' );
		wp_dequeue_style( 'wc-blocks-style' );
	}

	public static function is_optimized_gutenberg_loading_enabled(): bool {
		$value = get_option( self::OPTIMIZED_LOADING_OPTION, null );
		if ( null === $value ) {
			$value = get_option( 'elementor_optimized_gutenberg_loading', '1' );
			if ( ! add_option( self::OPTIMIZED_LOADING_OPTION, $value ) ) {
				$value = get_option( self::OPTIMIZED_LOADING_OPTION, $value );
			}
		}

		return (bool) $value;
	}

	private static function should_dequeue_gutenberg_assets(): bool {
		$post = get_post();

		if ( empty( $post->ID ) ) {
			return false;
		}

		if ( ! static::is_built_with_pagesathi( $post ) ) {
			return false;
		}

		if ( static::is_gutenberg_in_post( $post ) ) {
			return false;
		}

		return true;
	}

	private static function is_built_with_pagesathi( $post ): bool {
		$document = Plugin::$instance->documents->get( $post->ID );

		if ( ! $document || ! $document->is_built_with_pagesathi() ) {
			return false;
		}

		return true;
	}

	private static function is_gutenberg_in_post( $post ): bool {
		if ( has_blocks( $post ) ) {
			return true;
		}

		if ( static::current_theme_is_fse_theme() ) {
			return true;
		}

		return false;
	}

	private static function current_theme_is_fse_theme(): bool {
		if ( function_exists( 'wp_is_block_theme' ) ) {
			return (bool) wp_is_block_theme();
		}
		if ( function_exists( 'gutenberg_is_fse_theme' ) ) {
			return (bool) gutenberg_is_fse_theme();
		}

		return false;
	}
}
