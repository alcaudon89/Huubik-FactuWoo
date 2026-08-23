<?php
/**
 * Campos de checkout: NIF/CIF y casilla "Quiero factura completa".
 *
 * Soporta el checkout clásico (shortcode). El checkout de bloques usa otra API
 * (Store API additional fields) y queda pendiente para una fase posterior.
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Añade, valida y persiste los campos fiscales del comprador.
 */
class HLVF_Checkout {

	/**
	 * Registra los hooks si la captura de NIF está habilitada.
	 */
	public function register(): void {
		if ( 'yes' !== HLVF_Settings::get( 'checkout_nif', 'yes' ) ) {
			return;
		}
		add_filter( 'woocommerce_checkout_fields', array( $this, 'add_fields' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save' ), 10, 2 );
	}

	/**
	 * Inserta los campos en la sección de facturación.
	 *
	 * @param array $fields Campos del checkout.
	 * @return array
	 */
	public function add_fields( array $fields ): array {
		$fields['billing']['billing_hlvf_nif'] = array(
			'label'        => __( 'NIF / CIF (para factura)', 'hazlolisto-verifactu' ),
			'required'     => false,
			'class'        => array( 'form-row-wide' ),
			'priority'     => 999,
			'autocomplete' => 'off',
		);
		$fields['billing']['billing_hlvf_completa'] = array(
			'type'     => 'checkbox',
			'label'    => __( 'Quiero factura completa', 'hazlolisto-verifactu' ),
			'required' => false,
			'class'    => array( 'form-row-wide' ),
			'priority' => 1000,
		);
		return $fields;
	}

	/**
	 * Valida: si pide factura completa, el NIF es obligatorio; si hay NIF, comprueba el formato.
	 *
	 * @param array    $data   Datos publicados.
	 * @param WP_Error $errors Colector de errores.
	 */
	public function validate( $data, $errors ): void {
		$nif      = isset( $_POST['billing_hlvf_nif'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_hlvf_nif'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce ya valida el nonce del checkout.
		$completa = ! empty( $_POST['billing_hlvf_completa'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( $completa && '' === trim( $nif ) ) {
			$errors->add( 'billing_hlvf_nif', __( 'Para emitir factura completa necesitamos tu NIF/CIF.', 'hazlolisto-verifactu' ) );
			return;
		}

		if ( '' !== trim( $nif ) ) {
			$pais  = isset( $_POST['billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : 'ES'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$valid = apply_filters( 'hlvf_validate_nif', $this->looks_like_valid_id( $nif, $pais ), $nif, $pais );
			if ( ! $valid ) {
				$errors->add( 'billing_hlvf_nif', __( 'El NIF/CIF no parece válido. Revísalo o deja el campo vacío para factura simplificada.', 'hazlolisto-verifactu' ) );
			}
		}
	}

	/**
	 * Persiste los campos en el pedido (HPOS-friendly).
	 *
	 * @param WC_Order $order Pedido en creación.
	 * @param array    $data  Datos del checkout.
	 */
	public function save( $order, $data ): void {
		if ( isset( $_POST['billing_hlvf_nif'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$nif = strtoupper( preg_replace( '/[\s\-]/', '', sanitize_text_field( wp_unslash( $_POST['billing_hlvf_nif'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( '' !== $nif ) {
				$order->update_meta_data( HLVF_Invoicer::META_NIF, $nif );
			}
		}
		if ( ! empty( $_POST['billing_hlvf_completa'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$order->update_meta_data( HLVF_Invoicer::META_COMPLETA, 'yes' );
		}
	}

	/**
	 * Comprobación de formato básica (no sustituye a la validación en Censo/VIES del ERP).
	 * Para España valida el patrón NIF/NIE/CIF; para otros países solo exige longitud mínima.
	 *
	 * @param string $id   Identificador ya normalizado (sin espacios).
	 * @param string $pais Código de país ISO.
	 */
	private function looks_like_valid_id( string $id, string $pais ): bool {
		$id = strtoupper( preg_replace( '/[\s\-]/', '', $id ) );
		if ( 'ES' !== strtoupper( $pais ) ) {
			return strlen( $id ) >= 5; // Extranjero: la validación fina la hace el ERP (VIES/Censo).
		}
		// NIF (8 dígitos + letra), NIE (X/Y/Z + 7 dígitos + letra), CIF (letra + 7 dígitos + control).
		return (bool) preg_match( '/^([0-9]{8}[A-Z]|[XYZ][0-9]{7}[A-Z]|[A-HJNP-SUVW][0-9]{7}[0-9A-J])$/', $id );
	}
}
