<?php
namespace PageSathi\Modules\EditorOne\Components;

use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;
use PageSathi\Utils;

defined( 'ABSPATH' ) || exit;

class Top_Bar_Handler {
	private Menu_Data_Provider $menu_data_provider;

	public function __construct() {
		$this->menu_data_provider = Menu_Data_Provider::instance();
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'in_admin_header', [ $this, 'render_top_bar_container' ] );
	}

	public function enqueue_assets(): void {
		if ( ! $this->menu_data_provider->is_editor_one_admin_page() ) {
			return;
		}

		$suffix = Utils::is_script_debug() ? '' : '.min';
		wp_enqueue_style( 'pagesathi-one-top-bar', PAGESATHI_ASSETS_URL . 'css/modules/editor-one/top-bar' . $suffix . '.css', [], PAGESATHI_VERSION );
		wp_enqueue_script( 'pagesathi-editor-one-top-bar', PAGESATHI_ASSETS_URL . 'js/editor-one-top-bar' . $suffix . '.js', [], PAGESATHI_VERSION, true );
		wp_add_inline_style( 'pagesathi-one-top-bar', <<<'CSS'
.ps-has-sidebar-navigation #wpcontent{--editor-one-sidebar-navigation-width:240px;--editor-one-sidebar-navigation-width-collapsed:72px;--editor-one-sidebar-content-padding:20px;--editor-one-sidebar-bg:white;--editor-one-sidebar-z-index:99}
.ps-has-sidebar-navigation #wpcontent:has(.e-sidebar-collapsed){--editor-one-sidebar-navigation-width:72px}
.ps-has-sidebar-navigation #editor-one-sidebar-navigation{top:calc(var(--e-admin-bar-height,32px) + var(--e-top-bar-header-height,48px));background:white;z-index:99}
.ps-has-sidebar-navigation #wpcontent #wpfooter{position:relative;inset:auto;margin: auto 0 0;padding:16px 20px;box-sizing:border-box}
#editor-one-top-bar .ps-bar .ps-nav-toggle{display:none}
@media(max-width:782px){
.ps-has-sidebar-navigation #editor-one-sidebar-navigation:not(.ps-nav-open){display:none}
.ps-has-sidebar-navigation #editor-one-sidebar-navigation.ps-nav-open{top:calc(var(--e-admin-bar-height,46px) + 46px);z-index:1000;box-shadow:0 8px 30px #14294240}
#editor-one-top-bar .ps-bar .ps-nav-toggle:not([hidden]){display:grid}
}
#editor-one-top-bar > .ps-bar{display:flex;align-items:center;gap:4px;box-sizing:border-box;height:48px;padding-inline:18px 10px;background:#112942;color:white;z-index:1001;inset-inline-start:var(--editor-one-sidebar-left-offset,160px);inset-inline-end:0;width:auto;inset-block-start:var(--e-admin-bar-height,32px);font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
.ps-bar .ps-logo{display:flex;align-items:center;gap:9px;font-size:19px;font-weight:650;letter-spacing:-.4px;color:white;text-decoration:none;margin-inline-end:auto}
.ps-bar .ps-action,.ps-bar .ps-close{display:grid;place-items:center;cursor:pointer;color:inherit;background:transparent;border:0;border-radius:8px;width:40px;height:40px;position:relative;padding:0}
.ps-bar .ps-action::-webkit-details-marker{display:none}
.ps-bar .ps-action:hover,.ps-bar details[open] summary{background:#304b67;color:white}
.ps-bar :focus-visible{outline:2px solid #ffab68;outline-offset:1px}
.ps-bar .ps-action:after{content:attr(aria-label);position:absolute;top:calc(100% + 7px);inset-inline-end:0;white-space:nowrap;pointer-events:none;padding:6px 11px;border-radius:6px;background:#102337;color:#fff;font-size:13px;box-shadow:0 3px 10px #142e4826;visibility:hidden;z-index:3}
.ps-bar .ps-nav-toggle:after{inset-inline-start:0;inset-inline-end:auto}
#editor-one-top-bar .ps-nav-toggle[aria-expanded=true]:after{visibility:hidden}
.ps-bar .ps-action:is(:hover,:focus-visible):after{visibility:visible}
#editor-one-top-bar .ps-bar details[open] summary.ps-action:after,#editor-one-top-bar .ps-bar details[open] + .ps-action:after{visibility:hidden}
.ps-bar .ps-unread summary:before{content:"";position:absolute;top:5px;inset-inline-end:5px;width:7px;height:7px;border-radius:50%;background:#ff944a;border:2px solid #112942}
.ps-bar .ps-news{box-sizing:border-box;position:absolute;inset-inline-end:10px;top:calc(100% + 6px);width:min(386px,calc(100% - 20px));max-height:calc(100vh - 122px);overflow:auto;overscroll-behavior:contain;background:white;border:1px solid #d1dce7;border-radius:14px;color:#15304c;box-shadow:0 14px 42px #0c284437;padding:0 20px 15px}
.ps-bar .ps-news h2{font-size:19px;line-height:1.4;display:flex;align-items:center;justify-content:space-between;padding:12px 0;margin:0;color:#152f4a}
.ps-bar .ps-close{width:34px;height:34px;font-size:24px}
.ps-bar .ps-close:hover{background:#edf3f9}
.ps-bar .ps-entry{padding:14px 0;border-top:1px solid #dae3ec}
.ps-bar .ps-entry p{color:#40566c;font-size:14px;line-height:1.55;margin:6px 0 0}
.ps-bar .ps-entry strong{font-size:14px}
.ps-bar .ps-entry small{display:inline-block;background:#ffead8;color:#873700;border-radius:20px;padding:2px 8px;margin-inline-start:7px;font-weight:600}
.ps-bar .ps-all{display:block;color:#125887;font-weight:600;border-top:1px solid #dae3ec;padding-top:12px}
@media(max-width:782px){#editor-one-top-bar > .ps-bar{inset-inline-start:0;padding-inline:10px 6px;height:46px;inset-block-start:var(--e-admin-bar-height,46px)}.ps-bar .ps-logo{font-size:17px;gap:7px}}
CSS
		);
	}

	/** Read only the release summaries shipped with this installation. */
	private function releases(): array {
		$path = PAGESATHI_PATH . 'readme.txt';
		$notes = is_readable( $path ) ? file_get_contents( $path ) : '';
		$parts = explode( '== Changelog ==', (string) $notes, 2 );
		$entries = [];
		foreach ( preg_split( '/\R/', $parts[1] ?? '' ) as $line ) {
			$line = trim( $line );
			if ( 0 === strpos( $line, '==' ) ) {
				break;
			}
			if ( preg_match( '/^= ([0-9]+(?:\.[0-9]+)+) =$/', $line, $match ) ) {
				if ( count( $entries ) >= 3 ) {
					break;
				}
				$version = $match[1];
			} elseif ( isset( $version ) && 0 === strpos( $line, '* ' ) ) {
				$entries[ $version ][] = substr( $line, 2 );
			}
		}
		return $entries;
	}

	public function render_top_bar_container(): void {
		if ( ! $this->menu_data_provider->is_editor_one_admin_page() ) {
			return;
		}
		?>
		<div id="editor-one-top-bar">
			<header class="ps-bar">
				<button type="button" hidden class="ps-action ps-nav-toggle" aria-label="<?php esc_attr_e( 'Editor menu', 'pagesathi' ); ?>" aria-expanded="false" aria-controls="editor-one-sidebar-navigation"><span aria-hidden="true" class="dashicons dashicons-menu"></span></button>
				<a class="ps-logo" href="<?php echo esc_url( admin_url( 'admin.php?page=pagesathi-home' ) ); ?>">
					<img width="26" height="26" src="<?php echo esc_url( PAGESATHI_ASSETS_URL . 'images/pagesathi-monogram.svg' ); ?>" alt="">PageSathi
				</a>
				<details data-version="<?php echo esc_attr( PAGESATHI_VERSION ); ?>">
					<summary role="button" class="ps-action" data-test="whats-new-button" aria-label="<?php esc_attr_e( 'What’s new', 'pagesathi' ); ?>">
						<svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9h5l12-5v15L8 14H3zM8 9v5m-3 0 2 6h3l-2-6m14-5v5"/></svg>
					</summary>
					<section class="ps-news" aria-labelledby="ps-news-heading">
						<h2 id="ps-news-heading"><?php esc_html_e( 'What’s new', 'pagesathi' ); ?><button class="ps-close" type="button" aria-label="<?php esc_attr_e( 'Close', 'pagesathi' ); ?>">×</button></h2>
						<?php $entries = $this->releases(); ?>
						<?php if ( ! $entries ) : ?>
							<p>PageSathi <?php echo esc_html( PAGESATHI_VERSION ); ?></p>
						<?php endif; ?>
						<?php foreach ( $entries as $version => $lines ) : ?>
							<div class="ps-entry">
								<strong>PageSathi <?php echo esc_html( $version ); ?></strong>
								<?php if ( PAGESATHI_VERSION === $version ) : ?><small><?php esc_html_e( 'Installed', 'pagesathi' ); ?></small><?php endif; ?>
								<?php foreach ( $lines as $line ) : ?><p><?php echo esc_html( $line ); ?></p><?php endforeach; ?>
							</div>
						<?php endforeach; ?>
						<a class="ps-all" target="_blank" rel="noopener noreferrer" href="https://github.com/O2119/PageSathi/releases"><?php esc_html_e( 'All PageSathi releases', 'pagesathi' ); ?> ↗</a>
					</section>
				</details>
				<a class="ps-action" data-test="header-help-button" aria-label="<?php esc_attr_e( 'PageSathi Help Center', 'pagesathi' ); ?>" href="https://appsathi.com/pagesathi-help/" target="_blank" rel="noopener noreferrer">
					<svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round"><circle cx="12" cy="12" r="9.5"/><path d="M9.3 9a2.8 2.8 0 1 1 4.4 2.4c-1.1.7-1.7 1.2-1.7 2.6m0 3v.1"/></svg>
				</a>
			</header>
		</div>
		<?php
	}
}
