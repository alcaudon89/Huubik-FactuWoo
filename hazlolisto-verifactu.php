<?php
/**
 * Plugin Name:       HazloListo · Facturación VeriFactu
 * Plugin URI:        https://hazlolisto.com
 * Description:       Emite facturas VeriFactu de tus pedidos WooCommerce a través de HazloListo (factura completa o simplificada, envío a la AEAT, PDF con QR y rectificativas por reembolso).
 * Version:           0.2.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            LunorLabs
 * Author URI:        https://hazlolisto.com
 * Text Domain:       hazlolisto-verifactu
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   9.9
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

define( 'HLVF_VERSION', '0.2.0' );
define( 'HLVF_FILE', __FILE__ );
define( 'HLVF_PATH', plugin_dir_path( __FILE__ ) );
define( 'HLVF_URL', plugin_dir_url( __FILE__ ) );
define( 'HLVF_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Declara compatibilidad con el almacenamiento de pedidos en tablas (HPOS) de WooCommerce.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', HLVF_FILE, true );
		}
	}
);

/**
 * Actualizaciones OTA (GitHub Releases). Se registra siempre, aunque WooCommerce no esté activo,
 * para que el propio plugin pueda actualizarse.
 */
add_action(
	'init',
	function () {
		require_once HLVF_PATH . 'includes/class-hlvf-updater.php';
		( new HLVF_Updater( HLVF_FILE ) )->register();
	},
	1
);

/**
 * Arranca el plugin cuando WordPress ha cargado los plugins, solo si WooCommerce está activo.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>';
					echo esc_html__( 'HazloListo · Facturación VeriFactu necesita WooCommerce activo para funcionar.', 'hazlolisto-verifactu' );
					echo '</p></div>';
				}
			);
			return;
		}

		require_once HLVF_PATH . 'includes/class-hlvf-logger.php';
		require_once HLVF_PATH . 'includes/class-hlvf-settings.php';
		require_once HLVF_PATH . 'includes/class-hlvf-api-client.php';
		require_once HLVF_PATH . 'includes/class-hlvf-storage.php';
		require_once HLVF_PATH . 'includes/class-hlvf-invoicer.php';
		require_once HLVF_PATH . 'includes/class-hlvf-checkout.php';
		require_once HLVF_PATH . 'includes/class-hlvf-refunds.php';
		require_once HLVF_PATH . 'includes/class-hlvf-order-admin.php';
		require_once HLVF_PATH . 'includes/class-hlvf-plugin.php';

		HLVF_Plugin::instance()->boot();
	}
);
