<?php
namespace PageSathi;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Widget_Common_Optimized extends Widget_Common_Base {

	const WRAPPER_SELECTOR = '{{WRAPPER}}';
	const WRAPPER_SELECTOR_CHILD = '{{WRAPPER}}';
	const WRAPPER_SELECTOR_HOVER = '{{WRAPPER}}:hover';
	const WRAPPER_SELECTOR_HOVER_CHILD = '{{WRAPPER}}:hover';
	const MASK_SELECTOR_DEFAULT = '{{WRAPPER}}:not( :is([data-widget_type^="image."],[data-widget_type^="theme-site-logo."],[data-widget_type^="theme-post-featured-image."]) )';
	const MASK_SELECTOR_IMG = '{{WRAPPER}}:is([data-widget_type^="image."],[data-widget_type^="theme-site-logo."],[data-widget_type^="theme-post-featured-image."]) img';
	const TRANSFORM_SELECTOR_CLASS = '';
	const MARGIN = 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} calc(var(--kit-widget-spacing, 0px) + {{BOTTOM}}{{UNIT}}) {{LEFT}}{{UNIT}};';

	public function get_name() {
		return 'common-optimized'; // TODO: Rename to 'common' and use this version when the Optimized Markup feature is merged.
	}
}
