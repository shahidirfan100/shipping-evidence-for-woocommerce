<?php
/**
 * Remove the plugin's report preferences.
 *
 * @package ShippingEvidenceForWooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'sefw_include_other_fields' );
delete_option( 'sefw_postcode_preview' );
