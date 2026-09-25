( function () {
	'use strict';

	var strings = window.SEFWStrings || {};
	var labels = Object.assign( {
		title: 'Method title',
		method_id: 'Method ID',
		instance_id: 'Instance ID',
		line_total: 'Shipping total',
		tax_total: 'Tax charged',
		tax_status: 'Tax status',
		tax_breakdown: 'Tax breakdown',
		carrier: 'Carrier',
		service: 'Service',
		rate_id: 'Rate ID',
		rule: 'Rule',
		package: 'Package',
		quote: 'Quote or request ID',
		shipping_class: 'Shipping class',
		country: 'Country',
		region: 'Region',
		postcode_preview: 'Postcode preview',
		name: 'Product',
		sku: 'SKU',
		variation: 'Variation',
		quantity: 'Quantity',
		weight: 'Weight',
		dimensions: 'Dimensions'
	}, strings.labels || {} );

	function currentReport( root ) {
		var report;
		try {
			report = JSON.parse( root.getAttribute( 'data-sefw-report' ) || '{}' );
		} catch ( error ) {
			return {};
		}

		var includeOther = root.querySelector( '.sefw-include-other' );
		if ( ! includeOther || ! includeOther.checked ) {
			delete report.other_stored_data;
		}
		return report;
	}

	function formatField( label, field ) {
		if ( ! field || typeof field !== 'object' ) {
			return '';
		}
		var status = field.status || 'unknown';
		var statusLabel = strings.statuses && strings.statuses[ status ] ? strings.statuses[ status ] : status.replace( '-', ' ' );
		var value = field.value ? ': ' + field.value : '';
		var note = field.note ? ' — ' + field.note : '';
		return label + ' [' + statusLabel + ']' + value + note;
	}

	function reportAsText( report ) {
		var output = [
			'Shipping Evidence for WooCommerce',
			'Order #' + ( report.order_number || report.order_id || 'Unknown' ) + ' (ID ' + ( report.order_id || 'Unknown' ) + ')',
			'Report generated: ' + ( report.generated_at || 'Unknown' ),
			'',
			'System facts'
		];

		Object.keys( report.system || {} ).forEach( function ( key ) {
			output.push( ( strings.system_labels && strings.system_labels[ key ] ? strings.system_labels[ key ] : key.replace( /_/g, ' ' ) ) + ': ' + report.system[ key ] );
		} );
		if ( report.plugin ) {
			output.push( ( strings.plugin_label || report.plugin.name || 'Plugin' ) + ': ' + ( report.plugin.version || 'Unknown' ) );
		}

		output.push( '', 'Destination' );
		Object.keys( report.destination || {} ).forEach( function ( key ) {
			output.push( formatField( labels[ key ] || key, report.destination[ key ] ) );
		} );

		output.push( '', 'Shipping lines' );
		if ( ! ( report.shipping_lines || [] ).length ) {
			output.push( strings.no_shipping || 'No shipping lines are saved on this order.' );
		}
		( report.shipping_lines || [] ).forEach( function ( line, index ) {
			output.push( '', 'Shipping line ' + ( index + 1 ) );
			Object.keys( labels ).forEach( function ( key ) {
				if ( Object.prototype.hasOwnProperty.call( line, key ) ) {
					output.push( formatField( labels[ key ], line[ key ] ) );
				}
			} );
		} );

		output.push( '', 'Order items' );
		( report.items || [] ).forEach( function ( item, index ) {
			output.push( '', 'Item ' + ( index + 1 ) );
			Object.keys( labels ).forEach( function ( key ) {
				if ( Object.prototype.hasOwnProperty.call( item, key ) ) {
					output.push( formatField( labels[ key ], item[ key ] ) );
				}
			} );
		} );

		if ( report.other_stored_data ) {
			output.push( '', 'Other stored shipping fields' );
			report.other_stored_data.forEach( function ( line ) {
				output.push( '', line.shipping_method || 'Shipping line' );
				( line.fields || [] ).forEach( function ( field ) {
					output.push( field.key + ': ' + field.value );
				} );
			} );
		}

		output.push(
			'',
			strings.report_privacy || 'Privacy: Customer names, email addresses, phone numbers, street addresses, and full postcodes are excluded or masked.',
			strings.report_limit || 'This report reflects values saved on the order and current product catalog values where identified. It cannot recover evidence the shipping method did not store.'
		);
		return output.join( '\n' );
	}

	function copyText( value ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( value );
		}

		return new Promise( function ( resolve, reject ) {
			var area = document.createElement( 'textarea' );
			area.value = value;
			area.setAttribute( 'readonly', 'readonly' );
			area.style.position = 'fixed';
			area.style.left = '-9999px';
			document.body.appendChild( area );
			area.select();
			var copied = document.execCommand( 'copy' );
			document.body.removeChild( area );
			copied ? resolve() : reject( new Error( 'Clipboard copy failed' ) );
		} );
	}

	function downloadFile( name, content, type ) {
		var blob = new Blob( [ content ], { type: type + ';charset=utf-8' } );
		var url = URL.createObjectURL( blob );
		var link = document.createElement( 'a' );
		link.href = url;
		link.download = name;
		link.style.display = 'none';
		document.body.appendChild( link );
		link.click();
		document.body.removeChild( link );
		window.setTimeout( function () {
			URL.revokeObjectURL( url );
		}, 1000 );
	}

	function setStatus( root, message ) {
		var status = root.querySelector( '.sefw-report-status' );
		if ( status ) {
			status.textContent = message;
		}
	}

	function initPanel( root ) {
		var copyButton = root.querySelector( '.sefw-copy-report' );
		var textButton = root.querySelector( '.sefw-download-txt' );
		var jsonButton = root.querySelector( '.sefw-download-json' );

		if ( copyButton ) {
			copyButton.addEventListener( 'click', function () {
				copyText( reportAsText( currentReport( root ) ) ).then( function () {
					setStatus( root, strings.copied || 'Report copied.' );
				} ).catch( function () {
					setStatus( root, strings.copy_failed || 'Could not copy the report. Select and copy the text manually.' );
				} );
			} );
		}

		if ( textButton ) {
			textButton.addEventListener( 'click', function () {
				var report = currentReport( root );
				downloadFile( 'shipping-evidence-order-' + ( report.order_id || 'report' ) + '.txt', reportAsText( report ), 'text/plain' );
				setStatus( root, strings.downloaded || 'Report downloaded.' );
			} );
		}

		if ( jsonButton ) {
			jsonButton.addEventListener( 'click', function () {
				var report = currentReport( root );
				downloadFile( 'shipping-evidence-order-' + ( report.order_id || 'report' ) + '.json', JSON.stringify( report, null, 2 ), 'application/json' );
				setStatus( root, strings.downloaded || 'Report downloaded.' );
			} );
		}
	}

	document.querySelectorAll( '.sefw[data-sefw-report]' ).forEach( initPanel );
} )();
