<?php
/**
 * WooCommerce settings tab for report defaults.
 *
 * @package ShippingEvidenceForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the small set of report privacy defaults.
 */
class SEFW_Settings {
	/**
	 * Register settings hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ), 50 );
		add_action( 'woocommerce_settings_tabs_shipping_evidence', array( __CLASS__, 'render' ) );
		add_action( 'woocommerce_update_options_shipping_evidence', array( __CLASS__, 'save' ) );
	}

	/**
	 * Add the tab to WooCommerce settings.
	 *
	 * @param array $tabs Existing settings tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs['shipping_evidence'] = __( 'Shipping Evidence', 'shipping-evidence-for-woocommerce' );
		return $tabs;
	}

	/**
	 * Render settings using WooCommerce's native settings fields.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		?>
		<div class="sefw-settings">
			<header class="sefw-settings-header">
				<img src="<?php echo esc_url( SEFW_URL . 'assets/icon.svg' ); ?>" alt="" width="48" height="48" />
				<div>
				<p class="sefw-eyebrow"><?php esc_html_e( 'Settings', 'shipping-evidence-for-woocommerce' ); ?></p>
					<h2><?php esc_html_e( 'Shipping Evidence', 'shipping-evidence-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Set the default privacy and report options for shipping order evidence.', 'shipping-evidence-for-woocommerce' ); ?></p>
				</div>
			</header>
		<?php
		woocommerce_admin_fields( self::fields() );
		?>
		<div class="sefw-settings-note">
			<p><?php esc_html_e( 'Customer names, email addresses, phone numbers, street addresses, and full postcodes are excluded or masked in every report. These privacy protections cannot be turned off.', 'shipping-evidence-for-woocommerce' ); ?></p>
			<p><?php esc_html_e( 'This plugin reads saved order data through WooCommerce. It does not contact shipping providers, change orders, or save report copies.', 'shipping-evidence-for-woocommerce' ); ?></p>
		</div>
		</div>
		<?php
	}

	/**
	 * Save settings through WooCommerce's settings API.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		woocommerce_update_options( self::fields() );
	}

	/**
	 * Return WooCommerce settings field definitions.
	 *
	 * @return array
	 */
	private static function fields() {
		return array(
			array(
				'title' => __( 'Report defaults', 'shipping-evidence-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Choose how much shipping metadata to include and how much of a postcode to show.', 'shipping-evidence-for-woocommerce' ),
				'id'    => 'sefw_settings_section',
			),
			array(
				'title'   => __( 'Include other stored fields by default', 'shipping-evidence-for-woocommerce' ),
				'desc'    => __( 'Adds compatible, redacted shipping-line fields beyond the normalized summary to TXT and JSON reports. You can change this on each order.', 'shipping-evidence-for-woocommerce' ),
				'id'      => 'sefw_include_other_fields',
				'default' => 'no',
				'type'    => 'checkbox',
			),
			array(
				'title'   => __( 'Postcode preview', 'shipping-evidence-for-woocommerce' ),
				'desc'    => __( 'The remaining characters are always masked. Choose "Hide" to omit even the prefix.', 'shipping-evidence-for-woocommerce' ),
				'id'      => 'sefw_postcode_preview',
				'default' => '1',
				'type'    => 'select',
				'options' => array(
					'0' => __( 'Hide postcode preview', 'shipping-evidence-for-woocommerce' ),
					'1' => __( 'Show first character', 'shipping-evidence-for-woocommerce' ),
					'2' => __( 'Show first two characters', 'shipping-evidence-for-woocommerce' ),
				),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'sefw_settings_section',
			),
		);
	}

	/**
	 * Whether expanded metadata is included in reports by default.
	 *
	 * @return bool
	 */
	public static function include_other_fields_by_default() {
		return 'yes' === get_option( 'sefw_include_other_fields', 'no' );
	}

	/**
	 * Number of postcode prefix characters to show.
	 *
	 * @return int
	 */
	public static function postcode_preview_length() {
		$value = absint( get_option( 'sefw_postcode_preview', '1' ) );
		return in_array( $value, array( 0, 1, 2 ), true ) ? $value : 1;
	}
}
