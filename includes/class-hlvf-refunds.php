<?php
/**
 * Reembolsos de WooCommerce → facturas rectificativas (abonos) en HazloListo.
 *
 * MVP: el reembolso TOTAL genera una rectificativa al 100 % y la emite. El reembolso
 * PARCIAL deja una nota en el pedido para gestionarlo a mano (mapear importes por línea
 * al original es una fase posterior).
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Gestiona la rectificativa asociada a un reembolso.
 */
class HLVF_Refunds {

	public const META_ABONO_ID       = '_hlvf_abono_id';
	public const META_ABONO_NUMERO   = '_hlvf_abono_numero';
	public const META_ABONO_PDF_URL  = '_hlvf_abono_pdf_url';
	public const META_ABONO_PDF_PATH = '_hlvf_abono_pdf_path';

	private HLVF_Api_Client $api;

	public function __construct() {
		$this->api = new HLVF_Api_Client();
	}

	/**
	 * Hook `woocommerce_order_refunded`.
	 *
	 * @param int $order_id  Pedido.
	 * @param int $refund_id Reembolso creado.
	 */
	public function on_refund( int $order_id, int $refund_id ): void {
		if ( 'yes' !== HLVF_Settings::get( 'enabled', 'no' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$factura_id = (string) $order->get_meta( HLVF_Invoicer::META_FACTURA_ID );
		if ( '' === $factura_id ) {
			return; // El pedido no se facturó con este plugin.
		}
		if ( $order->get_meta( self::META_ABONO_ID ) ) {
			return; // Ya rectificado.
		}

		$total    = (float) $order->get_total();
		$refunded = (float) $order->get_total_refunded();
		$es_total = $refunded + 0.00001 >= $total;

		if ( ! $es_total ) {
			$order->add_order_note(
				__( 'Reembolso parcial: crea la factura rectificativa correspondiente a mano en HazloListo (el abono automático solo cubre el reembolso total).', 'hazlolisto-verifactu' )
			);
			$order->save();
			return;
		}

		$abono = $this->api->rectificar(
			$factura_id,
			array(
				'tipo'   => 'r1',
				'motivo' => sprintf(
					/* translators: %s: order number */
					__( 'Reembolso del pedido %s', 'hazlolisto-verifactu' ),
					$order->get_order_number()
				),
			)
		);
		if ( is_wp_error( $abono ) ) {
			$this->note_error( $order, $abono );
			return;
		}

		$abono_id = (string) ( $abono['id'] ?? '' );
		if ( '' === $abono_id ) {
			$this->note_error( $order, new WP_Error( 'hlvf_no_abono_id', __( 'La API no devolvió el id del abono.', 'hazlolisto-verifactu' ) ) );
			return;
		}

		$emitido = $this->api->emitir( $abono_id );
		if ( is_wp_error( $emitido ) ) {
			$order->update_meta_data( self::META_ABONO_ID, $abono_id ); // Queda en borrador para reintento.
			$order->save();
			$this->note_error( $order, $emitido );
			return;
		}

		$order->update_meta_data( self::META_ABONO_ID, $abono_id );
		$order->update_meta_data( self::META_ABONO_NUMERO, (string) ( $emitido['numero'] ?? '' ) );

		$bytes = $this->api->get_pdf( $abono_id );
		if ( ! is_wp_error( $bytes ) ) {
			$saved = HLVF_Storage::save_pdf( $bytes, (string) ( $emitido['numero'] ?? $abono_id ) );
			if ( ! is_wp_error( $saved ) ) {
				$order->update_meta_data( self::META_ABONO_PDF_URL, esc_url_raw( $saved['url'] ) );
				$order->update_meta_data( self::META_ABONO_PDF_PATH, $saved['path'] );
			}
		}

		$order->add_order_note(
			sprintf(
				/* translators: %s: credit note number */
				__( 'Factura rectificativa emitida en HazloListo: %s', 'hazlolisto-verifactu' ),
				$emitido['numero'] ?? $abono_id
			)
		);
		$order->save();

		HLVF_Logger::info( 'Rectificativa emitida', array( 'order' => $order->get_id(), 'numero' => $emitido['numero'] ?? null ) );
	}

	/**
	 * Anota un error de rectificación en el pedido.
	 *
	 * @param WC_Order $order Pedido.
	 * @param WP_Error $error Error.
	 */
	private function note_error( WC_Order $order, WP_Error $error ): void {
		$order->add_order_note(
			sprintf(
				/* translators: %s: error message */
				__( 'Error al emitir la rectificativa en HazloListo: %s', 'hazlolisto-verifactu' ),
				$error->get_error_message()
			)
		);
		$order->save();
		HLVF_Logger::error( 'Fallo al rectificar', array( 'order' => $order->get_id(), 'error' => $error->get_error_message() ) );
	}
}
