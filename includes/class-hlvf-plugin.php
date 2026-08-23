<?php
/**
 * Orquestador del plugin: cablea hooks de estado, reembolsos, checkout y administración.
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Singleton principal.
 */
class HLVF_Plugin {

	private static ?HLVF_Plugin $instance = null;

	public static function instance(): HLVF_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registra todos los hooks.
	 */
	public function boot(): void {
		load_plugin_textdomain( 'hazlolisto-verifactu', false, dirname( HLVF_BASENAME ) . '/languages' );

		( new HLVF_Checkout() )->register();
		( new HLVF_Order_Admin() )->register();

		// Disparo de facturación al cambiar de estado.
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 10, 4 );

		// Reembolsos → rectificativa.
		add_action( 'woocommerce_order_refunded', array( $this, 'on_refund' ), 10, 2 );

		// Procesado asíncrono (Action Scheduler, incluido en WooCommerce).
		add_action( 'hlvf_process_order', array( $this, 'process_order' ), 10, 1 );
		add_action( 'hlvf_process_refund', array( $this, 'process_refund' ), 10, 2 );

		// Pestaña de ajustes (carga diferida: WC_Settings_Page ya existe cuando corre el filtro).
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'register_settings_page' ) );

		// Enlace a los ajustes desde la lista de plugins.
		add_filter( 'plugin_action_links_' . HLVF_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Añade la pestaña de ajustes a WooCommerce.
	 *
	 * @param array $pages Páginas de ajustes.
	 * @return array
	 */
	public function register_settings_page( array $pages ): array {
		require_once HLVF_PATH . 'includes/class-hlvf-settings-page.php';
		if ( class_exists( 'HLVF_Settings_Page' ) ) {
			$pages[] = new HLVF_Settings_Page();
		}
		return $pages;
	}

	/**
	 * Encola la facturación cuando el pedido alcanza el estado configurado.
	 *
	 * @param int      $order_id Pedido.
	 * @param string   $from     Estado anterior.
	 * @param string   $to       Estado nuevo.
	 * @param WC_Order $order    Pedido.
	 */
	public function on_status_changed( $order_id, $from, $to, $order ): void {
		if ( 'yes' !== HLVF_Settings::get( 'enabled', 'no' ) ) {
			return;
		}
		$trigger = (string) HLVF_Settings::get( 'trigger', 'processing' );
		if ( $to !== $trigger ) {
			return;
		}
		$this->enqueue( 'hlvf_process_order', array( 'order_id' => (int) $order_id ) );
	}

	/**
	 * Encola la rectificativa al registrarse un reembolso.
	 *
	 * @param int $order_id  Pedido.
	 * @param int $refund_id Reembolso.
	 */
	public function on_refund( $order_id, $refund_id ): void {
		$this->enqueue( 'hlvf_process_refund', array( 'order_id' => (int) $order_id, 'refund_id' => (int) $refund_id ) );
	}

	/**
	 * Ejecuta la facturación (llamado por Action Scheduler o de forma síncrona).
	 *
	 * @param int $order_id Pedido.
	 */
	public function process_order( $order_id ): void {
		( new HLVF_Invoicer() )->maybe_invoice_order( (int) $order_id );
	}

	/**
	 * Ejecuta la rectificativa.
	 *
	 * @param int $order_id  Pedido.
	 * @param int $refund_id Reembolso.
	 */
	public function process_refund( $order_id, $refund_id ): void {
		( new HLVF_Refunds() )->on_refund( (int) $order_id, (int) $refund_id );
	}

	/**
	 * Encola una acción diferida si Action Scheduler está disponible; si no, la ejecuta ya.
	 *
	 * @param string $hook Nombre del hook.
	 * @param array  $args Argumentos (asociativos).
	 */
	private function enqueue( string $hook, array $args ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( $hook, $args, 'hazlolisto-verifactu' );
			return;
		}
		do_action_ref_array( $hook, array_values( $args ) );
	}

	/**
	 * Enlace "Ajustes" en la lista de plugins.
	 *
	 * @param array $links Enlaces.
	 * @return array
	 */
	public function action_links( array $links ): array {
		$url  = admin_url( 'admin.php?page=wc-settings&tab=hazlolisto' );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Ajustes', 'hazlolisto-verifactu' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}
}
