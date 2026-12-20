<?php
namespace PageSathi;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
?>
<div id="pagesathi-panel-get-pro-elements-sticky">
	<div class="pagesathi-get-pro-sticky-message">
		<?php echo esc_html( $pagesathi_promotion_data_sticky['message'] ); ?>
		<a target="_blank" href="<?php echo esc_url( $pagesathi_promotion_data_sticky['url'] ); ?>"><?php echo esc_html( $pagesathi_promotion_data_sticky['button_text'] ); ?></a>
	</div>
</div>
