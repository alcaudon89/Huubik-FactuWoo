<?php
/**
 * Cliente HTTP de la API M2M de HazloListo (OAuth2 client_credentials).
 *
 * @package HazloListo\VeriFactu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Encapsula la autenticación y las llamadas a los endpoints que usa el plugin.
 */
class HLVF_Api_Client {

	private const TOKEN_TRANSIENT = 'hlvf_access_token';

	private string $base;
	private string $client_id;
	private string $client_secret;

	public function __construct() {
		$this->base          = rtrim( (string) HLVF_Settings::get( 'api_base_url', 'https://api.hazlolisto.com' ), '/' );
		$this->client_id     = trim( (string) HLVF_Settings::get( 'client_id' ) );
		$this->client_secret = (string) HLVF_Settings::get( 'client_secret' );
	}

	/**
	 * Devuelve un access token válido (cacheado) o un WP_Error.
	 *
	 * @param bool $force Ignora la caché y re-pide el token.
	 * @return string|WP_Error
	 */
	public function get_token( bool $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::TOKEN_TRANSIENT );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		if ( '' === $this->client_id || '' === $this->client_secret ) {
			return new WP_Error( 'hlvf_no_credentials', __( 'Faltan credenciales de la API.', 'hazlolisto-verifactu' ) );
		}

		$response = wp_remote_post(
			$this->base . '/v1/oauth/token',
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'grant_type'    => 'client_credentials',
						'client_id'     => $this->client_id,
						'client_secret' => $this->client_secret,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== (int) $code || empty( $data['access_token'] ) ) {
			return new WP_Error( 'hlvf_token_failed', $this->error_message( $data, $code ) );
		}

		$ttl = max( 60, (int) ( $data['expires_in'] ?? 3600 ) - 60 );
		set_transient( self::TOKEN_TRANSIENT, $data['access_token'], $ttl );

		return $data['access_token'];
	}

	/**
	 * Petición autenticada. Reintenta una vez con token fresco si recibe 401.
	 *
	 * @param string     $method GET|POST|PUT.
	 * @param string     $path   Ruta a partir de la base (empieza por /).
	 * @param array|null $body   Cuerpo a serializar como JSON.
	 * @param bool       $retry  Uso interno.
	 * @return array|WP_Error Cuerpo decodificado o error.
	 */
	public function request( string $method, string $path, ?array $body = null, bool $retry = true ) {
		$token = $this->get_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $this->base . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 401 === $code && $retry ) {
			delete_transient( self::TOKEN_TRANSIENT );
			return $this->request( $method, $path, $body, false );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'hlvf_http_' . $code, $this->error_message( $data, $code ), array( 'status' => $code ) );
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Upsert de cliente por id externo. Devuelve el cuerpo (incluye erp_id).
	 *
	 * @param string $id_externo Clave del cliente en la tienda.
	 * @param array  $data       ClientUpsertIn.
	 * @return array|WP_Error
	 */
	public function upsert_client( string $id_externo, array $data ) {
		$origen = rawurlencode( (string) HLVF_Settings::get( 'origen', 'woocommerce' ) );
		return $this->request( 'PUT', '/v1/clients/external/' . $origen . '/' . rawurlencode( $id_externo ), $data );
	}

	/**
	 * Catálogo de tipos de impuesto (cacheado 1 h).
	 *
	 * @return array|WP_Error
	 */
	public function get_impuestos() {
		$cached = get_transient( 'hlvf_impuestos' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$data = $this->request( 'GET', '/v1/impuestos' );
		if ( ! is_wp_error( $data ) ) {
			set_transient( 'hlvf_impuestos', $data, HOUR_IN_SECONDS );
		}
		return $data;
	}

	/**
	 * Crea una factura en borrador.
	 *
	 * @param array $payload FacturaCreate.
	 * @return array|WP_Error
	 */
	public function create_factura( array $payload ) {
		return $this->request( 'POST', '/v1/facturas', $payload );
	}

	/**
	 * Emite una factura (asigna número, dispara VeriFactu y auto-envío).
	 *
	 * @param string $factura_id UUID.
	 * @return array|WP_Error
	 */
	public function emitir( string $factura_id ) {
		return $this->request( 'POST', '/v1/facturas/' . rawurlencode( $factura_id ) . '/emitir' );
	}

	/**
	 * Crea una rectificativa (abono) de una factura.
	 *
	 * @param string $factura_id UUID de la factura original.
	 * @param array  $payload    RectificarIn.
	 * @return array|WP_Error
	 */
	public function rectificar( string $factura_id, array $payload ) {
		return $this->request( 'POST', '/v1/facturas/' . rawurlencode( $factura_id ) . '/rectificar', $payload );
	}

	/**
	 * Genera un enlace público firmado al PDF de la factura.
	 *
	 * @param string $factura_id UUID.
	 * @return array|WP_Error {token, url, expira_at}.
	 */
	public function enlace_pdf( string $factura_id ) {
		return $this->request( 'POST', '/v1/facturas/' . rawurlencode( $factura_id ) . '/enlace-pdf' );
	}

	/**
	 * Descarga el PDF de la factura en bruto (bytes). Reintenta una vez con token fresco si recibe 401.
	 *
	 * @param string $factura_id UUID.
	 * @param bool   $retry      Uso interno.
	 * @return string|WP_Error Bytes del PDF o error.
	 */
	public function get_pdf( string $factura_id, bool $retry = true ) {
		$token = $this->get_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$response = wp_remote_get(
			$this->base . '/v1/facturas/' . rawurlencode( $factura_id ) . '/pdf',
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/pdf',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code && $retry ) {
			delete_transient( self::TOKEN_TRANSIENT );
			return $this->get_pdf( $factura_id, false );
		}
		if ( $code < 200 || $code >= 300 ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			return new WP_Error( 'hlvf_http_' . $code, $this->error_message( $data, $code ) );
		}

		$body = wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return new WP_Error( 'hlvf_empty_pdf', __( 'El PDF descargado llegó vacío.', 'hazlolisto-verifactu' ) );
		}
		return $body;
	}

	/**
	 * Extrae un mensaje legible del cuerpo de error de la API.
	 *
	 * @param mixed $data Cuerpo decodificado.
	 * @param mixed $code Código HTTP.
	 */
	private function error_message( $data, $code ): string {
		if ( is_array( $data ) && isset( $data['detail'] ) ) {
			$detail = $data['detail'];
			if ( is_string( $detail ) ) {
				return $detail;
			}
			if ( is_array( $detail ) ) {
				$first = reset( $detail );
				if ( is_array( $first ) && isset( $first['msg'] ) ) {
					return (string) $first['msg'];
				}
				return wp_json_encode( $detail );
			}
		}
		/* translators: %s: HTTP status code */
		return sprintf( __( 'Error HTTP %s', 'hazlolisto-verifactu' ), (string) $code );
	}
}
