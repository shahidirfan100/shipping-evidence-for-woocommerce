<?php
/**
 * Plugin Name:       Shipping Evidence for WooCommerce
 * Description:       Review the shipping evidence stored with a WooCommerce order and share a privacy-safe report.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.1.2
 * Author:            Shahid Irfan
 * Author URI:        https://profiles.wordpress.org/shahidirfan100/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       shipping-evidence-for-woocommerce
 * Domain Path:       /languages
 *
 * @package ShippingEvidenceForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'SEFW_VERSION', '1.0.0' );
define( 'SEFW_FILE', __FILE__ );
define( 'SEFW_PATH', plugin_dir_path( __FILE__ ) );
define( 'SEFW_URL', plugin_dir_url( __FILE__ ) );

require_once SEFW_PATH . 'includes/class-sefw-evidence.php';
require_once SEFW_PATH . 'includes/class-sefw-settings.php';
require_once SEFW_PATH . 'includes/class-sefw-admin.php';

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SEFW_FILE, true );
		}
	}
);

/**
 * Start the plugin after WooCommerce has loaded.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', 'sefw_render_woocommerce_notice' );
			return;
		}

		SEFW_Settings::init();
		SEFW_Admin::init();
	},
	20
);

/**
 * Show a dependency notice when WooCommerce is inactive.
 */
function sefw_render_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-warning">
		<p><?php esc_html_e( 'Shipping Evidence for WooCommerce needs WooCommerce to be active before it can read order shipping data.', 'shipping-evidence-for-woocommerce' ); ?></p>
	</div>
	<?php
}

/**
 * Add a settings shortcut to the plugin row.
 *
 * @param array $links Plugin action links.
 * @return array
 */
function sefw_plugin_action_links( $links ) {
	$settings_link = sprintf(
		'<a href="%1$s">%2$s</a>',
		esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping_evidence' ) ),
		esc_html__( 'Settings', 'shipping-evidence-for-woocommerce' )
	);
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( SEFW_FILE ), 'sefw_plugin_action_links' );
