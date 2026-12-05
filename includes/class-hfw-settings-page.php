<?php
/**
 * Pestaña "Huubik" en WooCommerce → Ajustes.
 *
 * Este archivo se carga de forma DIFERIDA (dentro del filtro woocommerce_get_settings_pages),
 * cuando WC_Settings_Page ya está definida.
 *
 * @package Huubik\FactuWoo
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Settings_Page' ) ) {
	return;
}

/**
 * Página de ajustes integrada en WooCommerce.
 */
class HFW_Settings_Page extends WC_Settings_Page {

	public function __construct() {
		$this->id    = 'huubik';
		$this->label = __( 'Huubik', 'huubik-factuwoo' );
		parent::__construct();
	}

	/**
	 * Campos de la pestaña.
	 *
	 * @param string $current_section Sección actual (no se usa; una sola sección).
	 * @return array
	 */
	public function get_settings( $current_section = '' ) {
		return HFW_Settings::get_fields();
	}

	/**
	 * Guarda y prueba la conexión para dar feedback inmediato.
	 */
	public function save() {
		parent::save();
		HFW_Settings::test_connection();
	}
}
