( function ( wp ) {
	'use strict';
	const el = wp.element.createElement;
	const __ = wp.i18n.__;
	const fields = {
		name: __( 'Business name', 'pagesathi' ),
		hindi: __( 'Hindi name (optional)', 'pagesathi' ),
		area: __( 'Area served', 'pagesathi' ),
		hours: __( 'Opening hours', 'pagesathi' ),
		phone: __( 'Public phone and WhatsApp number', 'pagesathi' ),
		message: __( 'Suggested WhatsApp message', 'pagesathi' )
	};
	const attributes = {};
	Object.keys( fields ).forEach( key => { attributes[ key ] = { type: 'string', default: '' }; } );
	wp.blocks.registerBlockType( 'pagesathi/local-card', {
		apiVersion: 3,
		title: __( 'PageSathi Local Card', 'pagesathi' ),
		description: __( 'Show a local business in English and Hindi with call and WhatsApp links.', 'pagesathi' ),
		category: 'widgets',
		icon: 'store',
		attributes,
		supports: { html: false },
		edit: function Edit( props ) {
			const a = props.attributes;
			const valid = /^(?:[6-9]\d{9}|\+[1-9]\d{7,14})$/.test( a.phone.replace( /[\s().-]/g, '' ) );
			const inputs = Object.keys( fields ).map( key => el( wp.components.TextControl, {
				key, label: fields[ key ], value: a[ key ],
				onChange: value => props.setAttributes( { [ key ]: value } ),
				help: key === 'phone' ? __( 'Use a 10-digit Indian mobile number or include + and the country code. Only publish a business contact.', 'pagesathi' ) : undefined,
				__next40pxDefaultSize: true
			} ) );
			if ( !a.name.trim() && !a.hindi.trim() ) {
				inputs.push( el( 'p', { key: 'name-tip' }, __( 'Enter at least one name to display the card.', 'pagesathi' ) ) );
			}
			if ( a.phone && !valid ) {
				inputs.push( el( 'p', { key: 'number-tip', role: 'status' }, __( 'Check the number. Contact buttons are hidden until it is valid.', 'pagesathi' ) ) );
			}
			return el( 'div', wp.blockEditor.useBlockProps(),
				el( wp.blockEditor.InspectorControls, {}, el( wp.components.PanelBody, { title: __( 'Business details', 'pagesathi' ) }, inputs ) ),
				el( 'div', { style: { background:'#071936', color:'#fff', padding:'1.5rem', borderRadius:'18px', overflowWrap:'anywhere', maxWidth:'36rem' } },
					el( 'strong', { style:{ fontSize:'1.55em' } }, a.name || ( !a.hindi && __( 'Add your business in the block settings', 'pagesathi' ) ) ),
					el( 'div', { lang:'hi', style:{ color:'#ffbe86', fontSize:'1.25em' } }, a.hindi ),
					el( 'div', {}, a.area ), el( 'div', {}, a.hours ),
					valid && el( 'div', { style: { color:'#ffbe86', marginTop:'1em' } }, __( 'Call', 'pagesathi' ) + ' · कॉल करें   /   WhatsApp' )
				)
			);
		},
		save: () => null
	} );
} )( window.wp );
