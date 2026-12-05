<?php
/**
 * Limpieza al desinstalar el plugin.
 *
 * No borra los metadatos de pedidos (número de factura, PDF): son parte del histórico del pedido.
 *
 * @package Huubik\FactuWoo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$options = array(
	'hfw_api_base_url',
	'hfw_client_id',
	'hfw_client_secret',
	'hfw_origen',
	'hfw_emisor_id',
	'hfw_serie_id',
	'hfw_enabled',
	'hfw_trigger',
	'hfw_default_tipo',
	'hfw_tax_map',
	'hfw_checkout_nif',
	'hfw_debug_log',
);
foreach ( $options as $option ) {
	delete_option( $option );
}

delete_transient( 'hfw_access_token' );
delete_transient( 'hfw_impuestos' );
