<?php
/**
 * Order editor and asset integration.
 *
 * @package ShippingEvidenceForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the read-only evidence panel to classic and HPOS order editors.
 */
class SEFW_Admin {
	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes_shop_order', array( __CLASS__, 'register_classic_box' ), 10, 2 );
		$hpos_screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'woocommerce_page_wc-orders';
		add_action( 'add_meta_boxes_' . $hpos_screen, array( __CLASS__, 'register_hpos_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Register the classic order screen panel.
	 *
	 * @return void
	 */
	public static function register_classic_box() {
		add_meta_box(
			'sefw-shipping-evidence',
			__( 'Shipping Evidence', 'shipping-evidence-for-woocommerce' ),
			array( __CLASS__, 'render_box' ),
			'shop_order',
			'normal',
			'high'
		);
	}

	/**
	 * Register the HPOS order screen panel.
	 *
	 * @return void
	 */
	public static function register_hpos_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'woocommerce_page_wc-orders';
		add_meta_box(
			'sefw-shipping-evidence',
			__( 'Shipping Evidence', 'shipping-evidence-for-woocommerce' ),
			array( __CLASS__, 'render_box' ),
			$screen,
			'normal',
			'high'
		);
	}

	/**
	 * Load styles and scripts only where the panel or settings are shown.
	 *
	 * @param string $hook_suffix Admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = $screen ? $screen->id : '';
		$is_order_screen = in_array( $screen_id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The tab only routes assets for a read-only settings view.
		$settings_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable
		$is_settings_screen = 'woocommerce_page_wc-settings' === $screen_id && 'shipping_evidence' === $settings_tab;

		if ( ! $is_order_screen && ! $is_settings_screen ) {
			return;
		}

		wp_enqueue_style( 'sefw-admin', SEFW_URL . 'assets/admin.css', array(), SEFW_VERSION );
		if ( ! $is_order_screen ) {
			return;
		}

		wp_enqueue_script( 'sefw-admin', SEFW_URL . 'assets/admin.js', array(), SEFW_VERSION, true );
		wp_localize_script(
			'sefw-admin',
			'SEFWStrings',
			array(
				'copied'        => __( 'Report copied.', 'shipping-evidence-for-woocommerce' ),
				'copy_failed'   => __( 'Could not copy the report. Select and copy the text manually.', 'shipping-evidence-for-woocommerce' ),
				'downloaded'    => __( 'Report downloaded.', 'shipping-evidence-for-woocommerce' ),
				'json_filename' => __( 'shipping-evidence-order', 'shipping-evidence-for-woocommerce' ),
				'no_shipping'   => __( 'No shipping lines are saved on this order.', 'shipping-evidence-for-woocommerce' ),
				'statuses'      => array(
					'present'    => __( 'Present', 'shipping-evidence-for-woocommerce' ),
					'not-stored' => __( 'Not stored', 'shipping-evidence-for-woocommerce' ),
					'unknown'    => __( 'Unknown', 'shipping-evidence-for-woocommerce' ),
				),
				'labels'        => array(
					'title'         => __( 'Method title', 'shipping-evidence-for-woocommerce' ),
					'method_id'     => __( 'Method ID', 'shipping-evidence-for-woocommerce' ),
					'instance_id'   => __( 'Instance ID', 'shipping-evidence-for-woocommerce' ),
					'line_total'    => __( 'Shipping total', 'shipping-evidence-for-woocommerce' ),
					'tax_total'     => __( 'Tax charged', 'shipping-evidence-for-woocommerce' ),
					'tax_status'    => __( 'Tax status', 'shipping-evidence-for-woocommerce' ),
					'tax_breakdown' => __( 'Tax breakdown', 'shipping-evidence-for-woocommerce' ),
					'carrier'       => __( 'Carrier', 'shipping-evidence-for-woocommerce' ),
					'service'       => __( 'Service', 'shipping-evidence-for-woocommerce' ),
					'rate_id'       => __( 'Rate ID', 'shipping-evidence-for-woocommerce' ),
					'rule'          => __( 'Rule', 'shipping-evidence-for-woocommerce' ),
					'package'       => __( 'Package', 'shipping-evidence-for-woocommerce' ),
					'quote'          => __( 'Quote or request ID', 'shipping-evidence-for-woocommerce' ),
					'shipping_class' => __( 'Shipping class', 'shipping-evidence-for-woocommerce' ),
					'country'        => __( 'Country', 'shipping-evidence-for-woocommerce' ),
					'region'         => __( 'Region', 'shipping-evidence-for-woocommerce' ),
					'postcode_preview' => __( 'Postcode preview', 'shipping-evidence-for-woocommerce' ),
					'name'           => __( 'Product', 'shipping-evidence-for-woocommerce' ),
					'sku'            => __( 'SKU', 'shipping-evidence-for-woocommerce' ),
					'variation'      => __( 'Variation', 'shipping-evidence-for-woocommerce' ),
					'quantity'       => __( 'Quantity', 'shipping-evidence-for-woocommerce' ),
					'weight'         => __( 'Weight', 'shipping-evidence-for-woocommerce' ),
					'dimensions'     => __( 'Dimensions', 'shipping-evidence-for-woocommerce' ),
				),
				'system_labels' => array(
					'wordpress'    => __( 'WordPress', 'shipping-evidence-for-woocommerce' ),
					'woocommerce'  => __( 'WooCommerce', 'shipping-evidence-for-woocommerce' ),
					'php'          => __( 'PHP', 'shipping-evidence-for-woocommerce' ),
					'order_storage' => __( 'Order storage', 'shipping-evidence-for-woocommerce' ),
				),
				'plugin_label'   => __( 'Shipping Evidence plugin', 'shipping-evidence-for-woocommerce' ),
				'report_privacy' => __( 'Privacy: Customer names, email addresses, phone numbers, street addresses, and full postcodes are excluded or masked.', 'shipping-evidence-for-woocommerce' ),
				'report_limit'   => __( 'This report reflects values saved on the order and current product catalog values where identified. It cannot recover evidence the shipping method did not store.', 'shipping-evidence-for-woocommerce' ),
			)
		);
	}

	/**
	 * Render the evidence panel.
	 *
	 * @param mixed $post_or_order A post object in legacy mode or a WC_Order in HPOS mode.
	 * @return void
	 */
	public static function render_box( $post_or_order ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		$order = $post_or_order instanceof WC_Order
			? $post_or_order
			: ( $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : false );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$evidence = SEFW_Evidence::from_order( $order );
		$payload = wp_json_encode( $evidence, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT );
		if ( ! is_string( $payload ) ) {
			$payload = '{}';
		}
		?>
		<div class="sefw" data-sefw-report="<?php echo esc_attr( $payload ); ?>">
			<div class="sefw-header">
				<div class="sefw-brand">
					<img class="sefw-brand-mark" src="<?php echo esc_url( SEFW_URL . 'assets/icon.svg' ); ?>" alt="" width="36" height="36" />
					<div>
						<p class="sefw-eyebrow"><?php esc_html_e( 'Order record', 'shipping-evidence-for-woocommerce' ); ?></p>
						<?php /* translators: %s: order number. */ ?>
						<h2><?php printf( esc_html__( 'Order #%s', 'shipping-evidence-for-woocommerce' ), esc_html( $order->get_order_number() ) ); ?></h2>
					</div>
				</div>
				<p class="sefw-intro"><?php esc_html_e( 'What WooCommerce saved about this order’s shipping charge.', 'shipping-evidence-for-woocommerce' ); ?></p>
			</div>

			<div class="sefw-privacy-note" role="note">
				<span class="sefw-note-icon" aria-hidden="true">i</span>
				<p><?php esc_html_e( 'Reports omit customer names, email, phone, and street address. Postcodes stay masked.', 'shipping-evidence-for-woocommerce' ); ?></p>
			</div>

			<?php if ( empty( $evidence['shipping_lines'] ) ) : ?>
				<div class="sefw-empty" role="status">
					<h3><?php esc_html_e( 'No shipping line was saved', 'shipping-evidence-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'This order has no WooCommerce shipping line to inspect. Check the order items and the shipping method’s own support tools if you expected a rate here.', 'shipping-evidence-for-woocommerce' ); ?></p>
				</div>
			<?php else : ?>
				<?php foreach ( $evidence['shipping_lines'] as $index => $line ) : ?>
					<section class="sefw-section" aria-labelledby="sefw-shipping-heading-<?php echo esc_attr( (string) $index ); ?>">
						<div class="sefw-section-heading">
							<div>
								<?php /* translators: %d: shipping line number. */ ?>
								<p class="sefw-eyebrow"><?php printf( esc_html__( 'Shipping line %d', 'shipping-evidence-for-woocommerce' ), esc_html( (string) ( $index + 1 ) ) ); ?></p>
								<h3 id="sefw-shipping-heading-<?php echo esc_attr( (string) $index ); ?>"><?php echo esc_html( '' !== $line['title']['value'] ? $line['title']['value'] : __( 'Shipping method', 'shipping-evidence-for-woocommerce' ) ); ?></h3>
							</div>
							<span class="sefw-amount"><?php echo esc_html( $line['line_total']['value'] ); ?></span>
						</div>
						<?php
						self::render_fields(
							$line,
							array(
								'method_id'     => __( 'Method ID', 'shipping-evidence-for-woocommerce' ),
								'instance_id'   => __( 'Instance ID', 'shipping-evidence-for-woocommerce' ),
								'carrier'       => __( 'Carrier', 'shipping-evidence-for-woocommerce' ),
								'service'       => __( 'Service', 'shipping-evidence-for-woocommerce' ),
								'rate_id'       => __( 'Rate ID', 'shipping-evidence-for-woocommerce' ),
								'rule'          => __( 'Rule', 'shipping-evidence-for-woocommerce' ),
								'package'       => __( 'Package', 'shipping-evidence-for-woocommerce' ),
								'quote'         => __( 'Quote or request ID', 'shipping-evidence-for-woocommerce' ),
								'shipping_class' => __( 'Shipping class', 'shipping-evidence-for-woocommerce' ),
								'tax_status'    => __( 'Tax status', 'shipping-evidence-for-woocommerce' ),
								'tax_total'     => __( 'Tax charged', 'shipping-evidence-for-woocommerce' ),
								'tax_breakdown' => __( 'Tax breakdown', 'shipping-evidence-for-woocommerce' ),
							)
						);
						?>
					</section>
				<?php endforeach; ?>

				<section class="sefw-section" aria-labelledby="sefw-destination-heading">
					<div class="sefw-section-heading">
						<div>
						<p class="sefw-eyebrow"><?php esc_html_e( 'Delivery destination', 'shipping-evidence-for-woocommerce' ); ?></p>
						<h3 id="sefw-destination-heading"><?php esc_html_e( 'Destination saved on the order', 'shipping-evidence-for-woocommerce' ); ?></h3>
						</div>
					</div>
					<?php
					self::render_fields(
						$evidence['destination'],
						array(
							'country'          => __( 'Country', 'shipping-evidence-for-woocommerce' ),
							'region'           => __( 'Region', 'shipping-evidence-for-woocommerce' ),
							'postcode_preview' => __( 'Postcode preview', 'shipping-evidence-for-woocommerce' ),
						)
					);
					?>
				</section>

				<section class="sefw-section" aria-labelledby="sefw-items-heading">
					<div class="sefw-section-heading">
						<div>
						<p class="sefw-eyebrow"><?php esc_html_e( 'Package contents', 'shipping-evidence-for-woocommerce' ); ?></p>
						<h3 id="sefw-items-heading"><?php esc_html_e( 'Products on the order', 'shipping-evidence-for-woocommerce' ); ?></h3>
					</div>
					</div>
					<?php if ( empty( $evidence['items'] ) ) : ?>
						<p class="sefw-muted"><?php esc_html_e( 'No product line items were saved.', 'shipping-evidence-for-woocommerce' ); ?></p>
					<?php else : ?>
						<?php foreach ( $evidence['items'] as $item_index => $item ) : ?>
							<div class="sefw-item">
								<h4><?php echo esc_html( $item['name']['value'] ); ?></h4>
								<?php
								self::render_fields(
									$item,
									array(
										'sku'            => __( 'SKU', 'shipping-evidence-for-woocommerce' ),
										'variation'      => __( 'Variation', 'shipping-evidence-for-woocommerce' ),
										'quantity'       => __( 'Quantity', 'shipping-evidence-for-woocommerce' ),
										'weight'         => __( 'Weight', 'shipping-evidence-for-woocommerce' ),
										'dimensions'     => __( 'Dimensions', 'shipping-evidence-for-woocommerce' ),
										'shipping_class' => __( 'Shipping class', 'shipping-evidence-for-woocommerce' ),
									)
								);
								?>
							</div>
						<?php endforeach; ?>
						<p class="sefw-source-note"><?php esc_html_e( 'Product name, variation, and quantity come from the order line. SKU, weight, dimensions, and shipping class use current product catalog values when the product is still available.', 'shipping-evidence-for-woocommerce' ); ?></p>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<details class="sefw-details">
				<summary><?php esc_html_e( 'Other stored shipping fields', 'shipping-evidence-for-woocommerce' ); ?></summary>
				<p class="sefw-muted"><?php esc_html_e( 'Unrecognized, non-sensitive values saved on shipping lines. Values are sanitized, truncated, and checked against personal details on this order.', 'shipping-evidence-for-woocommerce' ); ?></p>
				<?php
				$has_other_fields = false;
				foreach ( $evidence['other_stored_data'] as $other_line ) {
					if ( ! empty( $other_line['fields'] ) ) {
						$has_other_fields = true;
						?>
						<div class="sefw-other-line">
							<h4><?php echo esc_html( $other_line['shipping_method'] ); ?></h4>
							<?php foreach ( $other_line['fields'] as $field ) : ?>
								<div class="sefw-field-row">
									<span class="sefw-field-label"><?php echo esc_html( $field['key'] ); ?></span>
									<span class="sefw-field-value"><?php echo esc_html( $field['value'] ); ?></span>
									<span class="sefw-status sefw-status-present"><?php esc_html_e( 'Present', 'shipping-evidence-for-woocommerce' ); ?></span>
								</div>
							<?php endforeach; ?>
						</div>
						<?php
					}
				}
				if ( ! $has_other_fields ) :
					?>
					<p class="sefw-muted"><?php esc_html_e( 'No other compatible fields were found on the shipping lines.', 'shipping-evidence-for-woocommerce' ); ?></p>
				<?php endif; ?>
			</details>

			<div class="sefw-report-tools">
				<label class="sefw-report-option">
					<input type="checkbox" class="sefw-include-other" <?php checked( SEFW_Settings::include_other_fields_by_default() ); ?> />
					<span><?php esc_html_e( 'Include other stored fields in reports', 'shipping-evidence-for-woocommerce' ); ?></span>
				</label>
				<div class="sefw-report-actions">
					<button type="button" class="button button-primary sefw-copy-report"><?php esc_html_e( 'Copy report', 'shipping-evidence-for-woocommerce' ); ?></button>
					<button type="button" class="button sefw-download-txt"><?php esc_html_e( 'Download TXT', 'shipping-evidence-for-woocommerce' ); ?></button>
					<button type="button" class="button sefw-download-json"><?php esc_html_e( 'Download JSON', 'shipping-evidence-for-woocommerce' ); ?></button>
				</div>
				<p class="sefw-report-status" aria-live="polite" role="status"></p>
			</div>
			<p class="sefw-footer-note"><?php esc_html_e( 'This report shows what the order saved. It cannot recover a shipping rule or carrier response that the shipping method did not store.', 'shipping-evidence-for-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render a compact label/value/status grid.
	 *
	 * @param array $fields Evidence fields.
	 * @param array $labels Human-facing labels by key.
	 * @return void
	 */
	private static function render_fields( $fields, $labels ) {
		foreach ( $labels as $key => $label ) {
			if ( ! isset( $fields[ $key ] ) || ! is_array( $fields[ $key ] ) ) {
				continue;
			}
			$field = $fields[ $key ];
			$status = isset( $field['status'] ) ? $field['status'] : 'unknown';
			$status_label = self::status_label( $status );
			$value = isset( $field['value'] ) && '' !== (string) $field['value'] ? $field['value'] : '—';
			?>
			<div class="sefw-field-row">
				<span class="sefw-field-label"><?php echo esc_html( $label ); ?></span>
				<span class="sefw-field-value"><?php echo esc_html( $value ); ?></span>
				<span class="sefw-status sefw-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_label ); ?></span>
				<?php if ( ! empty( $field['note'] ) ) : ?>
					<span class="sefw-field-note"><?php echo esc_html( $field['note'] ); ?></span>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	/**
	 * Return a translatable label for evidence status slugs.
	 *
	 * @param string $status Evidence status.
	 * @return string
	 */
	private static function status_label( $status ) {
		$labels = array(
			'present'    => __( 'Present', 'shipping-evidence-for-woocommerce' ),
			'not-stored' => __( 'Not stored', 'shipping-evidence-for-woocommerce' ),
			'unknown'    => __( 'Unknown', 'shipping-evidence-for-woocommerce' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $labels['unknown'];
	}
}
