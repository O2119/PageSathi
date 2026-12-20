<?php
namespace PageSathi\Core\Upgrade;

use PageSathi\Core\Base\DB_Upgrades_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Manager extends DB_Upgrades_Manager {

	/**
	 * @deprecated 3.17.0
	 */
	const INSTALLS_HISTORY_META = 'pagesathi_install_history';

	protected const LEGACY_INSTALLS_HISTORY_META = 'elementor_install_history';

	const VERSION_OPTION_NAME = 'pagesathi_version';

	protected const LEGACY_VERSION_OPTION_NAME = 'elementor_version';

	public static function get_install_history_meta() {
		return static::INSTALLS_HISTORY_META;
	}

	/**
	 * TODO: Remove in future releases
	 *
	 * @deprecated 3.1.0
	 */
	public function should_upgrade() {
		if ( static::can_read_legacy_state() && ( 'pagesathi' === $this->get_plugin_name() ) && version_compare( $this->get_current_version(), '2.4.2', '<' ) ) {
			delete_option( 'elementor_log' );
		}

		return parent::should_upgrade();
	}

	public function get_name() {
		return 'upgrade';
	}

	public function get_action() {
		return 'pagesathi_updater';
	}

	public function get_plugin_name() {
		return 'pagesathi';
	}

	public function get_legacy_actions() {
		return [ 'elementor_updater' ];
	}

	public function get_legacy_plugin_name() {
		return 'elementor';
	}

	public function get_plugin_label() {
		return esc_html__( 'PageSathi', 'pagesathi' );
	}

	public function get_updater_label() {
		return esc_html__( 'PageSathi Data Updater', 'pagesathi' );
	}

	public function get_new_version() {
		return PAGESATHI_VERSION;
	}

	public function get_version_option_name() {
		return static::VERSION_OPTION_NAME;
	}

	public static function get_stored_version() {
		return static::get_migrated_upgrade_option( static::VERSION_OPTION_NAME, static::LEGACY_VERSION_OPTION_NAME );
	}

	private static function get_migrated_upgrade_option( $name, $legacy_name ) {
		$value = get_option( $name );
		if ( false !== $value ) {
			return $value;
		}

		if ( ! static::can_read_legacy_state() ) {
			return false;
		}
		$legacy_value = get_option( $legacy_name );
		if ( false !== $legacy_value ) {
			add_option( $name, $legacy_value );
			return get_option( $name, $legacy_value );
		}

		return false;
	}

	public function get_current_version() {
		if ( null === $this->current_version ) {
			$this->current_version = static::get_stored_version();
		}

		return $this->current_version;
	}

	public function get_upgrades_class() {
		return 'PageSathi\Core\Upgrade\Upgrades';
	}

	public static function get_installs_history() {
		$history = static::get_migrated_upgrade_option( static::get_install_history_meta(), static::LEGACY_INSTALLS_HISTORY_META );
		return is_array( $history ) ? $history : [];
	}

	public static function install_compare( $version, $operator ) {
		$installs_history = self::get_installs_history();

		return version_compare(
			key( $installs_history ),
			$version ? $version : '0.0.0', // when no version assigned
			$operator
		);
	}

	protected function update_db_version() {
		parent::update_db_version();

		$installs_history = self::get_installs_history();

		$time = time();

		$installs_history[ $this->get_new_version() ] = $time;

		$old_version = $this->get_current_version();

		// If there was an old version of PageSathi, and there's no record for that install yet
		if ( $old_version && empty( $installs_history[ $old_version ] ) ) {
			$installs_history[ $old_version ] = $installs_history[ $this->get_new_version() ] - 1;
		}

		uksort( $installs_history, 'version_compare' );

		update_option( static::get_install_history_meta(), $installs_history );
	}

	public static function is_new_installation(): bool {
		$installs_history = self::get_installs_history();

		return empty( $installs_history ) || static::install_compare( PAGESATHI_VERSION, '>=' );
	}

	public static function had_install_prior_to( string $version ): bool {
		if ( ! $version ) {
			return false;
		}

		$installs_history = self::get_installs_history();

		if ( empty( $installs_history ) ) {
			return false;
		}

		uksort( $installs_history, 'version_compare' );

		$first_version = array_key_first( $installs_history );

		if ( ! $first_version ) {
			return false;
		}

		return version_compare( $first_version, $version, '<' );
	}
}
