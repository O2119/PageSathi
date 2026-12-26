<?php
/** Shared navigation for the page, template and site migration tools. */
defined( 'ABSPATH' ) || exit;

final class PageSathi_Migration_Center {
	const SLUG = 'pagesathi-migration-center';
	const PAGES = 'pagesathi-migrations';
	const SITE = 'pagesathi-website';
	const TEMPLATES = 'pagesathi-template-import';
	const ROUTES = [ self::SITE=>'Website migration', self::PAGES=>'Selected pages', self::TEMPLATES=>'Templates' ];
	const TABS = [ 'overview'=>'Overview', 'history'=>'History', 'backups'=>'Backups & restore', 'help'=>'Help' ];

	private static function allowed() {
		return current_user_can( 'manage_options' ) && current_user_can( 'publish_pages' ) && current_user_can( 'unfiltered_html' );
	}

	private static function pro() {
		return is_callable( [ '\PageSathiPro\TemplateImport\Importer', 'allowed' ] ) &&
			\PageSathiPro\TemplateImport\Importer::allowed();
	}

	private static function site() {
		return self::pro() && class_exists( '\PageSathiPro\TemplateImport\Website', false );
	}

	private static function url( $slug = self::SLUG, $args = [] ) {
		return add_query_arg( [ 'page'=>$slug ] + $args, admin_url( 'admin.php' ) );
	}

	private static function tab( $tab, $args = [] ) {
		return self::url( self::SLUG, [ 'tab'=>$tab ] + $args );
	}

	public static function menu() {
		if ( self::allowed() ) {
			add_submenu_page( 'pagesathi-home', 'Migration Center', 'Migration Center', 'manage_options', self::SLUG, [ self::class, 'screen' ] );
		}
	}

	// Keep the original page hooks until WordPress finishes its permission checks.
	public static function compact() {
		global $plugin_page;
		if ( ! self::allowed() ) {
			return;
		}
		foreach ( self::ROUTES as $slug => $title ) {
			remove_submenu_page( 'pagesathi-home', $slug );
		}
		if ( isset( self::ROUTES[ $plugin_page ] ) ) {
			add_filter( 'submenu_file', static function () { return self::SLUG; } );
			remove_action( 'admin_notices', [ 'PageSathiPro\TemplateImport\Importer', 'link' ] );
			add_action( get_plugin_page_hookname( $plugin_page, 'pagesathi-home' ), [ self::class, 'trail' ], 1 );
		}
	}

	public static function trail() {
		global $plugin_page;
		?>
		<nav class="wrap" aria-label="Migration Center" style="padding:12px 0 0;display:flex;align-items:center;gap:14px;flex-wrap:wrap">
			<a href="<?php echo esc_url( self::url() ); ?>" style="font-weight:600;text-decoration:none">← Migration Center</a>
			<span aria-hidden="true">/</span><strong><?php echo esc_html( self::ROUTES[ $plugin_page ] ); ?></strong>
			<a href="<?php echo esc_url( self::tab( 'backups' ) ); ?>">Backups &amp; restore</a>
			<a href="<?php echo esc_url( self::tab( 'help' ) ); ?>">Help</a>
		</nav>
		<?php
	}

	private static function icon( $name ) {
		$paths = [
			'site'=>'M3 5h18v14H3z M3 10h18 M9 10v9 M6 7.5h.1 M9 7.5h.1',
			'pages'=>'M8 3h9l4 4v11H8z M16 3v5h5 M3 7v15h13 M11 11h6 M11 14h4',
			'templates'=>'M3 3h18v5H3z M3 12h7v9H3z M14 12h7v9h-7z',
			'overview'=>'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
			'history'=>'M3 11a9 9 0 1 1 2 7 M3 4v7h6 M12 7v5l3 2',
			'backups'=>'M12 2 4 5v6q0 7 8 11 8-4 8-11V5z M8 12l3 3 5-6',
			'help'=>'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0 M9 9a3 3 0 1 1 4 3q-1 .5-1 2 M12 17h.01',
			'arrow'=>'M4 12h16 M14 6l6 6-6 6',
		];
		echo '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . esc_attr( $paths[ $name ] ) . '"/></svg>';
	}

	private static function counts() {
		// Count distinct posts through core pagination without loading layouts or backups.
		$types = [ 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'section', 'container', 'page' ];
		$out = [];
		foreach ( [
			'_elementor_data' => 'page',
			PageSathi_Migration::BACKUP => 'page',
			'_elementor_template_type' => 'elementor_library',
			'_ps_template_origin' => 'pagesathi_library',
		] as $key => $type ) {
			$clause = [ 'key' => $key, 'compare' => 'EXISTS' ];
			if ( '_elementor_template_type' === $key ) {
				$clause['compare'] = 'IN';
				$clause['value'] = $types;
			}
			$query = new WP_Query( [
				'post_type' => $type,
				'post_status' => 'page' === $type ? 'publish' : [ 'publish', 'draft' ],
				'meta_query' => [ $clause ],
				'posts_per_page' => 1,
				'fields' => 'ids',
				'orderby' => 'none',
				'no_found_rows' => false,
				'ignore_sticky_posts' => true,
				'suppress_filters' => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			] );
			$out[ $key ] = (int) $query->found_posts;
		}
		return $out;
	}

	private static function card( $icon, $title, $text, $button, $url, $badge = '' ) {
		?>
		<a class="mc-card mc-<?php echo esc_attr( $icon ); ?>" href="<?php echo esc_url( $url ); ?>">
			<span class="mc-top"><span class="mc-icon"><?php self::icon( $icon ); ?></span>
			<?php if ( $badge ) : ?><span class="mc-badge"><?php echo esc_html( $badge ); ?></span><?php endif; ?></span>
			<h3><?php echo esc_html( $title ); ?></h3>
			<p><?php echo esc_html( $text ); ?></p>
			<span class="mc-go"><?php echo esc_html( $button ); self::icon( 'arrow' ); ?></span>
		</a>
		<?php
	}

	private static function overview() {
		$stats = self::counts();
		$elementor = defined( 'ELEMENTOR_VERSION' );
		$pro = self::pro();
		$site = self::site();
		$live = $site ? get_option( '_ps_site_live' ) : false;
		$plan = $site ? get_user_meta( get_current_user_id(), '_ps_site_plan', true ) : false;
		$job = get_option( PageSathi_Migration::JOB . get_current_user_id() );
		$busy = $job && $job['done'] < count( $job['items'] );
		?>
		<section class="mc-hero">
			<div><h2><?php echo $live ? ( 'live' === $live['stage'] ? 'Your site switch is complete' : 'Review your site switch' ) : 'What would you like to move?'; ?></h2>
			<p><?php echo $live ? 'Open the website workflow to check your results or restore the original layouts.' : 'Start with a private preview. You choose when to change the live site.'; ?></p></div>
			<svg class="mc-art" viewBox="0 0 255 116" fill="none" aria-hidden="true">
				<circle cx="148" cy="57" r="54" fill="#ffffff" opacity=".05"/>
				<g transform="translate(13 13) rotate(-6 60 42)">
				<rect width="113" height="81" rx="9" fill="#b5c9ea"/><path d="M0 17h113" stroke="#5674a2"/>
				<path d="M10 8h15" stroke="#5674a2" stroke-width="4" stroke-linecap="round" stroke-dasharray="1 6"/>
				<rect x="10" y="26" width="90" height="22" rx="4" fill="#7698c7"/><path d="M12 58h49m-49 9h35" stroke="#5674a2" stroke-width="4" stroke-linecap="round"/></g>
				<g transform="translate(116 17) rotate(5 60 42)">
				<rect width="121" height="88" rx="9" fill="#fff"/><path d="M0 17h121" stroke="#d2def1"/>
				<path d="M10 8h15" stroke="#647b9c" stroke-width="4" stroke-linecap="round" stroke-dasharray="1 6"/>
				<rect x="11" y="26" width="99" height="22" rx="4" fill="#ff9558"/><rect x="11" y="56" width="44" height="21" rx="4" fill="#cdddf6"/><rect x="63" y="56" width="47" height="21" rx="4" fill="#9ae2cd"/></g>
				<circle cx="107" cy="60" r="21" fill="#153457" stroke="#fff" stroke-width="3"/><path d="M97 60h19m-8-8 8 8-8 8" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
			</svg>
		</section>
		<div class="mc-stats">
		<?php foreach ( [ '_elementor_data'=>'Source pages', '_elementor_template_type'=>'Source templates', PageSathi_Migration::BACKUP=>'Pages switched', '_ps_template_origin'=>'Templates imported' ] as $key => $label ) : ?>
			<div><b><?php echo esc_html( number_format_i18n( $stats[ $key ] ?? 0 ) ); ?></b><?php echo esc_html( $label ); ?></div>
		<?php endforeach; ?>
		</div>
		<?php if ( $busy ) : ?><p class="mc-alert">Page migration in progress · <?php echo absint( $job['done'] ) . ' / ' . count( $job['items'] ); ?> processed. <a href="<?php echo esc_url( self::url( self::PAGES ) ); ?>">Resume page migration →</a></p><?php endif; ?>
		<?php if ( ! $elementor ) : ?><p class="mc-alert">Activate Elementor to scan pages or restore designs. <?php echo $pro ? 'You can still import trusted JSON files below.' : 'Template file import requires PageSathi Pro.'; ?></p><?php endif; ?>
		<div class="mc-grid">
		<?php
		if ( $site && $elementor ) {
			self::card( 'site', 'Migrate entire website', 'Scan published pages and supported theme layouts together. Review exclusions before switching.',
				$live ? 'Review switch' : ( $plan ? 'Continue migration' : 'Start website migration' ), self::url( self::SITE ), $live ? 'Site status' : ( $plan ? 'In progress' : 'Recommended' ) );
		}
		if ( $elementor ) {
			self::card( 'pages', 'Import selected pages', 'Try one page or choose a group. Compare the original and the PageSathi draft side by side.', 'Choose pages', self::url( self::PAGES ), $site ? '' : 'Start here' );
		}
		if ( $pro ) {
			self::card( 'templates', 'Import templates', 'Bring in headers, footers and saved layouts from this site or an Elementor JSON file.', 'Choose templates', self::url( self::TEMPLATES ) );
		} else {
			self::card( 'templates', 'Website & template import', 'PageSathi Pro adds site migration, headers, footers and JSON template imports.', pagesathi_offer_pro() ? 'Upgrade to Pro' : 'Manage license', pagesathi_upgrade_url(), 'Pro' );
		}
		?>
		</div>
		<div class="mc-tip"><?php self::icon( 'backups' ); ?><span>Before switching, take a full site backup. <a href="<?php echo esc_url( self::tab( 'help' ) ); ?>">Read the migration guide →</a></span></div>
		<?php
	}


	/** Request-only cache of display rows. Never cache backup data or bypass the permission check. */
	private static function history_rows( array $ids ): array {
		global $wpdb;
		$info = [];
		$ids = array_values( array_unique( array_map( 'absint', $ids ) ) );
		wp_cache_add_non_persistent_groups( [ 'pagesathi_history' ] );
		foreach ( array_chunk( $ids, 20 ) as $batch ) {
			$cache_key = get_current_user_id() . ':' . wp_cache_get_last_changed( 'posts' ) . ':' . implode( ',', $batch );
			$records = wp_cache_get( $cache_key, 'pagesathi_history' );
			if ( false === $records ) {
				$batch = array_pad( $batch, 20, $batch[0] );
				$records = $wpdb->get_results( $wpdb->prepare(
					"SELECT post_id, meta_key, CASE WHEN meta_key IN ('_pagesathi_migration_log','_ps_template_history') THEN meta_value ELSE '' END AS log_text
					FROM {$wpdb->postmeta} WHERE post_id IN (%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d)
					AND meta_key IN (%s,%s,%s,%s) ORDER BY meta_id ASC",
					$batch[0], $batch[1], $batch[2], $batch[3], $batch[4], $batch[5], $batch[6], $batch[7], $batch[8], $batch[9],
					$batch[10], $batch[11], $batch[12], $batch[13], $batch[14], $batch[15], $batch[16], $batch[17], $batch[18], $batch[19],
					PageSathi_Migration::BACKUP, PageSathi_Migration::HISTORY, '_pagesathi_migration_log', '_ps_template_history'
				) );
				if ( $wpdb->last_error ) {
					continue;
				}
				wp_cache_set( $cache_key, $records, 'pagesathi_history', 60 );
			}
			foreach ( $records as $record ) {
				$info[ $record->post_id ][ $record->meta_key ][] = $record->log_text;
			}
		}
		return $info;
	}

	private static function history( $backups ) {
		$tab = $backups ? 'backups' : 'history';
		$templates = self::pro() && 'templates' === \PageSathi_View_Query::token( 'list' );
		$live = self::site() ? get_option( '_ps_site_live' ) : false;
		if ( ! $backups && self::site() ) {
			do_action( 'pagesathi_migration_site_history' );
		}
		if ( $backups && $live ) {
			echo '<section class="mc-box"><h2>Website restore</h2><p>Restore the website switch as a group before changing individual items. Later edits are protected.</p>';
			if ( defined( 'ELEMENTOR_VERSION' ) ) {
				echo '<a href="' . esc_url( self::url( self::SITE ) . '#ps-site-restore' ) . '">Review website restore →</a>';
			} else {
				echo '<p>Reactivate Elementor to restore your site.</p>';
			}
			echo '</section>';
		}
		echo '<section class="mc-box"><h2>' . ( $backups ? 'Available recovery options' : 'Activity by item' ) . '</h2>';
		if ( self::pro() ) {
			foreach ( [ 'pages'=>'Pages', 'templates'=>'Templates' ] as $key => $label ) {
				$selected = $templates === ( 'templates' === $key );
				echo '<a class="mc-chip" aria-current="' . ( $selected ? 'page' : 'false' ) . '" href="' . esc_url( self::tab( $tab, [ 'list'=>$key ] ) ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		$number = max( 1, \PageSathi_View_Query::id( 'paged' ) );
		$keys = $templates ? [ '_ps_template_origin' ] : ( $backups ? [ PageSathi_Migration::BACKUP, PageSathi_Migration::HISTORY ] : [ '_pagesathi_migration_log' ] );
		$filter = [ 'relation'=>'OR' ];
		foreach ( $keys as $key ) {
			$filter[] = [ 'key'=>$key, 'compare'=>'EXISTS' ];
		}
		$q = new WP_Query( [
			'post_type'=>$templates ? 'pagesathi_library' : 'page', 'post_status'=>$templates ? [ 'publish','draft' ] : 'publish',
			'posts_per_page'=>$templates ? 20 : 12, 'paged'=>$number, 'orderby'=>$templates ? 'ID' : 'title ID', 'order'=>$templates ? 'DESC' : 'ASC', 'meta_query'=>$filter,
			'update_post_meta_cache'=>false, 'update_post_term_cache'=>false,
		] );
		if ( ! $q->posts ) {
			echo '<p>' . ( $backups ? 'No recovery items here yet. Saved designs will appear after a switch or restore.' : 'No activity in this list yet.' ) . '</p>';
		} else {
			$allowed = array_filter( $q->posts, static function ( $post ) {
				return current_user_can( 'edit_post', $post->ID );
			} );
			$info = self::history_rows( wp_list_pluck( $allowed, 'ID' ) );
			foreach ( $allowed as $post ) {
				$id = $post->ID;
				$meta = $info[ $id ] ?? [];
				$log = maybe_unserialize( $meta['_pagesathi_migration_log'][0] ?? '' );
				$moved = ! empty( $meta[ PageSathi_Migration::BACKUP ] );
				$saved = count( $meta[ PageSathi_Migration::HISTORY ] ?? [] );
				$name = $post->post_title ?: 'Untitled';
				?>
				<div class="mc-row">
					<div><strong><?php echo esc_html( $name . ' · #' . $id ); ?></strong>
					<?php if ( $templates ) : ?>
						<p><?php echo 'publish' === $post->post_status ? 'Published copy' : 'Draft copy'; ?> · <?php echo count( $meta['_ps_template_history'] ?? [] ); ?> saved rule sets</p>
						<?php if ( ! $backups && ! empty( $meta['_ps_template_history'] ) ) : ?>
						<details><summary>Rule history</summary>
						<?php foreach ( array_reverse( $meta['_ps_template_history'] ) as $saved_rules ) :
							$entry = maybe_unserialize( $saved_rules );
							if ( ! empty( $entry['time'] ) ) {
								echo '<p>' . esc_html( wp_date( 'M j, Y H:i', $entry['time'] ) . ' · ' . implode( ', ', array_filter( (array) $entry['rules'], 'is_string' ) ) ) . '</p>';
							}
						endforeach; ?></details>
						<?php endif; ?>
					<?php elseif ( $backups ) : ?>
						<p><?php echo $moved ? 'Original Elementor layout retained' : 'Elementor restored'; ?> · <?php echo absint( $saved ); ?> PageSathi backups</p>
					<?php elseif ( is_array( $log ) && $log ) : ?>
						<details><summary><?php echo esc_html( wp_date( 'M j, Y H:i', $log[0]['time'] ) . ' · ' . $log[0]['message'] ); ?></summary>
						<?php foreach ( $log as $entry ) : ?><p><?php echo esc_html( wp_date( 'M j, H:i', $entry['time'] ) . ' · ' . $entry['op'] . ' · ' . $entry['message'] ); ?></p><?php endforeach; ?>
						</details>
					<?php endif; ?>
					</div>
					<?php if ( $templates ) : ?>
						<a href="<?php echo esc_url( self::url( self::TEMPLATES, [ 'copies'=>$number ] ) . '#ps-copy-' . $id ); ?>">Review copy →</a>
					<?php elseif ( $moved || $saved ) : ?>
						<a href="<?php echo esc_url( self::url( self::PAGES, [ 'recovery'=>$id ] ) ); ?>"><?php echo $moved ? 'Preview &amp; restore' : 'Backup history'; ?> →</a>
					<?php endif; ?>
				</div>
				<?php
			}
			echo wp_kses_post( paginate_links( [ 'total'=>$q->max_num_pages, 'current'=>$number, 'base'=>self::tab( $tab, [ 'list'=>$templates ? 'templates' : 'pages' ] ) . '&paged=%#%', 'format'=>'' ] ) );
		}
		echo '</section>';
	}

	private static function help() {
		?>
		<section class="mc-box"><h2>From Elementor to PageSathi</h2>
			<ol>
				<li><strong>Start with a backup.</strong> Save your files and database. Keep Elementor active. For a full switch, test on a staging site first.</li>
				<li><strong>Choose a starting point.</strong> Try one published page first. PageSathi Pro adds website migration and template imports. Keep Elementor Pro active to switch theme templates.</li>
				<li><strong>Review the drafts.</strong> Compare desktop and mobile views, links, forms, menus and display conditions. Check exclusions before publishing.</li>
				<li><strong>Confirm the switch.</strong> Clear your page cache and check the public site. Keep both builders installed until you have verified the results.</li>
			</ol>
			<details><summary>Can I import a JSON file without Elementor?</summary><p>With PageSathi Pro, open Import templates and select a trusted Elementor export. Set display rules and check media references before publishing.</p></details>
			<details><summary>What stays in Elementor?</summary><p>Site kits, popups, form submissions and unsupported layouts need separate setup. A scan lists excluded items.</p></details>
			<details><summary>How do I undo a switch?</summary><p>Open Backups &amp; restore. Restore a website switch as a group or review a single page. Automatic restore skips later edits. Returning a template copy to draft does not reactivate its original.</p></details>
			<details><summary>What if the connection drops?</summary><p>Check History and the current website or page workflow before retrying. If a restore is pending, resolve it before starting a new switch.</p></details>
		</section>
		<?php
	}


	public static function screen() {
		if ( ! self::allowed() ) {
			wp_die( 'Administrator access is required.', '', [ 'response'=>403 ] );
		}
		$tab = sanitize_key( \PageSathi_View_Query::token( 'tab' ) ?? '' );
		$tab = isset( self::TABS[ $tab ] ) ? $tab : 'overview';
		?>
		<div class="wrap" id="ps-center">
		<style>
		#ps-center{--ink:#122845;--blue:#184e91;--border:#dbe2ec;max-width:1160px;color:var(--ink);font-size:14px;line-height:1.55;margin:26px 24px 42px 0}
		#ps-center *{box-sizing:border-box}#ps-center a{color:var(--blue);font-weight:600;text-underline-offset:3px}
		#ps-center a:focus-visible,#ps-center summary:focus-visible{outline:3px solid #2872bd;outline-offset:3px}
		#ps-center h1,#ps-center h2,#ps-center h3{color:var(--ink);line-height:1.27;margin:0;font-weight:650;letter-spacing:-.025em;padding:0}
		#ps-center h1{font-size:29px}#ps-center h2{font-size:22px}#ps-center h3{font-size:19px;margin-top:20px}
		#ps-center p{font-size:14px;line-height:1.6;margin:8px 0;color:#465c76}
		#ps-center .mc-top,#ps-center .mc-row,#ps-center .mc-hero{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
		#ps-center .mc-state,#ps-center .mc-badge{font-weight:600;border-radius:24px;padding:5px 11px;line-height:1.4;font-size:12px;background:#dbf5e9;color:#115c45}
		#ps-center .mc-state:before{content:'';display:inline-block;width:7px;height:7px;border-radius:100%;background:currentColor;margin:0 7px 1px 0}
		#ps-center .mc-inactive,#ps-center .mc-alert{color:#794009;background:#fff1da}
		#ps-center .mc-badge{background:#fff0de;color:#8b3909}
		#ps-center nav{display:flex;gap:26px;margin:18px 0 22px;border-bottom:1px solid #cdd6e3;flex-wrap:wrap}
		#ps-center nav a,#ps-center .mc-go,#ps-center .mc-tip{display:flex;align-items:center;gap:8px}
		#ps-center nav a{padding:12px 3px;color:#455873;text-decoration:none;border-bottom:3px solid transparent}
		#ps-center nav a[aria-current=page],#ps-center nav a:hover{color:var(--ink);border-color:#ea641e}
		#ps-center .mc-hero{background:radial-gradient(ellipse at top right,#285182,transparent 62%),#112948;padding:18px 32px;border-radius:18px 18px 0 0;min-height:152px;flex-wrap:nowrap}
		#ps-center .mc-hero h2{color:white;font-size:clamp(22px,2.1vw,30px)}#ps-center .mc-hero p{color:#d8e5f9;font-size:15px;max-width:560px}
		#ps-center .mc-art{width:23%;min-width:170px;max-width:250px}
		#ps-center .mc-stats,#ps-center .mc-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr))}
		#ps-center .mc-stats{background:white;border:1px solid var(--border);padding:18px 6px;border-radius:0 0 18px 18px}
		#ps-center .mc-stats div{padding:0 22px;border-right:1px solid var(--border);color:#465c76;font-size:13px}
		#ps-center .mc-stats div:last-child{border:0}#ps-center .mc-stats b{display:block;font-size:25px;color:var(--ink);line-height:1.25;font-variant-numeric:tabular-nums}
		#ps-center .mc-grid{grid-template-columns:repeat(auto-fit,minmax(min(100%,250px),1fr));gap:16px;margin-top:22px}
		#ps-center .mc-box,#ps-center .mc-card{border:1px solid var(--border);background:white;border-radius:16px;padding:24px;box-shadow:0 4px 12px #1e395407}
		#ps-center .mc-card{display:flex;flex-direction:column;text-decoration:none;font-weight:400}
		#ps-center .mc-card:hover{border-color:#759ac4;box-shadow:0 6px 20px #142f4f10}
		#ps-center .mc-card p{margin:10px 0 24px}
		#ps-center .mc-icon{display:grid;place-items:center;background:#e5efff;color:#1754a4;width:46px;height:46px;border-radius:13px}
		#ps-center .mc-icon svg{width:25px;height:25px}
		#ps-center .mc-site .mc-icon{background:#ffebdb;color:#ab4209}
		#ps-center .mc-templates .mc-icon{background:#d9f5ef;color:#086457}
		#ps-center .mc-go{justify-content:space-between;font-weight:600;border-radius:10px;padding:11px 14px;background:#edf3fd;margin-top:auto}
		#ps-center .mc-card:first-child .mc-go{background:#142e52;color:white}
		#ps-center .mc-card:hover .mc-go{background:#204f88;color:white}
		#ps-center .mc-tip,#ps-center .mc-alert{padding:16px;border-radius:12px;margin-top:18px}
		#ps-center .mc-tip{background:#e6edf6;color:#374e6b}#ps-center svg{flex-shrink:0}
		#ps-center .mc-box{margin-bottom:18px}#ps-center .mc-box h2{margin-bottom:14px}
		#ps-center .mc-chip{display:inline-block;padding:7px 16px;background:#eef3f9;text-decoration:none;border-radius:30px;margin:0 6px 14px 0}
		#ps-center .mc-chip[aria-current=page]{color:white;background:#153256}
		#ps-center summary{cursor:pointer;padding:9px 0;font-weight:600;color:#154e86}
		#ps-center .mc-row{border-top:1px solid var(--border);padding:14px 0;overflow-wrap:anywhere}
		#ps-center .mc-row p{margin:3px 0}#ps-center li{margin-bottom:12px}
		#ps-center #mc-report{background:#f3f7fd;border-radius:12px;padding:18px;margin:8px 0}
		#ps-center #mc-report .ps-metrics{display:flex;flex-wrap:wrap;gap:18px}
		#ps-center #mc-report .ps-metrics strong{margin-right:6px}
		#ps-center #mc-report .item{display:flex;gap:12px;flex-wrap:wrap;padding:8px 0;border-top:1px solid var(--border)}
		#ps-center .page-numbers{display:inline-block;padding:8px}
		@media(max-width:1000px){#ps-center .mc-grid{grid-template-columns:1fr}#ps-center .mc-card{padding:18px}#ps-center h3{margin-top:12px}#ps-center .mc-card p{margin-bottom:14px}}
		@media(max-width:782px){#ps-center{margin:16px 10px 32px 0}#ps-center .mc-art{display:none}#ps-center .mc-hero{padding:22px;min-height:0}#ps-center nav{display:grid;grid-template-columns:1fr 1fr;gap:0 10px;font-size:13px;margin:14px 0}#ps-center .mc-stats{grid-template-columns:1fr 1fr;row-gap:14px}#ps-center .mc-stats div{padding:0 12px}#ps-center .mc-stats div:nth-child(even){border:0}#ps-center .mc-box{padding:16px}}
		</style>
		<div class="mc-top"><h1>Migration Center</h1>
			<span class="mc-state <?php echo defined( 'ELEMENTOR_VERSION' ) ? '' : 'mc-inactive'; ?>"><?php echo defined( 'ELEMENTOR_PRO_VERSION' ) ? 'Elementor Pro active' : ( defined( 'ELEMENTOR_VERSION' ) ? 'Elementor active' : 'Elementor inactive' ); ?></span>
		</div>
		<nav aria-label="Migration Center">
		<?php foreach ( self::TABS as $key => $label ) : ?>
			<a href="<?php echo esc_url( self::tab( $key ) ); ?>" aria-current="<?php echo $key === $tab ? 'page' : 'false'; ?>"><?php self::icon( $key ); echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
		</nav>
		<?php
		if ( 'overview' === $tab ) {
			self::overview();
		} elseif ( 'help' === $tab ) {
			self::help();
		} else {
			self::history( 'backups' === $tab );
		}
		?>
		</div>
		<?php
	}
}

add_action( 'admin_menu', [ 'PageSathi_Migration_Center', 'menu' ], 998 );
add_action( 'admin_head', [ 'PageSathi_Migration_Center', 'compact' ], 1000 );
