<?php
/**
 * Helper de configuración del plugin (siempre cargado) y definición de campos.
 *
 * La pestaña visible en WooCommerce → Ajustes vive en {@see HFW_Settings_Page}, que se carga
 * de forma diferida cuando WC_Settings_Page ya está disponible.
 *
 * @package Huubik\FactuWoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Acceso a las opciones (prefijo `hfw_`) y definición de los campos de ajustes.
 */
class HFW_Settings {

	/**
	 * Lee un ajuste por su clave corta (sin el prefijo hfw_).
	 *
	 * @param string $key     Clave (p. ej. 'api_base_url').
	 * @param mixed  $default Valor por defecto.
	 * @return mixed
	 */
	public static function get( string $key, $default = '' ) {
		return get_option( 'hfw_' . $key, $default );
	}

	/**
	 * ¿Está el plugin configurado con lo mínimo para emitir?
	 */
	public static function is_configured(): bool {
		foreach ( array( 'api_base_url', 'client_id', 'client_secret', 'emisor_id', 'serie_id' ) as $k ) {
			if ( '' === trim( (string) self::get( $k ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Mapa "tasa IVA (%) → tax_code del ERP" definido por el comerciante (opcional).
	 *
	 * @return array<string,string> p. ej. ['21' => 'IVA21', '10' => 'IVA10'].
	 */
	public static function get_tax_map(): array {
		$raw = (string) self::get( 'tax_map' );
		$map = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, '=' ) ) {
				continue;
			}
			list( $rate, $code ) = array_map( 'trim', explode( '=', $line, 2 ) );
			if ( '' !== $rate && '' !== $code ) {
				$map[ (string) (float) $rate ] = $code;
			}
		}
		return $map;
	}

	/**
	 * Prueba la conexión con la API y muestra un aviso en la pantalla de ajustes.
	 */
	public static function test_connection(): void {
		if ( ! self::is_configured() || ! class_exists( 'WC_Admin_Settings' ) ) {
			return;
		}
		$token = ( new HFW_Api_Client() )->get_token( true );
		if ( is_wp_error( $token ) ) {
			WC_Admin_Settings::add_error(
				sprintf(
					/* translators: %s: error message */
					__( 'Huubik: no se pudo autenticar con la API (%s). Revisa las credenciales.', 'huubik-factuwoo' ),
					$token->get_error_message()
				)
			);
		} else {
			WC_Admin_Settings::add_message( __( 'Huubik: conexión con la API correcta.', 'huubik-factuwoo' ) );
		}
	}

	/**
	 * Definición de los campos (formato de WooCommerce Settings API).
	 *
	 * @return array
	 */
	public static function get_fields(): array {
		$settings = array(
			array(
				'title' => __( 'Conexión con Huubik', 'huubik-factuwoo' ),
				'type'  => 'title',
				'desc'  => __( 'Credenciales M2M (OAuth2) y datos del emisor. Se obtienen en el panel de Huubik.', 'huubik-factuwoo' ),
				'id'    => 'hfw_section_conexion',
			),
			array(
				'title'    => __( 'URL base de la API', 'huubik-factuwoo' ),
				'id'       => 'hfw_api_base_url',
				'type'     => 'text',
				'default'  => 'https://api.huubik.app',
				'desc_tip' => __( 'Sin barra final. Ej.: https://api.huubik.app', 'huubik-factuwoo' ),
			),
			array(
				'title' => __( 'Client ID', 'huubik-factuwoo' ),
				'id'    => 'hfw_client_id',
				'type'  => 'text',
			),
			array(
				'title' => __( 'Client Secret', 'huubik-factuwoo' ),
				'id'    => 'hfw_client_secret',
				'type'  => 'password',
			),
			array(
				'title'    => __( 'Origen', 'huubik-factuwoo' ),
				'id'       => 'hfw_origen',
				'type'     => 'text',
				'default'  => 'woocommerce',
				'desc_tip' => __( 'Debe coincidir con el origen de vuestras credenciales (normalmente "woocommerce").', 'huubik-factuwoo' ),
			),
			array(
				'title'    => __( 'Emisor (UUID)', 'huubik-factuwoo' ),
				'id'       => 'hfw_emisor_id',
				'type'     => 'text',
				'desc_tip' => __( 'Identificador del emisor en Huubik (GET /v1/emisores).', 'huubik-factuwoo' ),
			),
			array(
				'title'    => __( 'Serie (UUID)', 'huubik-factuwoo' ),
				'id'       => 'hfw_serie_id',
				'type'     => 'text',
				'desc_tip' => __( 'Serie de facturación (con actividad y tipo AEAT configurados en el ERP).', 'huubik-factuwoo' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hfw_section_conexion',
			),

			array(
				'title' => __( 'Emisión', 'huubik-factuwoo' ),
				'type'  => 'title',
				'id'    => 'hfw_section_emision',
			),
			array(
				'title'   => __( 'Emitir facturas automáticamente', 'huubik-factuwoo' ),
				'id'      => 'hfw_enabled',
				'type'    => 'checkbox',
				'default' => 'no',
				'desc'    => __( 'Al alcanzar el estado configurado, el pedido se factura en Huubik.', 'huubik-factuwoo' ),
			),
			array(
				'title'    => __( 'Disparador', 'huubik-factuwoo' ),
				'id'       => 'hfw_trigger',
				'type'     => 'select',
				'default'  => 'processing',
				'options'  => array(
					'processing' => __( 'Cuando el pedido pasa a "Procesando" (pagado)', 'huubik-factuwoo' ),
					'completed'  => __( 'Cuando el pedido pasa a "Completado"', 'huubik-factuwoo' ),
				),
				'desc_tip' => __( 'Se recomienda facturar solo pedidos pagados.', 'huubik-factuwoo' ),
			),
			array(
				'title'   => __( 'Tipo de factura por defecto', 'huubik-factuwoo' ),
				'id'      => 'hfw_default_tipo',
				'type'    => 'select',
				'default' => 'auto',
				'options' => array(
					'auto' => __( 'Automático: completa (F1) si hay NIF, simplificada (F2) si no', 'huubik-factuwoo' ),
					'f2'   => __( 'Siempre simplificada (F2)', 'huubik-factuwoo' ),
				),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hfw_section_emision',
			),

			array(
				'title' => __( 'Impuestos y checkout', 'huubik-factuwoo' ),
				'type'  => 'title',
				'desc'  => __( 'Opcional: mapea tus tasas de IVA a los tipos de impuesto del ERP para resolver exenciones/ISP/intracomunitario correctamente en el libro registro.', 'huubik-factuwoo' ),
				'id'    => 'hfw_section_impuestos',
			),
			array(
				'title'       => __( 'Mapa de IVA → tax_code', 'huubik-factuwoo' ),
				'id'          => 'hfw_tax_map',
				'type'        => 'textarea',
				'css'         => 'height:110px;font-family:monospace;',
				'placeholder' => "21=IVA21\n10=IVA10\n4=IVA4\n0=EXENTO",
				'desc'        => __( 'Una línea por tasa: <code>porcentaje=codigo</code>. El código es el del catálogo GET /v1/impuestos. Si una tasa no está mapeada, se envía el porcentaje explícito con régimen general.', 'huubik-factuwoo' ),
			),
			array(
				'title'   => __( 'Pedir NIF en el checkout', 'huubik-factuwoo' ),
				'id'      => 'hfw_checkout_nif',
				'type'    => 'checkbox',
				'default' => 'yes',
				'desc'    => __( 'Añade un campo de NIF/CIF y una casilla "Quiero factura completa".', 'huubik-factuwoo' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hfw_section_impuestos',
			),

			array(
				'title' => __( 'Diagnóstico', 'huubik-factuwoo' ),
				'type'  => 'title',
				'id'    => 'hfw_section_diag',
			),
			array(
				'title'   => __( 'Registro de depuración', 'huubik-factuwoo' ),
				'id'      => 'hfw_debug_log',
				'type'    => 'checkbox',
				'default' => 'no',
				'desc'    => __( 'Guarda logs en WooCommerce → Estado → Registros (fuente: huubik-factuwoo).', 'huubik-factuwoo' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hfw_section_diag',
			),
		);

		return apply_filters( 'hfw_settings_fields', $settings );
	}
}
