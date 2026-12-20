<?php
namespace PageSathi;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
$pagesathi_user = wp_get_current_user();

$pagesathi_ajax = Plugin::$instance->common->get_component( 'ajax' );

$pagesathi_beta_tester_email = $pagesathi_user->user_email;

/**
 * Print beta tester dialog.
 *
 * Display a dialog box to suggest the user to opt-in to the beta testers newsletter.
 *
 * Fired by `admin_footer` filter.
 *
 * @since  2.6.0
 * @access public
 */
?>
<script type="text/template" id="tmpl-pagesathi-beta-tester">
	<form id="pagesathi-beta-tester-form" method="post">
		<?php // PHPCS - This is a nonce, doesn't need to be escaped. ?>
		<input type="hidden" name="_nonce" value="<?php echo $pagesathi_ajax->create_nonce(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
		<div id="pagesathi-beta-tester-form__caption"><?php echo esc_html__( 'Get Beta Updates', 'pagesathi' ); ?></div>
		<div id="pagesathi-beta-tester-form__description"><?php echo esc_html__( 'As a beta tester, you’ll receive an update that includes a testing version of Elementor and its content directly to your Email', 'pagesathi' ); ?></div>
		<div id="pagesathi-beta-tester-form__input-wrapper">
			<input id="pagesathi-beta-tester-form__email" name="beta_tester_email" type="email" placeholder="<?php echo esc_attr__( 'Your Email', 'pagesathi' ); ?>" required value="<?php echo esc_attr( $pagesathi_beta_tester_email ); ?>" />
			<button id="pagesathi-beta-tester-form__submit" class="pagesathi-button">
				<span class="pagesathi-state-icon">
					<i class="eicon-loading eicon-animation-spin" aria-hidden="true"></i>
				</span>
				<?php echo esc_html__( 'Sign Up', 'pagesathi' ); ?>
			</button>
		</div>
		<div id="pagesathi-beta-tester-form__terms">
			<?php
			printf(
				/* translators: 1. "Terms of service" link, 2. "Privacy policy" link */
				esc_html__( 'By clicking Sign Up, you agree to Elementor\'s %1$s and %2$s', 'pagesathi' ),
				sprintf(
					'<a href="%1$s" target="_blank">%2$s</a>',
					esc_url( Beta_Testers::NEWSLETTER_TERMS_URL ),
					esc_html__( 'Terms of Service', 'pagesathi' )
				),
				sprintf(
					'<a href="%1$s" target="_blank">%2$s</a>',
					esc_url( Beta_Testers::NEWSLETTER_PRIVACY_URL ),
					esc_html__( 'Privacy Policy', 'pagesathi' )
				)
			)
			?>
		</div>
	</form>
</script>
