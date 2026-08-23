<?php
/**
 * Actualizaciones OTA del plugin a través de GitHub Releases (sin depender de WordPress.org).
 *
 * Consulta el último release publicado del repo, lo compara con la versión instalada y, si hay
 * uno más nuevo, lo ofrece por el flujo estándar de actualización de plugins de WordPress.
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Comprobador/instalador de actualizaciones desde GitHub.
 */
class HLVF_Updater {

	private const GH_OWNER  = 'alcaudon89';
	private const GH_REPO   = 'woocommerce-hazlolisto';
	private const CACHE_KEY = 'hlvf_gh_release';

	private string $file;
	private string $basename;
	private string $slug;

	/**
	 * @param string $file Ruta del archivo principal del plugin.
	 */
	public function __construct( string $file ) {
		$this->file     = $file;
		$this->basename = plugin_basename( $file );
		$this->slug     = dirname( $this->basename ); // Carpeta del plugin (slug de instalación).
	}

	/**
	 * Registra los hooks del sistema de actualizaciones.
	 */
	public function register(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_source_dir' ), 10, 4 );
	}

	/**
	 * Inyecta la actualización en el transient de WordPress si hay una versión más nueva.
	 *
	 * @param mixed $transient Transient update_plugins.
	 * @return mixed
	 */
	public function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		$release = $this->get_release();
		if ( ! $release ) {
			return $transient;
		}

		$remote_version = $this->release_version( $release );
		if ( '' === $remote_version || ! version_compare( $remote_version, HLVF_VERSION, '>' ) ) {
			// Sin novedad: recuerda que se comprobó (para "Ver detalles").
			if ( isset( $transient->no_update ) ) {
				$transient->no_update[ $this->basename ] = $this->result_object( $release, $remote_version );
			}
			return $transient;
		}

		$package = $this->package_url( $release );
		if ( '' === $package ) {
			return $transient;
		}

		$transient->response[ $this->basename ] = $this->result_object( $release, $remote_version, $package );
		return $transient;
	}

	/**
	 * Rellena el modal "Ver detalles de la versión".
	 *
	 * @param mixed  $result Resultado previo.
	 * @param string $action Acción de la API.
	 * @param object $args   Argumentos (incluye ->slug).
	 * @return mixed
	 */
	public function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || $args->slug !== $this->slug ) {
			return $result;
		}
		$release = $this->get_release();
		if ( ! $release ) {
			return $result;
		}

		$version = $this->release_version( $release );
		$info    = array(
			'name'          => 'HazloListo · Facturación VeriFactu',
			'slug'          => $this->slug,
			'version'       => $version,
			'author'        => '<a href="https://hazlolisto.com">LunorLabs</a>',
			'homepage'      => 'https://hazlolisto.com',
			'download_link' => $this->package_url( $release ),
			'sections'      => array(
				'changelog' => $this->format_changelog( $release ),
			),
		);
		return (object) $info;
	}

	/**
	 * Renombra la carpeta extraída del ZIP para que coincida con el slug del plugin instalado.
	 * (El zipball de GitHub crea una carpeta con hash; sin esto se instalaría como plugin nuevo.)
	 *
	 * @param string      $source        Carpeta de origen tras extraer.
	 * @param string      $remote_source Carpeta temporal remota.
	 * @param WP_Upgrader $upgrader      Instancia del upgrader.
	 * @param array       $hook_extra    Contexto.
	 * @return string|WP_Error
	 */
	public function fix_source_dir( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		if ( empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $this->basename ) {
			return $source;
		}
		global $wp_filesystem;
		$desired = trailingslashit( $remote_source ) . $this->slug;
		if ( trailingslashit( $source ) === trailingslashit( $desired ) ) {
			return $source;
		}
		if ( $wp_filesystem && $wp_filesystem->move( $source, $desired, true ) ) {
			return trailingslashit( $desired );
		}
		return $source;
	}

	/**
	 * Descarga (cacheada) el último release del repo.
	 *
	 * @return array|null
	 */
	private function get_release(): ?array {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		if ( 'none' === $cached ) {
			return null; // Fallo reciente; no martillear la API.
		}

		$url      = sprintf( 'https://api.github.com/repos/%s/%s/releases/latest', self::GH_OWNER, self::GH_REPO );
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'HazloListo-Updater',
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			set_transient( self::CACHE_KEY, 'none', HOUR_IN_SECONDS );
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['tag_name'] ) ) {
			set_transient( self::CACHE_KEY, 'none', HOUR_IN_SECONDS );
			return null;
		}

		set_transient( self::CACHE_KEY, $data, 6 * HOUR_IN_SECONDS );
		return $data;
	}

	/**
	 * Versión (sin la 'v' inicial) del release.
	 *
	 * @param array $release Release de GitHub.
	 */
	private function release_version( array $release ): string {
		return ltrim( (string) ( $release['tag_name'] ?? '' ), 'vV' );
	}

	/**
	 * URL del paquete: prefiere un asset .zip subido; si no, el zipball del tag.
	 *
	 * @param array $release Release de GitHub.
	 */
	private function package_url( array $release ): string {
		if ( ! empty( $release['assets'] ) && is_array( $release['assets'] ) ) {
			foreach ( $release['assets'] as $asset ) {
				if ( isset( $asset['browser_download_url'] ) && '.zip' === substr( (string) $asset['name'], -4 ) ) {
					return (string) $asset['browser_download_url'];
				}
			}
		}
		return (string) ( $release['zipball_url'] ?? '' );
	}

	/**
	 * Objeto de respuesta que espera el flujo de actualización de WordPress.
	 *
	 * @param array  $release Release.
	 * @param string $version Versión remota.
	 * @param string $package URL del paquete (vacío en no_update).
	 * @return object
	 */
	private function result_object( array $release, string $version, string $package = '' ): object {
		return (object) array(
			'id'          => 'github.com/' . self::GH_OWNER . '/' . self::GH_REPO,
			'slug'        => $this->slug,
			'plugin'      => $this->basename,
			'new_version' => $version,
			'url'         => 'https://hazlolisto.com',
			'package'     => $package,
			'tested'      => get_bloginfo( 'version' ),
		);
	}

	/**
	 * Changelog para el modal (cuerpo del release en texto plano → HTML básico).
	 *
	 * @param array $release Release.
	 */
	private function format_changelog( array $release ): string {
		$body = (string) ( $release['body'] ?? '' );
		if ( '' === $body ) {
			return esc_html__( 'Sin notas de versión.', 'hazlolisto-verifactu' );
		}
		return wpautop( esc_html( $body ) );
	}
}
