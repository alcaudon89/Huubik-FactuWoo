<?php
/**
 * Limpieza al desinstalar el plugin.
 *
 * No borra los metadatos de pedidos (número de factura, PDF): son parte del histórico del pedido.
 *
 * @package HazloListo\VeriFactu
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$options = array(
	'hlvf_api_base_url',
	'hlvf_client_id',
	'hlvf_client_secret',
	'hlvf_origen',
	'hlvf_emisor_id',
	'hlvf_serie_id',
	'hlvf_enabled',
	'hlvf_trigger',
	'hlvf_default_tipo',
	'hlvf_tax_map',
	'hlvf_checkout_nif',
	'hlvf_debug_log',
);
foreach ( $options as $option ) {
	delete_option( $option );
}

delete_transient( 'hlvf_access_token' );
delete_transient( 'hlvf_impuestos' );
