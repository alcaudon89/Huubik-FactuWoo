<?php
/**
 * Interfaz en la pantalla del pedido: estado de la factura y acción de emisión manual.
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Metabox de estado + acción de pedido para facturar/reintentar.
 */
class HLVF_Order_Admin {

	/**
	 * Registra los hooks de administración.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_metabox' ) );
		add_filter( 'woocommerce_order_actions', array( $this, 'add_order_action' ) );
		add_action( 'woocommerce_order_action_hlvf_invoice_now', array( $this, 'handle_invoice_now' ) );
	}

	/**
	 * Añade el metabox tanto en la pantalla clásica como en la de HPOS.
	 */
	public function add_metabox(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( array_filter( $screens ) ) as $screen ) {
			add_meta_box(
				'hlvf_order_metabox',
				__( 'HazloListo · VeriFactu', 'hazlolisto-verifactu' ),
				array( $this, 'render_metabox' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Pinta el estado de facturación del pedido.
	 *
	 * @param WP_Post|WC_Order $post_or_order Objeto de la pantalla.
	 */
	public function render_metabox( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$numero = $order->get_meta( HLVF_Invoicer::META_NUMERO );
		$status = $order->get_meta( HLVF_Invoicer::META_STATUS );
		$pdf    = $order->get_meta( HLVF_Invoicer::META_PDF_URL );
		$error  = $order->get_meta( HLVF_Invoicer::META_ERROR );
		$abono  = $order->get_meta( HLVF_Refunds::META_ABONO_NUMERO );

		echo '<div class="hlvf-metabox">';

		if ( 'emitida' === $status && $numero ) {
			echo '<p><strong>' . esc_html__( 'Factura:', 'hazlolisto-verifactu' ) . '</strong> ' . esc_html( $numero ) . '</p>';
			if ( $pdf ) {
				echo '<p><a href="' . esc_url( $pdf ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ver PDF (VeriFactu)', 'hazlolisto-verifactu' ) . '</a></p>';
			}
			if ( $abono ) {
				echo '<p><strong>' . esc_html__( 'Rectificativa:', 'hazlolisto-verifactu' ) . '</strong> ' . esc_html( $abono ) . '</p>';
				$abono_pdf = $order->get_meta( HLVF_Refunds::META_ABONO_PDF_URL );
				if ( $abono_pdf ) {
					echo '<p><a href="' . esc_url( $abono_pdf ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ver PDF del abono', 'hazlolisto-verifactu' ) . '</a></p>';
				}
			}
		} elseif ( 'error' === $status ) {
			echo '<p style="color:#b32d2e;"><strong>' . esc_html__( 'Error al facturar', 'hazlolisto-verifactu' ) . '</strong></p>';
			if ( $error ) {
				echo '<p><em>' . esc_html( $error ) . '</em></p>';
			}
			echo '<p>' . esc_html__( 'Usa Acciones del pedido → "HazloListo: facturar / reintentar".', 'hazlolisto-verifactu' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Sin factura todavía.', 'hazlolisto-verifactu' ) . '</p>';
			if ( ! HLVF_Settings::is_configured() ) {
				echo '<p><em>' . esc_html__( 'Configura el plugin en WooCommerce → Ajustes → HazloListo.', 'hazlolisto-verifactu' ) . '</em></p>';
			} else {
				echo '<p>' . esc_html__( 'Usa Acciones del pedido → "HazloListo: facturar / reintentar".', 'hazlolisto-verifactu' ) . '</p>';
			}
		}

		echo '</div>';
	}

	/**
	 * Añade la acción al desplegable "Acciones del pedido".
	 *
	 * @param array $actions Acciones.
	 * @return array
	 */
	public function add_order_action( array $actions ): array {
		$actions['hlvf_invoice_now'] = __( 'HazloListo: facturar / reintentar', 'hazlolisto-verifactu' );
		return $actions;
	}

	/**
	 * Ejecuta la emisión manual desde la acción de pedido.
	 *
	 * @param WC_Order $order Pedido.
	 */
	public function handle_invoice_now( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		( new HLVF_Invoicer() )->invoice_order( $order );
	}
}
