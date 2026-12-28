<?php
// Run only with wp eval-file on the disposable CI site.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}
$expected_hpos = getenv( 'WC_STORAGE' ) === 'hpos';
if ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() !== $expected_hpos ) {
	throw new RuntimeException( 'Unexpected WooCommerce order storage' );
}
$order = wc_create_order();
if ( is_wp_error( $order ) ) {
	throw new RuntimeException( $order->get_error_message() );
}
$address = array( 'first_name' => 'SyntheticGiven', 'last_name' => 'SyntheticFamily', 'address_1' => '927 Fictional Street', 'city' => 'Portland', 'state' => 'OR', 'postcode' => '97299', 'country' => 'US' );
$order->set_address( $address, 'shipping' );
$order->set_address( $address + array( 'email' => 'fictional@example.test', 'phone' => '5035550109' ), 'billing' );
foreach ( array( 'Fixture flat rate' => 8, 'Fixture split shipment' => 4 ) as $name => $amount ) {
	$line = new WC_Order_Item_Shipping();
	$line->set_method_title( $name );
	$line->set_method_id( 'flat_rate' );
	$line->set_instance_id( 1 );
	$line->set_total( $amount );
	$line->add_meta_data( 'carrier', 'Fixture carrier' );
	$line->add_meta_data( 'support_reference', 'Example reference' );
	$line->add_meta_data( 'customer_email', 'fictional@example.test' );
	$order->add_item( $line );
}
$order->calculate_totals();
$order->save();
$before = wc_get_order( $order->get_id() )->get_data();
$report = SEFW_Evidence::from_order( $order );
if ( count( $report['shipping_lines'] ) !== 2 || $before != wc_get_order( $order->get_id() )->get_data() ) {
	throw new RuntimeException( 'Evidence changed order or lost lines' );
}
$empty = wc_create_order();
if ( is_wp_error( $empty ) ) {
	throw new RuntimeException( $empty->get_error_message() );
}
file_put_contents( getenv( 'FIXTURE_PATH' ), wp_json_encode( array(
	'orderId' => $order->get_id(),
	'emptyId' => $empty->get_id(),
	'before' => $before,
	'storage' => $expected_hpos ? 'hpos' : 'legacy',
) ) );
