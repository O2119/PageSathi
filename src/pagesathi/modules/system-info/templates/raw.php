<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * @var array $reports
 * @var int   $tabs_count
 */
$tabs_count++;

foreach ( $reports as $pagesathi_report_name => $pagesathi_report ) :
	$pagesathi_report['report']->print_raw( $tabs_count );

	if ( ! empty( $pagesathi_report['sub'] ) ) :
		$this->print_report( $pagesathi_report['sub'], $template, true );
	endif;
endforeach;

$tabs_count--;
