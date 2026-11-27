<?php
/**
 * Ajustes del plugin (una sola opción, sin cargar en cada página).
 *
 * @package MiPOS_Factura_Electronica
 */

defined( 'ABSPATH' ) || exit;

/** Lectura y saneamiento de los ajustes. */
final class MiPOS_FE_Ajustes {

	const OPCION  = 'mipos_fe_ajustes';
	const DOMINIO = 'mipos.co.cr';

	/** Valores por defecto. */
	public static function defecto() {
		return array(
			'url'          => '',
			'token'        => '',
			'emitir'       => 'todos',      // todos: tiquete o factura; factura: solo si el cliente pide factura.
			'estados'      => array( 'processing', 'completed' ),
			'iva'          => 'wc',         // wc: WooCommerce calcula el IVA; incluido: los precios ya traen IVA (sin impuestos en WooCommerce).
			'campos'       => 'si',         // Mostrar «¿Desea factura electrónica?» en el checkout.
			'sync_precio'  => 'si',
			'sync_stock'   => 'si',
			'sync_minutos' => 15,
			'cabys'        => '',           // CAByS por defecto para productos cuyo SKU no existe en miPOS.
		);
	}

	/** Todos los ajustes con sus valores por defecto. */
	public static function todos() {
		$guardados = get_option( self::OPCION, array() );
		return wp_parse_args( is_array( $guardados ) ? $guardados : array(), self::defecto() );
	}

	/**
	 * Un ajuste.
	 *
	 * @param string $clave Nombre del ajuste.
	 * @return mixed
	 */
	public static function get( $clave ) {
		$todos = self::todos();
		return isset( $todos[ $clave ] ) ? $todos[ $clave ] : null;
	}

	/** ¿Hay dirección y token para conectarse con miPOS? */
	public static function conectado() {
		return '' !== self::get( 'url' ) && '' !== self::get( 'token' );
	}

	/**
	 * Sanea lo que llega del formulario. Un token vacío conserva el guardado.
	 *
	 * @param mixed $entrada Datos del formulario.
	 * @return array
	 */
	public static function sanear( $entrada ) {
		$actual  = self::todos();
		$entrada = is_array( $entrada ) ? $entrada : array();
		$salida  = self::defecto();

		$url = self::url_de( isset( $entrada['subdominio'] ) ? $entrada['subdominio'] : ( isset( $entrada['url'] ) ? $entrada['url'] : '' ) );
		if ( is_wp_error( $url ) ) {
			add_settings_error( self::OPCION, 'mipos_fe_url', $url->get_error_message() );
			$url = $actual['url'];
		}
		$salida['url'] = $url;

		$token = isset( $entrada['token'] ) ? trim( sanitize_text_field( (string) $entrada['token'] ) ) : '';
		if ( '' === $token ) {
			$token = $actual['token'];
		} elseif ( ! preg_match( '/^mpw_[A-Za-z0-9_-]{40,64}$/', $token ) ) {
			add_settings_error( self::OPCION, 'mipos_fe_token', __( 'El token no tiene el formato de miPOS (empieza con «mpw_»). Cópielo completo desde miPOS › Configuración › WooCommerce.', 'mipos-factura-electronica' ) );
			$token = $actual['token'];
		}
		$salida['token'] = $token;

		$salida['emitir'] = isset( $entrada['emitir'] ) && 'factura' === $entrada['emitir'] ? 'factura' : 'todos';
		$salida['iva']    = isset( $entrada['iva'] ) && 'incluido' === $entrada['iva'] ? 'incluido' : 'wc';

		$cabys = isset( $entrada['cabys'] ) ? preg_replace( '/\D/', '', (string) $entrada['cabys'] ) : '';
		if ( '' !== $cabys && 13 !== strlen( $cabys ) ) {
			add_settings_error( self::OPCION, 'mipos_fe_cabys', __( 'El CAByS tiene 13 dígitos.', 'mipos-factura-electronica' ) );
			$cabys = $actual['cabys'];
		}
		$salida['cabys'] = $cabys;

		$validos = array_keys( self::estados_disponibles() );
		$estados = isset( $entrada['estados'] ) && is_array( $entrada['estados'] ) ? array_map( 'sanitize_key', $entrada['estados'] ) : array();
		$estados = array_values( array_intersect( $estados, $validos ) );
		$salida['estados'] = $estados ? $estados : array( 'completed' );

		foreach ( array( 'campos', 'sync_precio', 'sync_stock' ) as $k ) {
			$salida[ $k ] = ! empty( $entrada[ $k ] ) ? 'si' : 'no';
		}
		$minutos = isset( $entrada['sync_minutos'] ) ? absint( $entrada['sync_minutos'] ) : 15;
		$salida['sync_minutos'] = in_array( $minutos, array( 5, 15, 30, 60 ), true ) ? $minutos : 15;
		return $salida;
	}

	/**
	 * Dirección de miPOS a partir de lo escrito: el subdominio («miempresa» → https://miempresa.mipos.co.cr). También
	 * acepta la dirección completa (se toma el subdominio) o, para pruebas en la misma máquina, http://localhost….
	 *
	 * @param mixed $v Lo escrito.
	 * @return string|WP_Error
	 */
	public static function url_de( $v ) {
		$v = strtolower( trim( sanitize_text_field( (string) $v ) ) );
		if ( '' === $v ) {
			return '';
		}
		if ( false !== strpos( $v, '://' ) ) {
			$host = (string) wp_parse_url( $v, PHP_URL_HOST );
			if ( self::es_local( $v ) ) {
				return untrailingslashit( preg_replace( '#/(api/woocommerce.*)?$#', '', esc_url_raw( $v, array( 'http', 'https' ) ) ) );
			}
			$v = $host;
		}
		$v = preg_replace( '/\.' . preg_quote( self::DOMINIO, '/' ) . '\.?$/', '', trim( $v, './ ' ) );
		if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $v ) ) {
			return new WP_Error( 'mipos_fe_url', __( 'Escriba solo el subdominio de miPOS (letras, números y guiones), por ejemplo «miempresa».', 'mipos-factura-electronica' ) );
		}
		return 'https://' . $v . '.' . self::DOMINIO;
	}

	/** Lo que se muestra en el campo: el subdominio, o la dirección completa si no es de mipos.co.cr (pruebas). */
	public static function subdominio() {
		$url = (string) self::get( 'url' );
		if ( preg_match( '#^https://([a-z0-9-]+)\.' . preg_quote( self::DOMINIO, '#' ) . '$#', $url, $m ) ) {
			return $m[1];
		}
		return $url;
	}

	/** Estados del pedido que pueden disparar la emisión (pagados). */
	public static function estados_disponibles() {
		$todos = wc_get_order_statuses();
		$out   = array();
		foreach ( wc_get_is_paid_statuses() as $estado ) {
			$k = 'wc-' . $estado;
			if ( isset( $todos[ $k ] ) ) {
				$out[ $estado ] = $todos[ $k ];
			}
		}
		return $out;
	}

	/**
	 * Permite http:// solo para pruebas en la misma máquina.
	 *
	 * @param string $url Dirección.
	 */
	private static function es_local( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return in_array( $host, array( 'localhost', '127.0.0.1', 'host.docker.internal' ), true );
	}
}
