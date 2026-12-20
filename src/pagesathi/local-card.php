<?php
/**
 * Bilingual business card, shared by the block editor and Shortcode widget.
 *
 * @package PageSathi
 */

defined( 'ABSPATH' ) || exit;

function pagesathi_local_card_render( $settings ) {
	$settings = shortcode_atts(
		array(
			'name'    => '',
			'hindi'   => '',
			'area'    => '',
			'hours'   => '',
			'phone'   => '',
			'message' => '',
		),
		(array) $settings
	);
	foreach ( $settings as $key => $value ) {
		$settings[ $key ] = is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';
	}
	if ( '' === $settings['name'] && '' === $settings['hindi'] ) {
		return '';
	}

	$number = preg_replace( '/[\s().-]/', '', $settings['phone'] );
	if ( preg_match( '/^[6-9][0-9]{9}$/D', $number ) ) {
		$number = '+91' . $number;
	}
	$can_call = preg_match( '/^\+[1-9][0-9]{7,14}$/D', $number );
	$chat     = 'https://wa.me/' . substr( $number, 1 );
	if ( '' !== $settings['message'] ) {
		$chat .= '?text=' . rawurlencode( $settings['message'] );
	}
	ob_start();
	?>
	<div class="pagesathi-local" style="box-sizing:border-box;max-width:36rem;padding:clamp(1rem,4vw,2rem);background:#071936;color:#fff;border-radius:18px;overflow-wrap:anywhere;font-size:1rem;line-height:1.65">
		<?php if ( $settings['name'] ) : ?>
			<strong style="display:block;color:#fff;font-size:1.55em;line-height:1.35"><?php echo esc_html( $settings['name'] ); ?></strong>
		<?php endif; ?>
		<?php if ( $settings['hindi'] ) : ?>
			<strong lang="hi" style="display:block;color:#ffbe86;font-size:1.25em"><?php echo esc_html( $settings['hindi'] ); ?></strong>
		<?php endif; ?>
		<?php if ( $settings['area'] ) : ?>
			<div style="margin-top:1em"><?php echo esc_html( $settings['area'] ); ?></div>
		<?php endif; ?>
		<?php if ( $settings['hours'] ) : ?>
			<div><?php echo esc_html( $settings['hours'] ); ?></div>
		<?php endif; ?>
		<?php if ( $can_call ) : ?>
			<div style="display:flex;flex-wrap:wrap;gap:.75rem;margin-top:1.25em">
				<a style="border-radius:9px;background:#ff994e;color:#071936;padding:.7em 1em;text-decoration:none;font-weight:700" href="<?php echo esc_url( 'tel:' . $number ); ?>"><?php esc_html_e( 'Call', 'pagesathi' ); ?> <span lang="hi">· कॉल करें</span></a>
				<a rel="noreferrer" style="border-radius:9px;background:#fff;color:#071936;padding:.7em 1em;text-decoration:none;font-weight:700" href="<?php echo esc_url( $chat ); ?>">WhatsApp</a>
			</div>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}

function pagesathi_local_card_register() {
	$fields = array_fill_keys( array( 'name', 'hindi', 'area', 'hours', 'phone', 'message' ), array( 'type' => 'string', 'default' => '' ) );
	wp_register_script( 'pagesathi-local-card', plugins_url( 'local-card.js', __FILE__ ), array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ), PAGESATHI_VERSION, true );
	wp_set_script_translations( 'pagesathi-local-card', 'pagesathi' );
	register_block_type(
		'pagesathi/local-card',
		array(
			'api_version'     => 3,
			'attributes'      => $fields,
			'editor_script'   => 'pagesathi-local-card',
			'render_callback' => 'pagesathi_local_card_render',
		)
	);
	add_shortcode( 'pagesathi_local_card', 'pagesathi_local_card_render' );
}
add_action( 'init', 'pagesathi_local_card_register' );
