<?php
/**
 * Plugin Name:       Huubik · FactuWoo
 * Plugin URI:        https://huubik.app
 * Description:       Emite facturas VeriFactu de tus pedidos WooCommerce a través de Huubik (factura completa o simplificada, envío a la AEAT, PDF con QR y rectificativas por reembolso).
 * Version:           0.2.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            LunorLabs
 * Author URI:        https://huubik.app
 * Text Domain:       huubik-factuwoo
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   9.9
 *
 * @package Huubik\FactuWoo
 */

defined( 'ABSPATH' ) || exit;

define( 'HFW_VERSION', '0.2.0' );
define( 'HFW_FILE', __FILE__ );
define( 'HFW_PATH', plugin_dir_path( __FILE__ ) );
define( 'HFW_URL', plugin_dir_url( __FILE__ ) );
define( 'HFW_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Declara compatibilidad con el almacenamiento de pedidos en tablas (HPOS) de WooCommerce.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', HFW_FILE, true );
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
		require_once HFW_PATH . 'includes/class-hfw-updater.php';
		( new HFW_Updater( HFW_FILE ) )->register();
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
					echo esc_html__( 'Huubik · FactuWoo necesita WooCommerce activo para funcionar.', 'huubik-factuwoo' );
					echo '</p></div>';
				}
			);
			return;
		}

		require_once HFW_PATH . 'includes/class-hfw-logger.php';
		require_once HFW_PATH . 'includes/class-hfw-settings.php';
		require_once HFW_PATH . 'includes/class-hfw-api-client.php';
		require_once HFW_PATH . 'includes/class-hfw-storage.php';
		require_once HFW_PATH . 'includes/class-hfw-invoicer.php';
		require_once HFW_PATH . 'includes/class-hfw-checkout.php';
		require_once HFW_PATH . 'includes/class-hfw-refunds.php';
		require_once HFW_PATH . 'includes/class-hfw-order-admin.php';
		require_once HFW_PATH . 'includes/class-hfw-plugin.php';

		HFW_Plugin::instance()->boot();
	}
);
