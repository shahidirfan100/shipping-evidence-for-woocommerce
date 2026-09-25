<?php
/**
 * Read-only extraction and redaction of WooCommerce order evidence.
 *
 * @package ShippingEvidenceForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the normalized evidence shown on order screens and in reports.
 */
class SEFW_Evidence {
	/**
	 * Read an order using WooCommerce CRUD objects only.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return array
	 */
	public static function from_order( $order ) {
		$private_values = self::private_order_values( $order );
		$shipping_lines = array();
		$all_other_fields = array();

		foreach ( $order->get_items( 'shipping' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Shipping ) {
				continue;
			}
			$meta = self::safe_shipping_meta( $item, $private_values );
			$recognized = self::recognized_fields( $meta );
			$shipping_lines[] = self::shipping_line( $item, $recognized, $order, $private_values );
			$all_other_fields[] = array(
				'shipping_method' => self::safe_order_text( $item->get_method_title( 'edit' ), $private_values ),
				'fields'          => self::other_fields( $meta, $recognized ),
			);
		}

		return array(
			'order_id'          => $order->get_id(),
			'order_number'      => self::safe_order_text( $order->get_order_number(), $private_values ),
			'generated_at'      => wp_date( 'c' ),
			'plugin'            => array(
				'name'    => 'Shipping Evidence for WooCommerce',
				'version' => SEFW_VERSION,
			),
			'system'            => self::system_facts(),
			'destination'       => self::destination( $order ),
			'shipping_lines'    => $shipping_lines,
			'items'             => self::items( $order, $private_values ),
			'other_stored_data' => $all_other_fields,
		);
	}

	/**
	 * Return a common field shape for status display.
	 *
	 * @param string $status Status slug.
	 * @param string $value Display value.
	 * @param string $note Optional explanation.
	 * @return array
	 */
	private static function field( $status, $value, $note = '' ) {
		return array(
			'status' => $status,
			'value'  => (string) $value,
			'note'   => (string) $note,
		);
	}

	/**
	 * Sanitize a display value and remove private values from this order.
	 *
	 * @param mixed $value Display value.
	 * @param array $private_values Private order values.
	 * @return string
	 */
	private static function safe_order_text( $value, $private_values ) {
		$value = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return self::redact_private_text( sanitize_text_field( $value ), $private_values );
	}

	/**
	 * Normalize the fields stored on one shipping order item.
	 *
	 * @param WC_Order_Item_Shipping $item Shipping order item.
	 * @param array                  $recognized Matched evidence values.
	 * @param WC_Order               $order Parent order.
	 * @param array                  $private_values Private order values.
	 * @return array
	 */
	private static function shipping_line( $item, $recognized, $order, $private_values ) {
		$taxes = $item->get_taxes();
		$breakdown = isset( $taxes['total'] ) && is_array( $taxes['total'] ) ? $taxes['total'] : array();
		$tax_fields = array();
		foreach ( $breakdown as $rate_id => $amount ) {
			$tax_fields[] = array(
				'rate_id' => sanitize_text_field( (string) $rate_id ),
				'amount'  => self::money( $amount, $order->get_currency() ),
			);
		}
		$tax_breakdown = array();
		foreach ( $tax_fields as $tax_field ) {
			$tax_breakdown[] = sprintf(
				/* translators: 1: tax rate ID, 2: amount with currency. */
				__( 'Rate %1$s: %2$s', 'shipping-evidence-for-woocommerce' ),
				$tax_field['rate_id'],
				$tax_field['amount']
			);
		}

		return array(
			'title'         => self::field_from_value( self::safe_order_text( $item->get_method_title( 'edit' ), $private_values ) ),
			'method_id'     => self::field_from_value( $item->get_method_id( 'edit' ) ),
			'instance_id'   => self::field_from_value( $item->get_instance_id( 'edit' ) ),
			'line_total'    => self::field( 'present', self::money( $item->get_total( 'edit' ), $order->get_currency() ) ),
			'tax_total'     => self::field( 'present', self::money( $item->get_total_tax( 'edit' ), $order->get_currency() ) ),
			'tax_status'    => self::field(
				'unknown',
				__( 'Not recorded on the shipping line', 'shipping-evidence-for-woocommerce' ),
				__( 'The saved line contains tax amounts, but not a taxable-status flag.', 'shipping-evidence-for-woocommerce' )
			),
			'tax_breakdown' => empty( $tax_breakdown )
				? self::field( 'not-stored', '', __( 'No per-rate tax breakdown was saved on this line.', 'shipping-evidence-for-woocommerce' ) )
				: self::field( 'present', implode( '; ', $tax_breakdown ) ),
			'carrier'       => self::matched_field( $recognized, 'carrier' ),
			'service'       => self::matched_field( $recognized, 'service' ),
			'rate_id'       => self::matched_field( $recognized, 'rate_id' ),
			'rule'          => self::matched_field( $recognized, 'rule' ),
			'package'       => self::matched_field( $recognized, 'package' ),
			'quote'         => self::matched_field( $recognized, 'quote' ),
			'shipping_class' => self::matched_field( $recognized, 'shipping_class' ),
		);
	}

	/**
	 * Show country and region names with a masked postcode preview.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private static function destination( $order ) {
		$country_code = $order->get_shipping_country( 'edit' );
		$region_code  = $order->get_shipping_state( 'edit' );
		$country_name = $country_code;
		$region_name  = $region_code;

		if ( function_exists( 'WC' ) && WC()->countries ) {
			$countries = WC()->countries->get_countries();
			$country_name = isset( $countries[ $country_code ] ) ? $countries[ $country_code ] : $country_code;
			$states = WC()->countries->get_states( $country_code );
			$region_name = isset( $states[ $region_code ] ) ? $states[ $region_code ] : $region_code;
		}

		$postcode = trim( (string) $order->get_shipping_postcode( 'edit' ) );
		$preview_length = SEFW_Settings::postcode_preview_length();
		if ( '' === $postcode ) {
			$postcode_field = self::field( 'not-stored', '', __( 'The order has no shipping postcode.', 'shipping-evidence-for-woocommerce' ) );
		} elseif ( 0 === $preview_length ) {
			$postcode_field = self::field( 'present', __( 'Preview hidden by settings', 'shipping-evidence-for-woocommerce' ) );
		} else {
			$prefix_length = min( $preview_length, max( 0, strlen( $postcode ) - 1 ) );
			$prefix = function_exists( 'mb_substr' ) ? mb_substr( $postcode, 0, $prefix_length ) : substr( $postcode, 0, $prefix_length );
			$postcode_field = self::field( 'present', $prefix . '***' );
		}

		return array(
			'country' => self::field_from_value( $country_name ),
			'region'  => self::field_from_value( $region_name, $region_code ? $region_code : '' ),
			'postcode_preview' => $postcode_field,
		);
	}

	/**
	 * Build an order-time item summary and clearly mark catalog-derived values.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private static function items( $order, $private_values ) {
		$rows = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$product = $item->get_product();
			$variation = self::variation_summary( $item, $private_values );
			$catalog_note = __( 'Current product catalog value; WooCommerce does not keep an order-time snapshot for this field.', 'shipping-evidence-for-woocommerce' );

			if ( ! $product ) {
				$sku = self::field( 'unknown', '', __( 'The product record is no longer available.', 'shipping-evidence-for-woocommerce' ) );
				$weight = self::field( 'unknown', '', __( 'The product record is no longer available.', 'shipping-evidence-for-woocommerce' ) );
				$dimensions = self::field( 'unknown', '', __( 'The product record is no longer available.', 'shipping-evidence-for-woocommerce' ) );
				$shipping_class = self::field( 'unknown', '', __( 'The product record is no longer available.', 'shipping-evidence-for-woocommerce' ) );
			} else {
				$sku = self::field_from_value( self::safe_order_text( $product->get_sku( 'edit' ), $private_values ), '', $catalog_note );
				$weight = self::product_measure( $product->get_weight( 'edit' ), get_option( 'woocommerce_weight_unit' ), $catalog_note );
				$dimensions = self::dimensions( $product, $catalog_note );
				$class_name = self::safe_order_text( $product->get_shipping_class(), $private_values );
				$shipping_class = self::field( 'present', $class_name ? $class_name : __( 'No shipping class assigned', 'shipping-evidence-for-woocommerce' ), $catalog_note );
			}

			$rows[] = array(
				'name'           => self::field_from_value( self::safe_order_text( $item->get_name( 'edit' ), $private_values ) ),
				'sku'            => $sku,
				'variation'      => $variation,
				'quantity'       => self::field( 'present', (string) $item->get_quantity( 'edit' ) ),
				'weight'         => $weight,
				'dimensions'     => $dimensions,
				'shipping_class' => $shipping_class,
			);
		}
		return $rows;
	}

	/**
	 * Read variation attributes saved on the order item.
	 *
	 * @param WC_Order_Item_Product $item Order line item.
	 * @return array
	 */
	private static function variation_summary( $item, $private_values ) {
		$variation_id = $item->get_variation_id();
		if ( ! $variation_id ) {
			return self::field( 'present', __( 'Simple product', 'shipping-evidence-for-woocommerce' ) );
		}

		$attributes = array();
		foreach ( $item->get_meta_data() as $meta ) {
			$key = isset( $meta->key ) ? html_entity_decode( (string) $meta->key, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
			if ( self::sensitive_key( $key ) ) {
				continue;
			}
			if ( 0 !== strpos( $key, 'attribute_' ) && 0 !== strpos( $key, 'pa_' ) ) {
				continue;
			}
			$value = self::redact_private_text( self::safe_value( isset( $meta->value ) ? $meta->value : '' ), $private_values );
			$value = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email redacted]', $value );
			if ( '' !== $value ) {
				$attributes[] = sanitize_text_field( str_replace( array( 'attribute_pa_', 'attribute_' ), '', $key ) ) . ': ' . $value;
			}
		}
		/* translators: %1$d: product variation ID. */
		$value = sprintf( __( 'Variation #%1$d', 'shipping-evidence-for-woocommerce' ), absint( $variation_id ) );
		if ( $attributes ) {
			$value .= ' (' . implode( '; ', $attributes ) . ')';
		}
		return self::field( 'present', $value );
	}

	/**
	 * Format a product measurement from its current catalog value.
	 *
	 * @param string $value Measurement.
	 * @param string $unit Unit label.
	 * @param string $note Provenance note.
	 * @return array
	 */
	private static function product_measure( $value, $unit, $note ) {
		if ( '' === (string) $value ) {
			return self::field( 'not-stored', '', __( 'No value is saved on the current product record.', 'shipping-evidence-for-woocommerce' ) );
		}
		return self::field( 'present', trim( sanitize_text_field( (string) $value ) . ' ' . sanitize_text_field( (string) $unit ) ), $note );
	}

	/**
	 * Format product dimensions from the current catalog record.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $note Provenance note.
	 * @return array
	 */
	private static function dimensions( $product, $note ) {
		$values = array(
			$product->get_length( 'edit' ),
			$product->get_width( 'edit' ),
			$product->get_height( 'edit' ),
		);
		if ( in_array( '', $values, true ) ) {
			return self::field( 'not-stored', '', __( 'One or more dimensions are not saved on the current product record.', 'shipping-evidence-for-woocommerce' ) );
		}
		$unit = sanitize_text_field( (string) get_option( 'woocommerce_dimension_unit' ) );
		return self::field( 'present', implode( ' × ', array_map( 'sanitize_text_field', $values ) ) . ( $unit ? ' ' . $unit : '' ), $note );
	}

	/**
	 * Identify values with conservative key patterns; never infer values from titles.
	 *
	 * @param array $meta Safe metadata keyed by original key.
	 * @return array
	 */
	private static function recognized_fields( $meta ) {
		$patterns = array(
			'carrier' => '/carrier|shipping[_\s-]?(?:partner|provider)|provider[_\s-]?(?:name|title|code|id)/i',
			'service' => '/service|service[_\s-]?level/i',
			'rate_id' => '/(?:^|[_\s-])rate(?:[_\s-]?id|[_\s-]?key)?$/i',
			'rule'    => '/rule|table[_\s-]?rate|condition/i',
			'package' => '/package|parcel/i',
			'quote'   => '/quote|request[_\s-]?id/i',
			'shipping_class' => '/shipping[_\s-]?class/i',
		);
		$matches = array_fill_keys( array_keys( $patterns ), array() );
		foreach ( $meta as $key => $value ) {
			foreach ( $patterns as $field => $pattern ) {
				if ( preg_match( $pattern, (string) $key ) ) {
					$matches[ $field ][ $key ] = $value;
				}
			}
		}
		return $matches;
	}

	/**
	 * Return a recognized field while retaining ambiguity as Unknown.
	 *
	 * @param array  $recognized Matched fields.
	 * @param string $key Field key.
	 * @return array
	 */
	private static function matched_field( $recognized, $key ) {
		$matches = isset( $recognized[ $key ] ) ? $recognized[ $key ] : array();
		if ( empty( $matches ) ) {
			return self::field( 'not-stored', '', __( 'No matching value was saved on this shipping line.', 'shipping-evidence-for-woocommerce' ) );
		}
		if ( 1 < count( $matches ) ) {
			return self::field( 'unknown', '', __( 'More than one stored field matches this category.', 'shipping-evidence-for-woocommerce' ) );
		}
		$value = reset( $matches );
		if ( '' === (string) $value ) {
			return self::field( 'not-stored', '', __( 'A matching field exists, but its value is empty.', 'shipping-evidence-for-woocommerce' ) );
		}
		return self::field( 'present', (string) $value );
	}

	/**
	 * Keep unrecognized, non-sensitive shipping metadata for the disclosure.
	 *
	 * @param array $meta Safe metadata.
	 * @param array $recognized Recognized metadata.
	 * @return array
	 */
	private static function other_fields( $meta, $recognized ) {
		$recognized_keys = array();
		foreach ( $recognized as $group ) {
			$recognized_keys = array_merge( $recognized_keys, array_keys( $group ) );
		}
		$rows = array();
		foreach ( $meta as $key => $value ) {
			if ( in_array( $key, $recognized_keys, true ) ) {
				continue;
			}
			$rows[] = array(
				'key'   => self::humanize_key( $key ),
				'value' => $value,
			);
			if ( 30 <= count( $rows ) ) {
				break;
			}
		}
		return $rows;
	}

	/**
	 * Remove core fields, sensitive metadata, and order-specific private values.
	 *
	 * @param WC_Order_Item_Shipping $item Shipping line.
	 * @param array                  $private_values Private order values.
	 * @return array
	 */
	private static function safe_shipping_meta( $item, $private_values ) {
		$core_keys = array( 'method_id', 'instance_id', 'cost', 'total_tax', 'taxes' );
		$meta = array();
		foreach ( $item->get_meta_data() as $entry ) {
			$key = isset( $entry->key ) ? html_entity_decode( (string) $entry->key, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
			if ( '' === $key || in_array( $key, $core_keys, true ) || self::sensitive_key( $key ) ) {
				continue;
			}
			$value = self::safe_value( isset( $entry->value ) ? $entry->value : '' );
			$value = self::redact_private_text( $value, $private_values );
			$value = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email redacted]', $value );
			if ( strlen( $value ) > 500 ) {
				$value = substr( $value, 0, 497 ) . '...';
			}
			$meta[ $key ] = $value;
			if ( 60 <= count( $meta ) ) {
				break;
			}
		}
		return $meta;
	}

	/**
	 * Determine whether a key can hold personal or secret data.
	 *
	 * @param string $key Metadata key.
	 * @return bool
	 */
	private static function sensitive_key( $key ) {
		return (bool) preg_match( '/(?:billing|customer|first[_\s-]?name|last[_\s-]?name|email|phone|telephone|mobile|street|address|postcode|post[_\s-]?code|zip(?:code)?|credential|password|secret|token|authorization|signature|api[_\s-]?key|access[_\s-]?key|private[_\s-]?key|client[_\s-]?(?:secret|id)|consumer[_\s-]?key|account[_\s-]?(?:number|id)|payment[_\s-]?(?:data|token|key|credential)|card[_\s-]?(?:number|token|security[_\s-]?code)|(?:^|[_\s-])(?:cvv|cvc|iban|bearer)(?:$|[_\s-]))/i', $key );
	}

	/**
	 * Values from the order that must never be reproduced in metadata.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private static function private_order_values( $order ) {
		$values = array(
			$order->get_billing_first_name( 'edit' ),
			$order->get_billing_last_name( 'edit' ),
			$order->get_billing_email( 'edit' ),
			$order->get_billing_phone( 'edit' ),
			$order->get_billing_company( 'edit' ),
			$order->get_shipping_company( 'edit' ),
			$order->get_billing_address_1( 'edit' ),
			$order->get_billing_address_2( 'edit' ),
			$order->get_shipping_first_name( 'edit' ),
			$order->get_shipping_last_name( 'edit' ),
			$order->get_shipping_address_1( 'edit' ),
			$order->get_shipping_address_2( 'edit' ),
			$order->get_billing_postcode( 'edit' ),
			$order->get_shipping_postcode( 'edit' ),
		);
		$phone_digits = preg_replace( '/\D+/', '', (string) $order->get_billing_phone( 'edit' ) );
		if ( 7 <= strlen( $phone_digits ) ) {
			$values[] = $phone_digits;
			if ( 10 < strlen( $phone_digits ) ) {
				$values[] = substr( $phone_digits, -10 );
			}
			if ( 7 < strlen( $phone_digits ) ) {
				$values[] = substr( $phone_digits, -7 );
			}
		}
		foreach ( array( $order->get_billing_postcode( 'edit' ), $order->get_shipping_postcode( 'edit' ) ) as $postcode ) {
			$compact_postcode = preg_replace( '/[^A-Z0-9]/i', '', strtoupper( trim( (string) $postcode ) ) );
			if ( 4 <= strlen( $compact_postcode ) ) {
				$values[] = $compact_postcode;
			}
		}
		$values = array_unique( array_map( 'trim', array_map( 'strval', $values ) ) );
		return array_values( array_filter( $values, array( __CLASS__, 'private_needle_is_useful' ) ) );
	}

	/**
	 * Keep exact short private values available for full-value redaction.
	 *
	 * @param string $value Candidate string.
	 * @return bool
	 */
	private static function private_needle_is_useful( $value ) {
		return '' !== $value;
	}

	/**
	 * Replace order PII found verbatim inside provider metadata.
	 *
	 * @param string $value Metadata value.
	 * @param array  $private_values Private order values.
	 * @return string
	 */
	private static function redact_private_text( $value, $private_values ) {
		$value = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email redacted]', $value );
		foreach ( $private_values as $private_value ) {
			if ( ctype_digit( $private_value ) && 7 <= strlen( $private_value ) ) {
				$phone_pattern = '/(?<!\d)' . implode( '[^\d]*', str_split( $private_value ) ) . '(?!\d)/';
				$value = preg_replace( $phone_pattern, '[phone redacted]', $value );
				continue;
			}
			if ( ctype_digit( $private_value ) && 4 <= strlen( $private_value ) ) {
				$postcode_pattern = '/(?<!\d)' . implode( '[^\d]*', str_split( $private_value ) ) . '(?:[\s-]*\d{3,4})?(?!\d)/';
				$value = preg_replace( $postcode_pattern, '[postcode redacted]', $value );
				continue;
			}
			if ( preg_match( '/^(?=.*[A-Z])(?=.*\d)[A-Z0-9]{4,12}$/i', $private_value ) ) {
				$postcode_pattern = '/(?<![A-Z0-9])' . implode( '[\s-]*', str_split( $private_value ) ) . '(?![A-Z0-9])/i';
				$value = preg_replace( $postcode_pattern, '[postcode redacted]', $value );
				continue;
			}
			if ( 4 > strlen( $private_value ) ) {
				if ( 0 === strcasecmp( trim( $value ), $private_value ) ) {
					$value = '[redacted]';
				}
				continue;
			}
			$value = str_ireplace( $private_value, '[redacted]', $value );
		}
		$value = preg_replace(
			'/(["\']?(?:api[_\s-]?key|access[_\s-]?token|client[_\s-]?(?:secret|id)|consumer[_\s-]?key|password|authorization|auth[_\s-]?token|signature|email|phone|address|postcode|post[_\s-]?code|zip(?:code)?)["\']?\s*[:=]\s*["\']?)[^"\',;}\s]+/i',
			'$1[redacted]',
			$value
		);
		$value = preg_replace( '/\bBearer\s+[A-Za-z0-9._~+\/-]+=*/i', 'Bearer [redacted]', $value );
		$value = preg_replace( '/\b(?:sk|rk)_live_[A-Za-z0-9]{8,}\b/i', '[payment credential redacted]', $value );
		$value = preg_replace( '/\bAKIA[0-9A-Z]{16}\b/', '[credential redacted]', $value );
		return $value;
	}

	/**
	 * Convert scalar or nested metadata to a bounded plain-text value.
	 *
	 * @param mixed $value Raw meta value.
	 * @param int   $depth Nesting depth.
	 * @return string
	 */
	private static function safe_value( $value, $depth = 0 ) {
		if ( $depth > 3 ) {
			return __( '[Nested value omitted]', 'shipping-evidence-for-woocommerce' );
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( is_scalar( $value ) || null === $value ) {
			return sanitize_text_field( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
		if ( is_array( $value ) ) {
			$parts = array();
			$count = 0;
			foreach ( $value as $key => $nested ) {
				$key = html_entity_decode( (string) $key, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( self::sensitive_key( $key ) ) {
					continue;
				}
				$parts[] = sanitize_text_field( (string) $key ) . ': ' . self::safe_value( $nested, $depth + 1 );
				$count++;
				if ( 20 <= $count ) {
					$parts[] = __( '[Additional values omitted]', 'shipping-evidence-for-woocommerce' );
					break;
				}
			}
			return implode( '; ', $parts );
		}
		return __( '[Unsupported value omitted]', 'shipping-evidence-for-woocommerce' );
	}

	/**
	 * Make an admin-facing field name from a metadata key.
	 *
	 * @param string $key Metadata key.
	 * @return string
	 */
	private static function humanize_key( $key ) {
		$key = preg_replace( '/^_+/', '', (string) $key );
		$key = preg_replace( '/([a-z])([A-Z])/', '$1 $2', $key );
		$key = str_replace( array( '_', '-', '.' ), ' ', $key );
		return ucwords( sanitize_text_field( $key ) );
	}

	/**
	 * Get selected non-personal system facts for support reports.
	 *
	 * @return array
	 */
	private static function system_facts() {
		$storage = __( 'Unknown', 'shipping-evidence-for-woocommerce' );
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			$storage = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'HPOS' : 'WordPress posts';
		}
		return array(
			'wordpress'    => get_bloginfo( 'version' ),
			'woocommerce'  => defined( 'WC_VERSION' ) ? WC_VERSION : __( 'Unknown', 'shipping-evidence-for-woocommerce' ),
			'php'          => PHP_VERSION,
			'order_storage' => $storage,
		);
	}

	/**
	 * Format a field value with a stored/raw code where useful.
	 *
	 * @param mixed  $value Display value.
	 * @param string $code Optional stored code.
	 * @param string $note Optional note.
	 * @return array
	 */
	private static function field_from_value( $value, $code = '', $note = '' ) {
		if ( '' === (string) $value ) {
			return self::field( 'not-stored', '', __( 'No value was saved.', 'shipping-evidence-for-woocommerce' ) );
		}
		if ( '' !== $code && $code !== $value ) {
			$value = $code . ' — ' . $value;
		}
		return self::field( 'present', sanitize_text_field( (string) $value ), $note );
	}

	/**
	 * Format an order amount with the order currency code.
	 *
	 * @param mixed $amount Amount.
	 * @param string $currency Currency code.
	 * @return string
	 */
	private static function money( $amount, $currency ) {
		return wc_format_decimal( $amount, wc_get_price_decimals() ) . ' ' . sanitize_text_field( (string) $currency );
	}
}
