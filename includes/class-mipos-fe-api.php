<?php
/**
 * Cliente HTTP del API de miPOS (api/woocommerce/).
 *
 * @package MiPOS_Factura_Electronica
 */

defined( 'ABSPATH' ) || exit;

/** Llamadas al API de miPOS. */
final class MiPOS_FE_API {

	/**
	 * POST JSON a una acción del API.
	 *
	 * @param string $accion estado|catalogo|pedidos|consultar.
	 * @param array  $cuerpo Datos de la acción.
	 * @param int    $espera Segundos de espera.
	 * @return array|WP_Error Respuesta decodificada. Un WP_Error trae data['reintentable'].
	 */
	public static function post( $accion, array $cuerpo = array(), $espera = 30 ) {
		if ( ! MiPOS_FE_Ajustes::conectado() ) {
			return new WP_Error( 'mipos_fe_sin_conexion', __( 'Falta el subdominio de miPOS o el token (miPOS › Ajustes).', 'mipos-factura-electronica' ), array( 'reintentable' => false ) );
		}
		$url    = MiPOS_FE_Ajustes::get( 'url' ) . '/api/woocommerce/index.php?accion=' . rawurlencode( $accion );
		$cuerpo = array_merge(
			array(
				'version' => 1,
				'tienda'  => home_url( '/' ),
			),
			$cuerpo
		);
		$resp = wp_remote_post(
			$url,
			array(
				'timeout'     => $espera,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . MiPOS_FE_Ajustes::get( 'token' ),
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'        => wp_json_encode( $cuerpo ),
				'user-agent'  => 'miPOS-WooCommerce/' . MIPOS_FE_VERSION . '; ' . home_url( '/' ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return new WP_Error(
				'mipos_fe_red',
				/* translators: %s: error message. */
				sprintf( __( 'No se pudo conectar con miPOS: %s', 'mipos-factura-electronica' ), $resp->get_error_message() ),
				array( 'reintentable' => true )
			);
		}
		$codigo = (int) wp_remote_retrieve_response_code( $resp );
		$datos  = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( 200 === $codigo && is_array( $datos ) ) {
			return $datos;
		}
		$mensaje = is_array( $datos ) && isset( $datos['error'] ) ? sanitize_text_field( (string) $datos['error'] )
			/* translators: %d: HTTP status code. */
			: sprintf( __( 'miPOS respondió con el código %d.', 'mipos-factura-electronica' ), $codigo );
		// 401/403/404/400: hay que corregir algo; 5xx, 429 y sin respuesta: se reintenta después.
		$reintentable = 0 === $codigo || 429 === $codigo || $codigo >= 500;
		return new WP_Error( 'mipos_fe_http_' . $codigo, $mensaje, array( 'reintentable' => $reintentable, 'codigo' => $codigo ) );
	}
}
