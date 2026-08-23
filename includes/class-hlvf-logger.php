<?php
/**
 * Registro de eventos del plugin (usa el logger de WooCommerce).
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Envoltorio fino sobre wc_get_logger() con un canal propio.
 */
class HLVF_Logger {

	private const SOURCE = 'hazlolisto-verifactu';

	/**
	 * Escribe una línea de log si el logging está habilitado en los ajustes.
	 *
	 * @param string $message Mensaje.
	 * @param string $level   emergency|alert|critical|error|warning|notice|info|debug.
	 * @param array  $context Contexto adicional (se serializa a JSON).
	 */
	public static function log( string $message, string $level = 'info', array $context = array() ): void {
		if ( ! HLVF_Settings::get( 'debug_log' ) && 'error' !== $level ) {
			return;
		}
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		if ( ! empty( $context ) ) {
			$message .= ' ' . wp_json_encode( $context );
		}
		wc_get_logger()->log( $level, $message, array( 'source' => self::SOURCE ) );
	}

	public static function error( string $message, array $context = array() ): void {
		self::log( $message, 'error', $context );
	}

	public static function info( string $message, array $context = array() ): void {
		self::log( $message, 'info', $context );
	}
}
