<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * @var array $reports
 */
foreach ( $reports as $pagesathi_report_name => $pagesathi_report ) : ?>
	<div class="pagesathi-system-info-section pagesathi-system-info-<?php echo esc_attr( $pagesathi_report_name ); ?>">
		<table class="widefat">
			<thead>
			<tr>
				<th><?php $pagesathi_report['report']->print_html_label( ( $pagesathi_report['label'] ) ); ?></th>
				<th></th>
				<th></th>
			</tr>
			</thead>
			<tbody>
			<?php
				$pagesathi_report['report']->print_html();
			?>
			</tbody>
		</table>
	</div>
	<?php
endforeach;
