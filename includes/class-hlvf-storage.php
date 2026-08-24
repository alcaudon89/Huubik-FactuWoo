<?php
/**
 * Almacenamiento local de los PDF de factura dentro de uploads, con el listado de directorio
 * bloqueado y nombres de archivo no adivinables.
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Guarda los PDF descargados de HazloListo en `uploads/hazlolisto-facturas/`.
 */
class HLVF_Storage {

	private const SUBDIR = 'hazlolisto-facturas';

	/**
	 * Ruta absoluta de la carpeta de facturas.
	 */
	public static function base_dir(): string {
		$uploads = wp_upload_dir();
		return trailingslashit( $uploads['basedir'] ) . self::SUBDIR;
	}

	/**
	 * URL base de la carpeta de facturas.
	 */
	public static function base_url(): string {
		$uploads = wp_upload_dir();
		return trailingslashit( $uploads['baseurl'] ) . self::SUBDIR;
	}

	/**
	 * Crea la carpeta si no existe y bloquea el listado del directorio.
	 *
	 * @return bool true si la carpeta está lista.
	 */
	private static function ensure_dir(): bool {
		$dir = self::base_dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		// Evita el autoindex: index.html vacío (todos los servidores) + Options -Indexes (Apache).
		$index = trailingslashit( $dir ) . 'index.html';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$htaccess = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			@file_put_contents( $htaccess, "Options -Indexes\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
		}
		return true;
	}

	/**
	 * Guarda un PDF con nombre no adivinable. Devuelve ['path','url','name'] o WP_Error.
	 *
	 * @param string $bytes     Contenido del PDF.
	 * @param string $etiqueta  Etiqueta legible (p. ej. número de factura) para el nombre.
	 * @return array|WP_Error
	 */
	public static function save_pdf( string $bytes, string $etiqueta ) {
		if ( ! self::ensure_dir() ) {
			return new WP_Error( 'hlvf_storage_mkdir', __( 'No se pudo crear la carpeta de facturas en uploads.', 'hazlolisto-verifactu' ) );
		}

		$safe = sanitize_file_name( $etiqueta );
		$safe = trim( preg_replace( '/[^A-Za-z0-9_\-]/', '-', $safe ), '-' );
		$rand = wp_generate_password( 20, false, false ); // Sufijo aleatorio → URL no adivinable.
		$name = ( '' !== $safe ? $safe . '-' : 'factura-' ) . $rand . '.pdf';
		$path = trailingslashit( self::base_dir() ) . $name;

		$written = file_put_contents( $path, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === $written ) {
			return new WP_Error( 'hlvf_storage_write', __( 'No se pudo escribir el PDF en uploads.', 'hazlolisto-verifactu' ) );
		}

		return array(
			'path' => $path,
			'url'  => trailingslashit( self::base_url() ) . rawurlencode( $name ),
			'name' => $name,
		);
	}

	/**
	 * Borra un archivo previamente guardado (al reemplazarlo).
	 *
	 * @param string $path Ruta absoluta.
	 */
	public static function delete( string $path ): void {
		if ( '' !== $path && 0 === strpos( $path, self::base_dir() ) && file_exists( $path ) ) {
			@unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
}
