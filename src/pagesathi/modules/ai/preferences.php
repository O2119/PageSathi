<?php
namespace PageSathi\Modules\Ai;

use PageSathi\User;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Preferences {

	const ENABLE_AI = 'pagesathi_enable_ai';

	private static function legacy_enable_ai_key(): string {
		return 'elementor_enable_ai';
	}

	private static function read_user_choice( $key, $user_id ) {
		global $wpdb;
		if ( empty( $user_id ) ) {
			$user_id = get_current_user_id();
		}
		$value = get_user_option( $key, $user_id );
		if ( false !== $value ) {
			return $value;
		}
		$user = get_userdata( $user_id );
		if ( $user && ( $user->has_prop( $wpdb->get_blog_prefix() . $key ) || $user->has_prop( $key ) ) ) {
			return false;
		}
		return null;
	}

	private static function get_preference_value( $user_id, $fallback ) {
		$value = self::read_user_choice( static::ENABLE_AI, $user_id );
		if ( null === $value && self::ENABLE_AI === static::ENABLE_AI ) {
			$value = self::read_user_choice( self::legacy_enable_ai_key(), $user_id );
		}
		return null === $value ? $fallback : $value;
	}

	private static function get_posted_choice( $user_id ) {
        if ( ! isset( $_POST['_wpnonce'] ) || ! is_string( $_POST['_wpnonce'] )
            || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'update-user_' . $user_id ) ) {
            return null;
        }
        $key = static::ENABLE_AI;
        if ( ! isset( $_POST[ $key ] ) && self::ENABLE_AI === $key ) {
            $key = self::legacy_enable_ai_key();
        }
        if ( ! isset( $_POST[ $key ] ) ) {
            return '0';
        }
        if ( ! is_string( $_POST[ $key ] ) || ! in_array( wp_unslash( $_POST[ $key ] ), [ '0', '1' ], true ) ) {
            return null;
        }
        $choice = sanitize_key( wp_unslash( $_POST[ $key ] ) );
        return in_array( $choice, [ '0', '1' ], true ) ? $choice : null;
    }

	/**
	 * Register actions and hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'personal_options', function ( \WP_User $user ) {
			$this->add_personal_options_settings( $user );
		} );

		add_action( 'personal_options_update', function ( $user_id ) {
			$this->update_personal_options_settings( $user_id );
		} );

		add_action( 'edit_user_profile_update', function ( $user_id ) {
			$this->update_personal_options_settings( $user_id );
		} );
	}

	/**
	 * Determine if AI features are enabled for a user.
	 *
	 * @param int $user_id - User ID.
	 *
	 * @return bool
	 */
	public static function is_ai_enabled( $user_id ) {
		return (bool) self::get_preference_value( $user_id, true );
	}

	/**
	 * Add settings to the "Personal Options".
	 *
	 * @param \WP_User $user - User object.
	 *
	 * @return void
	 */
	protected function add_personal_options_settings( \WP_User $user ) {
		if ( ! $this->has_permissions_to_edit_user( $user->ID ) ) {
			return;
		}

		$ai_value = self::get_preference_value( $user->ID, '1' );
		?>
			<tr>
				<th style="padding:0px">
		<h2><?php echo esc_html__( 'Elementor - AI', 'pagesathi' ); ?></h2>
				</th>
			</tr>
		<tr>
			<th>
					<label for="<?php echo esc_attr( static::ENABLE_AI ); ?>">
						<?php echo esc_html__( 'Status', 'pagesathi' ); ?>
					</label>
			</th>
				<td>
					<label for="<?php echo esc_attr( static::ENABLE_AI ); ?>">
						<input name="<?php echo esc_attr( static::ENABLE_AI ); ?>" id="<?php echo esc_attr( static::ENABLE_AI ); ?>" type="checkbox" value="1"<?php checked( '1', $ai_value ); ?> />
						<?php echo esc_html__( 'Enable Elementor AI functionality', 'pagesathi' ); ?>
					</label>
				</td>
			</tr>
		<?php
	}

	/**
	 * Save the settings in the "Personal Options".
	 *
	 * @param int $user_id - User ID.
	 *
	 * @return void
	 */
	protected function update_personal_options_settings( $user_id ) {
		if ( ! $this->has_permissions_to_edit_user( $user_id ) ) {
			return;
		}

		$ai_value = self::get_posted_choice( $user_id );
        if ( null === $ai_value ) {
            return;
        }

		update_user_option( $user_id, static::ENABLE_AI, sanitize_text_field( $ai_value ) );
	}

	/**
	 * Determine if the current user has permission to view/change preferences of a user.
	 *
	 * @param int $user_id
	 *
	 * @return bool
	 */
	protected function has_permissions_to_edit_user( $user_id ) {
		return current_user_can( 'edit_user', $user_id );
	}
}
