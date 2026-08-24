<?php
/**
 * Traduce un pedido de WooCommerce a una factura de HazloListo y la emite.
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lógica de facturación de pedidos.
 */
class HLVF_Invoicer {

	/** Metadatos que el plugin guarda en el pedido. */
	public const META_FACTURA_ID = '_hlvf_factura_id';
	public const META_NUMERO     = '_hlvf_numero';
	public const META_PDF_URL    = '_hlvf_pdf_url';
	public const META_PDF_PATH   = '_hlvf_pdf_path';
	public const META_STATUS     = '_hlvf_status';
	public const META_ERROR      = '_hlvf_error';
	public const META_NIF        = '_hlvf_nif';
	public const META_COMPLETA   = '_hlvf_factura_completa';

	private HLVF_Api_Client $api;

	public function __construct() {
		$this->api = new HLVF_Api_Client();
	}

	/**
	 * Punto de entrada desde los hooks de cambio de estado / cola. Aplica las guardas
	 * (activado, ya facturado) y factura.
	 *
	 * @param int $order_id Id del pedido.
	 */
	public function maybe_invoice_order( int $order_id ): void {
		if ( 'yes' !== HLVF_Settings::get( 'enabled', 'no' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( $order->get_meta( self::META_FACTURA_ID ) ) {
			return; // Ya facturado.
		}
		$this->invoice_order( $order );
	}

	/**
	 * Factura un pedido: upsert de cliente → crear borrador → emitir → guardar en el pedido.
	 *
	 * @param WC_Order $order Pedido.
	 * @return array|WP_Error Cuerpo de la factura emitida o error.
	 */
	public function invoice_order( WC_Order $order ) {
		if ( ! HLVF_Settings::is_configured() ) {
			return $this->fail( $order, new WP_Error( 'hlvf_not_configured', __( 'El plugin no está configurado.', 'hazlolisto-verifactu' ) ) );
		}
		if ( $order->get_meta( self::META_FACTURA_ID ) ) {
			return new WP_Error( 'hlvf_already', __( 'El pedido ya está facturado.', 'hazlolisto-verifactu' ) );
		}

		$cliente = $this->api->upsert_client( $this->client_external_id( $order ), $this->build_customer_payload( $order ) );
		if ( is_wp_error( $cliente ) ) {
			return $this->fail( $order, $cliente );
		}
		if ( empty( $cliente['erp_id'] ) ) {
			return $this->fail( $order, new WP_Error( 'hlvf_no_erp_id', __( 'La API no devolvió el id del cliente.', 'hazlolisto-verifactu' ) ) );
		}

		$payload = array(
			'emisor_id'       => (string) HLVF_Settings::get( 'emisor_id' ),
			'cliente_id'      => (string) $cliente['erp_id'],
			'serie_id'        => (string) HLVF_Settings::get( 'serie_id' ),
			'tipo'            => $this->resolve_tipo( $order ),
			'idempotency_key' => $this->idempotency_key( $order ),
			'lineas'          => $this->build_lines( $order ),
		);
		$fecha = $order->get_date_paid() ?? $order->get_date_created();
		if ( $fecha ) {
			$payload['fecha_operacion'] = $fecha->date( 'Y-m-d' );
		}

		if ( empty( $payload['lineas'] ) ) {
			return $this->fail( $order, new WP_Error( 'hlvf_no_lines', __( 'El pedido no tiene líneas facturables.', 'hazlolisto-verifactu' ) ) );
		}

		$factura = $this->api->create_factura( $payload );
		if ( is_wp_error( $factura ) ) {
			return $this->fail( $order, $factura );
		}

		$factura_id = (string) ( $factura['id'] ?? '' );
		if ( '' === $factura_id ) {
			return $this->fail( $order, new WP_Error( 'hlvf_no_factura_id', __( 'La API no devolvió el id de la factura.', 'hazlolisto-verifactu' ) ) );
		}

		$emitida = $this->api->emitir( $factura_id );
		if ( is_wp_error( $emitida ) ) {
			// El borrador quedó creado; se guarda para reintento manual desde el pedido.
			$order->update_meta_data( self::META_FACTURA_ID, $factura_id );
			$order->save();
			return $this->fail( $order, $emitida );
		}

		$order->update_meta_data( self::META_FACTURA_ID, $factura_id );
		$order->update_meta_data( self::META_NUMERO, (string) ( $emitida['numero'] ?? '' ) );
		$order->update_meta_data( self::META_STATUS, 'emitida' );
		$order->delete_meta_data( self::META_ERROR );

		$this->store_pdf( $order, $factura_id, (string) ( $emitida['numero'] ?? $factura_id ) );

		$order->add_order_note(
			sprintf(
				/* translators: %s: invoice number */
				__( 'Factura VeriFactu emitida en HazloListo: %s', 'hazlolisto-verifactu' ),
				$emitida['numero'] ?? $factura_id
			)
		);
		$order->save();

		HLVF_Logger::info( 'Factura emitida', array( 'order' => $order->get_id(), 'numero' => $emitida['numero'] ?? null ) );

		return $emitida;
	}

	/**
	 * Descarga el PDF de la factura y lo guarda en la carpeta local protegida. Si la descarga o el
	 * guardado fallan, cae al enlace público firmado (caducable) para no dejar el pedido sin PDF.
	 *
	 * @param WC_Order $order      Pedido.
	 * @param string   $factura_id UUID de la factura.
	 * @param string   $etiqueta   Etiqueta para el nombre de archivo (número de factura).
	 */
	private function store_pdf( WC_Order $order, string $factura_id, string $etiqueta ): void {
		$bytes = $this->api->get_pdf( $factura_id );
		if ( ! is_wp_error( $bytes ) ) {
			$saved = HLVF_Storage::save_pdf( $bytes, $etiqueta );
			if ( ! is_wp_error( $saved ) ) {
				$previo = (string) $order->get_meta( self::META_PDF_PATH );
				if ( '' !== $previo && $previo !== $saved['path'] ) {
					HLVF_Storage::delete( $previo );
				}
				$order->update_meta_data( self::META_PDF_URL, esc_url_raw( $saved['url'] ) );
				$order->update_meta_data( self::META_PDF_PATH, $saved['path'] );
				return;
			}
			HLVF_Logger::error( 'No se pudo guardar el PDF local', array( 'order' => $order->get_id(), 'error' => $saved->get_error_message() ) );
		} else {
			HLVF_Logger::error( 'No se pudo descargar el PDF', array( 'order' => $order->get_id(), 'error' => $bytes->get_error_message() ) );
		}

		// Fallback: enlace firmado remoto (caduca, pero deja algo utilizable al momento).
		$enlace = $this->api->enlace_pdf( $factura_id );
		if ( ! is_wp_error( $enlace ) && ! empty( $enlace['url'] ) ) {
			$order->update_meta_data( self::META_PDF_URL, esc_url_raw( $enlace['url'] ) );
		}
	}

	/**
	 * Construye el ClientUpsertIn a partir de la dirección de facturación.
	 */
	private function build_customer_payload( WC_Order $order ): array {
		$company = $order->get_billing_company();
		$name    = trim( $order->get_formatted_billing_full_name() );
		if ( '' === $name ) {
			$name = $company ?: ( $order->get_billing_email() ?: __( 'Cliente', 'hazlolisto-verifactu' ) );
		}

		$address_1 = $order->get_billing_address_1();
		$address_2 = $order->get_billing_address_2();
		$calle     = trim( $address_1 . ( $address_2 ? ' ' . $address_2 : '' ) );

		return array(
			'type'    => $company ? 'persona_juridica' : 'persona_fisica',
			'name'    => $company ?: $name,
			'tax_id'  => $this->get_nif( $order ) ?: null,
			'email'   => $order->get_billing_email() ?: null,
			'phone'   => $order->get_billing_phone() ?: null,
			'address' => array(
				'calle'     => $calle,
				'cp'        => $order->get_billing_postcode(),
				'municipio' => $order->get_billing_city(),
				'provincia' => $order->get_billing_state(),
				'pais'      => $order->get_billing_country() ?: 'ES',
			),
		);
	}

	/**
	 * Líneas de la factura: productos + envío + comisiones. Importes en céntimos, base neta.
	 *
	 * @return array<int,array>
	 */
	private function build_lines( WC_Order $order ): array {
		$tax_map = HLVF_Settings::get_tax_map();
		$lineas  = array();

		foreach ( $order->get_items() as $item ) {
			$qty       = max( 1, (float) $item->get_quantity() );
			$net_total = (float) $item->get_total();          // ex IVA, tras descuentos.
			$tax_total = (float) $item->get_total_tax();
			$lineas[]  = $this->line(
				$item->get_name(),
				$qty,
				$net_total,
				$tax_total,
				$tax_map
			);
		}

		$ship_total = (float) $order->get_shipping_total();
		if ( abs( $ship_total ) > 0.00001 ) {
			$lineas[] = $this->line(
				__( 'Envío', 'hazlolisto-verifactu' ),
				1,
				$ship_total,
				(float) $order->get_shipping_tax(),
				$tax_map
			);
		}

		foreach ( $order->get_fees() as $fee ) {
			$lineas[] = $this->line(
				$fee->get_name(),
				1,
				(float) $fee->get_total(),
				(float) $fee->get_total_tax(),
				$tax_map
			);
		}

		return $lineas;
	}

	/**
	 * Compone una línea (resuelve el impuesto por tax_code si hay mapeo, o por tipo_iva explícito).
	 *
	 * @param string $concepto  Descripción.
	 * @param float  $qty       Cantidad.
	 * @param float  $net_total Base neta de la línea (€).
	 * @param float  $tax_total Cuota de IVA de la línea (€).
	 * @param array  $tax_map   Mapa tasa→tax_code.
	 */
	private function line( string $concepto, float $qty, float $net_total, float $tax_total, array $tax_map ): array {
		$rate = ( abs( $net_total ) > 0.00001 ) ? round( $tax_total / $net_total * 100, 2 ) : 0.0;
		$unit = (int) round( ( $net_total / $qty ) * 100 );

		$linea = array(
			'concepto'        => $concepto,
			'cantidad'        => $qty,
			'precio_unitario' => $unit,
			'descuento'       => 0,
		);

		$rate_key = (string) (float) $rate;
		if ( isset( $tax_map[ $rate_key ] ) ) {
			$linea['tax_code'] = $tax_map[ $rate_key ];
		} else {
			$linea['tipo_iva'] = $rate;
			$linea['regimen']  = 'general';
		}

		return $linea;
	}

	/**
	 * F1 (completa) o F2 (simplificada) según ajustes y NIF disponible.
	 */
	private function resolve_tipo( WC_Order $order ): string {
		if ( 'f2' === HLVF_Settings::get( 'default_tipo', 'auto' ) ) {
			return 'f2';
		}
		$nif      = $this->get_nif( $order );
		$completa = 'yes' === $order->get_meta( self::META_COMPLETA );
		if ( $nif && ( $completa || 'auto' === HLVF_Settings::get( 'default_tipo', 'auto' ) ) ) {
			return 'f1';
		}
		return $nif ? 'f1' : 'f2';
	}

	/**
	 * NIF del pedido: primero el capturado por el plugin, si no, campos habituales de otros plugins.
	 */
	private function get_nif( WC_Order $order ): string {
		foreach ( array( self::META_NIF, '_billing_nif', '_billing_vat', 'billing_nif', '_vat_number', '_billing_eu_vat_number' ) as $key ) {
			$val = (string) $order->get_meta( $key );
			if ( '' !== trim( $val ) ) {
				return strtoupper( preg_replace( '/[\s\-]/', '', trim( $val ) ) );
			}
		}
		return '';
	}

	/**
	 * Clave de cliente externa estable (registrado por id, invitado por pedido).
	 */
	private function client_external_id( WC_Order $order ): string {
		$customer_id = $order->get_customer_id();
		return $customer_id ? 'cust-' . $customer_id : 'order-' . $order->get_id();
	}

	/**
	 * Clave de idempotencia única por tienda y pedido.
	 */
	private function idempotency_key( WC_Order $order ): string {
		return 'wc-' . get_current_blog_id() . '-order-' . $order->get_id();
	}

	/**
	 * Registra el error en el pedido y lo devuelve.
	 *
	 * @param WC_Order $order Pedido.
	 * @param WP_Error $error Error.
	 * @return WP_Error
	 */
	private function fail( WC_Order $order, WP_Error $error ): WP_Error {
		$order->update_meta_data( self::META_STATUS, 'error' );
		$order->update_meta_data( self::META_ERROR, $error->get_error_message() );
		$order->add_order_note(
			sprintf(
				/* translators: %s: error message */
				__( 'Error al facturar en HazloListo: %s', 'hazlolisto-verifactu' ),
				$error->get_error_message()
			)
		);
		$order->save();
		HLVF_Logger::error( 'Fallo al facturar', array( 'order' => $order->get_id(), 'error' => $error->get_error_message() ) );
		return $error;
	}
}
