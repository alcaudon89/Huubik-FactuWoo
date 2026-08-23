<?php
/**
 * Pestaña "HazloListo" en WooCommerce → Ajustes.
 *
 * Este archivo se carga de forma DIFERIDA (dentro del filtro woocommerce_get_settings_pages),
 * cuando WC_Settings_Page ya está definida.
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Settings_Page' ) ) {
	return;
}

/**
 * Página de ajustes integrada en WooCommerce.
 */
class HLVF_Settings_Page extends WC_Settings_Page {

	public function __construct() {
		$this->id    = 'hazlolisto';
		$this->label = __( 'HazloListo', 'hazlolisto-verifactu' );
		parent::__construct();
	}

	/**
	 * Campos de la pestaña.
	 *
	 * @param string $current_section Sección actual (no se usa; una sola sección).
	 * @return array
	 */
	public function get_settings( $current_section = '' ) {
		return HLVF_Settings::get_fields();
	}

	/**
	 * Guarda y prueba la conexión para dar feedback inmediato.
	 */
	public function save() {
		parent::save();
		HLVF_Settings::test_connection();
	}
}
