<?php
/**
 * Cola de pedidos hacia miPOS (como la caja Retail): cada pedido pagado recibe un UUID estable y se envía hasta que
 * miPOS confirma. Reenviar el mismo UUID nunca crea otro comprobante.
 *
 * @package MiPOS_Factura_Electronica
 */

defined( 'ABSPATH' ) || exit;

/** Envío de pedidos, reintentos, estado de Hacienda y panel del pedido. */
final class MiPOS_FE_Pedidos {

	const GRUPO     = 'mipos-fe';
	const LOTE      = 20;
	const DIAS_SEGUIR = 14; // Días que se consulta el estado de Hacienda o una corrección en miPOS.
	const NUNCA       = 315360000; // 10 años: el pedido ya no se revisa solo.

	/** Estados locales. */
	public static function nombres() {
		return array(
			'en_cola'     => __( 'En cola', 'mipos-factura-electronica' ),
			'reintentar'  => __( 'Reintentando', 'mipos-factura-electronica' ),
			'pendiente'   => __( 'Recibido en miPOS, por facturar', 'mipos-factura-electronica' ),
			'facturado'   => __( 'Comprobante emitido', 'mipos-factura-electronica' ),
			'por_asignar' => __( 'Falta asignar productos en miPOS', 'mipos-factura-electronica' ),
			'error'       => __( 'Con error', 'mipos-factura-electronica' ),
			'ignorado'    => __( 'Ignorado en miPOS', 'mipos-factura-electronica' ),
			'omitido'     => __( 'Sin comprobante (no pidió factura)', 'mipos-factura-electronica' ),
		);
	}

	/** Ganchos. */
	public static function iniciar() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'al_cambiar_estado' ), 20, 4 );
		add_action( 'mipos_fe_cola', array( __CLASS__, 'procesar_cola' ) );
		add_action( 'init', array( __CLASS__, 'programar' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'caja' ), 10, 2 );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'acciones' ), 10, 2 );
		add_action( 'woocommerce_order_action_mipos_fe_enviar', array( __CLASS__, 'accion_enviar' ) );
		add_action( 'woocommerce_order_action_mipos_fe_consultar', array( __CLASS__, 'accion_consultar' ) );
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( __CLASS__, 'meta_cpt' ), 10, 2 );
	}

	/**
	 * Pedidos filtrados por metadatos en los dos almacenamientos: HPOS entiende meta_query; el almacenamiento
	 * clásico (entradas) lo ignora y lo recibe por el filtro meta_cpt().
	 *
	 * @param array $args Argumentos de wc_get_orders().
	 * @param array $meta Condiciones de metadatos (formato meta_query).
	 * @return array
	 */
	public static function ordenes( array $args, array $meta ) {
		$args['meta_query']    = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- consultas acotadas por estado.
		$args['mipos_fe_meta'] = $meta;
		return wc_get_orders( $args );
	}

	/**
	 * Almacenamiento clásico: pasa las condiciones de metadatos a WP_Query.
	 *
	 * @param array $consulta Argumentos de WP_Query.
	 * @param array $vars     Argumentos de wc_get_orders().
	 */
	public static function meta_cpt( $consulta, $vars ) {
		if ( ! empty( $vars['mipos_fe_meta'] ) && is_array( $vars['mipos_fe_meta'] ) ) {
			$previo = isset( $consulta['meta_query'] ) && is_array( $consulta['meta_query'] ) ? $consulta['meta_query'] : array();
			$consulta['meta_query'] = $previo ? array( 'relation' => 'AND', $previo, $vars['mipos_fe_meta'] ) : $vars['mipos_fe_meta']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- acotada por estado.
		}
		return $consulta;
	}

	/** Revisión de la cola cada 5 minutos (Action Scheduler de WooCommerce). */
	public static function programar() {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( 'mipos_fe_cola', array(), self::GRUPO ) ) {
			as_schedule_recurring_action( time() + 60, 5 * MINUTE_IN_SECONDS, 'mipos_fe_cola', array(), self::GRUPO );
		}
	}

	/**
	 * Pedido que pasa a un estado pagado elegido en los ajustes: entra a la cola.
	 *
	 * @param int      $id     Pedido.
	 * @param string   $desde  Estado anterior.
	 * @param string   $hacia  Estado nuevo.
	 * @param WC_Order $pedido Pedido.
	 */
	public static function al_cambiar_estado( $id, $desde, $hacia, $pedido ) {
		if ( in_array( $hacia, array( 'cancelled', 'refunded' ), true ) && 'facturado' === $pedido->get_meta( '_mipos_fe_estado', true ) ) {
			$pedido->add_order_note( __( 'miPOS: este pedido ya tiene comprobante electrónico. Para anularlo emita una nota de crédito en miPOS.', 'mipos-factura-electronica' ) );
			return;
		}
		if ( in_array( $hacia, (array) MiPOS_FE_Ajustes::get( 'estados' ), true ) ) {
			self::encolar( $pedido );
		}
	}

	/**
	 * Pone el pedido en la cola (una sola vez: si ya tiene UUID y no está en error, no cambia nada).
	 *
	 * @param WC_Order $pedido Pedido.
	 * @param bool     $forzar Reenviar aunque esté en error (acción manual).
	 */
	public static function encolar( $pedido, $forzar = false ) {
		$estado = (string) $pedido->get_meta( '_mipos_fe_estado', true );
		if ( in_array( $estado, array( 'facturado', 'ignorado' ), true ) || ( '' !== $estado && ! $forzar ) ) {
			return;
		}
		if ( 'factura' === MiPOS_FE_Ajustes::get( 'emitir' ) && ! MiPOS_FE_Checkout::datos( $pedido )['factura'] ) {
			$pedido->update_meta_data( '_mipos_fe_estado', 'omitido' );
			$pedido->save();
			return;
		}
		if ( '' === (string) $pedido->get_meta( '_mipos_fe_uuid', true ) ) {
			$pedido->update_meta_data( '_mipos_fe_uuid', wp_generate_uuid4() );
		}
		$pedido->update_meta_data( '_mipos_fe_estado', 'en_cola' );
		$pedido->update_meta_data( '_mipos_fe_intentos', 0 );
		$pedido->update_meta_data( '_mipos_fe_proximo', 0 );
		$pedido->save();
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'mipos_fe_cola', array(), self::GRUPO, true );
		}
	}

	/** Envía lo pendiente y consulta lo que espera respuesta de Hacienda o una corrección en miPOS. */
	public static function procesar_cola() {
		if ( ! MiPOS_FE_Ajustes::conectado() || ! self::bloquear() ) {
			return;
		}
		try {
			$enviar = self::buscar( array( 'en_cola', 'reintentar', 'pendiente' ), self::LOTE );
			if ( $enviar ) {
				self::enviar( $enviar );
			}
			$seguir = self::buscar( array( 'facturado', 'por_asignar', 'error' ), 50, true );
			if ( $seguir ) {
				self::consultar( $seguir );
			}
		} finally {
			delete_option( 'mipos_fe_cola_bloqueo' );
		}
	}

	/** Una sola revisión a la vez (add_option es atómico); un bloqueo de más de 10 minutos se considera abandonado. */
	private static function bloquear() {
		if ( add_option( 'mipos_fe_cola_bloqueo', time(), '', false ) ) {
			return true;
		}
		if ( (int) get_option( 'mipos_fe_cola_bloqueo' ) < time() - 10 * MINUTE_IN_SECONDS ) {
			update_option( 'mipos_fe_cola_bloqueo', time(), false );
			return true;
		}
		return false;
	}

	/**
	 * Pedidos de la cola listos para su próximo intento.
	 *
	 * @param array $estados  Estados locales.
	 * @param int   $limite   Máximo.
	 * @param bool  $seguir   Solo los que aún se siguen (Hacienda en proceso, por asignar, error en miPOS).
	 * @return WC_Order[]
	 */
	private static function buscar( array $estados, $limite, $seguir = false ) {
		$ahora = time();
		$meta  = array(
			'relation' => 'AND',
			array(
				'key'     => '_mipos_fe_estado',
				'value'   => $estados,
				'compare' => 'IN',
			),
			array(
				'key'     => '_mipos_fe_proximo',
				'value'   => $ahora,
				'compare' => '<=',
				'type'    => 'NUMERIC',
			),
		);
		if ( $seguir ) {
			$meta[] = array(
				'key'     => '_mipos_fe_enviado',
				'value'   => $ahora - self::DIAS_SEGUIR * DAY_IN_SECONDS,
				'compare' => '>=',
				'type'    => 'NUMERIC',
			);
		}
		$pedidos = self::ordenes(
			array(
				'limit'   => $limite * 2,
				'orderby' => 'date',
				'order'   => 'ASC',
				'type'    => 'shop_order',
			),
			$meta
		);
		$out = array();
		foreach ( $pedidos as $p ) {
			if ( $seguir ) {
				if ( 'facturado' === $p->get_meta( '_mipos_fe_estado', true ) && ! in_array( $p->get_meta( '_mipos_fe_hacienda', true ), array( 'procesando', 'enviado', '' ), true ) ) {
					continue;
				}
				if ( 'error' === $p->get_meta( '_mipos_fe_estado', true ) && 'local' === $p->get_meta( '_mipos_fe_origen', true ) ) {
					continue; // error de la tienda: miPOS no tiene el pedido
				}
			}
			$out[] = $p;
			if ( count( $out ) >= $limite ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Envía un lote. Los que no se pueden armar quedan con error local, sin llamar a miPOS.
	 *
	 * @param WC_Order[] $pedidos Pedidos.
	 */
	public static function enviar( array $pedidos ) {
		$cuerpo = array();
		$por_uuid = array();
		foreach ( $pedidos as $p ) {
			$datos = self::armar( $p );
			if ( is_wp_error( $datos ) ) {
				self::anotar( $p, 'error', $datos->get_error_message(), array( 'origen' => 'local', 'proximo' => time() + self::NUNCA ) );
				continue;
			}
			$cuerpo[]                   = $datos;
			$por_uuid[ $datos['uuid'] ] = $p;
		}
		if ( ! $cuerpo ) {
			return;
		}
		$r = MiPOS_FE_API::post( 'pedidos', array( 'pedidos' => $cuerpo ), 60 );
		if ( is_wp_error( $r ) ) {
			$datos = $r->get_error_data();
			foreach ( $por_uuid as $p ) {
				if ( ! empty( $datos['reintentable'] ) ) {
					self::reintentar( $p, $r->get_error_message() );
				} else {
					self::anotar( $p, 'error', $r->get_error_message(), array( 'origen' => 'local', 'proximo' => time() + self::NUNCA ) );
				}
			}
			return;
		}
		foreach ( (array) ( $r['resultados'] ?? array() ) as $res ) {
			$uuid = is_array( $res ) ? (string) ( $res['uuid'] ?? '' ) : '';
			if ( isset( $por_uuid[ $uuid ] ) ) {
				self::aplicar( $por_uuid[ $uuid ], $res, true );
				unset( $por_uuid[ $uuid ] );
			}
		}
		foreach ( $por_uuid as $p ) { // miPOS no devolvió resultado para este pedido
			self::reintentar( $p, __( 'miPOS no confirmó el pedido.', 'mipos-factura-electronica' ) );
		}
	}

	/**
	 * Consulta el estado actual en miPOS (Hacienda, asignaciones o reintentos hechos allá).
	 *
	 * @param WC_Order[] $pedidos Pedidos.
	 */
	public static function consultar( array $pedidos ) {
		$por_uuid = array();
		foreach ( $pedidos as $p ) {
			$por_uuid[ (string) $p->get_meta( '_mipos_fe_uuid', true ) ] = $p;
		}
		$r = MiPOS_FE_API::post( 'consultar', array( 'uuids' => array_keys( $por_uuid ) ) );
		if ( is_wp_error( $r ) ) {
			foreach ( $por_uuid as $p ) {
				$p->update_meta_data( '_mipos_fe_proximo', time() + 15 * MINUTE_IN_SECONDS );
				$p->save();
			}
			return;
		}
		foreach ( (array) ( $r['resultados'] ?? array() ) as $res ) {
			$uuid = is_array( $res ) ? (string) ( $res['uuid'] ?? '' ) : '';
			if ( isset( $por_uuid[ $uuid ] ) && 'desconocido' !== ( $res['estado'] ?? '' ) ) {
				self::aplicar( $por_uuid[ $uuid ], $res, false );
				unset( $por_uuid[ $uuid ] );
			}
		}
		foreach ( $por_uuid as $p ) {
			$p->update_meta_data( '_mipos_fe_proximo', time() + 15 * MINUTE_IN_SECONDS );
			$p->save();
		}
	}

	/**
	 * Guarda la respuesta de miPOS en el pedido.
	 *
	 * @param WC_Order $p       Pedido.
	 * @param array    $res     Resultado de miPOS.
	 * @param bool     $enviado Viene de un envío (no de una consulta).
	 */
	private static function aplicar( $p, array $res, $enviado ) {
		$estado  = (string) ( $res['estado'] ?? '' );
		$mensaje = sanitize_text_field( (string) ( $res['mensaje'] ?? '' ) );
		$extra   = array( 'origen' => 'mipos' );
		if ( $enviado ) {
			$extra['enviado'] = time();
		}
		if ( ! empty( $res['comprobante'] ) && is_array( $res['comprobante'] ) ) {
			$c = $res['comprobante'];
			$extra['comprobante'] = 'factura' === ( $c['tipo'] ?? '' ) ? 'factura' : 'tiquete';
			$extra['consecutivo'] = preg_replace( '/\D/', '', (string) ( $c['consecutivo'] ?? '' ) );
			$extra['clave']       = preg_replace( '/\D/', '', (string) ( $c['clave'] ?? '' ) );
			$extra['hacienda']    = sanitize_key( (string) ( $c['hacienda'] ?? '' ) );
		}
		$extra['faltan'] = isset( $res['faltan'] ) && is_array( $res['faltan'] ) ? wp_json_encode( array_slice( $res['faltan'], 0, 50 ) ) : '';
		switch ( $estado ) {
			case 'facturado':
				$antes = (string) $p->get_meta( '_mipos_fe_hacienda', true );
				$final = ! in_array( $extra['hacienda'] ?? '', array( 'procesando', 'enviado', '' ), true );
				$extra['proximo'] = time() + ( $final ? self::NUNCA : 15 * MINUTE_IN_SECONDS );
				self::anotar( $p, 'facturado', $mensaje, $extra, $antes === ( $extra['hacienda'] ?? '' ) && 'facturado' === $p->get_meta( '_mipos_fe_estado', true ) );
				break;
			case 'pendiente':
				self::reintentar( $p, '' !== $mensaje ? $mensaje : __( 'Recibido en miPOS, por facturar.', 'mipos-factura-electronica' ), 'pendiente', $extra );
				break;
			case 'por_asignar':
			case 'ignorado':
				$extra['proximo'] = time() + ( 'ignorado' === $estado ? self::NUNCA : 15 * MINUTE_IN_SECONDS );
				self::anotar( $p, $estado, $mensaje, $extra, $estado === $p->get_meta( '_mipos_fe_estado', true ) );
				break;
			default: // error
				if ( ! empty( $res['reintentable'] ) ) {
					self::reintentar( $p, $mensaje );
				} else {
					$extra['proximo'] = time() + 15 * MINUTE_IN_SECONDS;
					self::anotar( $p, 'error', $mensaje, $extra, 'error' === $p->get_meta( '_mipos_fe_estado', true ) && $mensaje === $p->get_meta( '_mipos_fe_mensaje', true ) );
				}
		}
	}

	/**
	 * Otro intento más tarde: 1, 2, 4… minutos, hasta una hora.
	 *
	 * @param WC_Order $p       Pedido.
	 * @param string   $mensaje Motivo.
	 * @param string   $estado  reintentar|pendiente.
	 * @param array    $extra   Datos de miPOS.
	 */
	private static function reintentar( $p, $mensaje, $estado = 'reintentar', array $extra = array() ) {
		$n = (int) $p->get_meta( '_mipos_fe_intentos', true ) + 1;
		$p->update_meta_data( '_mipos_fe_intentos', $n );
		$p->update_meta_data( '_mipos_fe_proximo', time() + min( HOUR_IN_SECONDS, MINUTE_IN_SECONDS * ( 2 ** min( $n - 1, 6 ) ) ) );
		self::anotar( $p, $estado, $mensaje, $extra, $estado === $p->get_meta( '_mipos_fe_estado', true ) );
	}

	/**
	 * Guarda estado y datos; agrega una nota al pedido cuando el estado cambia.
	 *
	 * @param WC_Order $p        Pedido.
	 * @param string   $estado   Estado local.
	 * @param string   $mensaje  Mensaje.
	 * @param array    $extra    Otros metadatos (sin el prefijo _mipos_fe_).
	 * @param bool     $sin_nota No agregar nota (no hubo cambio).
	 */
	private static function anotar( $p, $estado, $mensaje, array $extra = array(), $sin_nota = false ) {
		$p->update_meta_data( '_mipos_fe_estado', $estado );
		$p->update_meta_data( '_mipos_fe_mensaje', mb_substr( (string) $mensaje, 0, 500 ) );
		foreach ( $extra as $k => $v ) {
			$p->update_meta_data( '_mipos_fe_' . $k, $v );
		}
		$p->save();
		if ( $sin_nota ) {
			return;
		}
		$nombres = self::nombres();
		$texto   = 'miPOS: ' . ( isset( $nombres[ $estado ] ) ? $nombres[ $estado ] : $estado );
		if ( 'facturado' === $estado && ! empty( $extra['consecutivo'] ) ) {
			$texto .= ' · ' . ( 'factura' === ( $extra['comprobante'] ?? '' ) ? __( 'Factura', 'mipos-factura-electronica' ) : __( 'Tiquete', 'mipos-factura-electronica' ) ) . ' ' . $extra['consecutivo'];
			if ( ! empty( $extra['hacienda'] ) ) {
				$texto .= ' · ' . self::hacienda( $extra['hacienda'] );
			}
		}
		if ( '' !== (string) $mensaje ) {
			$texto .= ' · ' . $mensaje;
		}
		$p->add_order_note( $texto );
	}

	/**
	 * Estado de Hacienda legible.
	 *
	 * @param string $h Estado.
	 */
	public static function hacienda( $h ) {
		$n = array(
			'procesando' => __( 'Hacienda: procesando', 'mipos-factura-electronica' ),
			'enviado'    => __( 'Hacienda: esperando respuesta', 'mipos-factura-electronica' ),
			'aceptado'   => __( 'Aceptado por Hacienda', 'mipos-factura-electronica' ),
			'rechazado'  => __( 'Rechazado por Hacienda', 'mipos-factura-electronica' ),
			'anulado'    => __( 'Anulado', 'mipos-factura-electronica' ),
			'error'      => __( 'Error en el documento', 'mipos-factura-electronica' ),
		);
		return isset( $n[ $h ] ) ? $n[ $h ] : $h;
	}

	/* ---------------- armado del pedido ---------------- */

	/**
	 * Número decimal como texto (lo que espera miPOS).
	 *
	 * @param mixed $n   Número.
	 * @param int   $dec Decimales.
	 */
	public static function dec( $n, $dec = 6 ) {
		$t = number_format( round( (float) $n, $dec ), $dec, '.', '' );
		$t = rtrim( rtrim( $t, '0' ), '.' );
		return ( '' === $t || '-0' === $t ) ? '0' : $t;
	}

	/**
	 * Pedido de WooCommerce → pedido para miPOS. Montos de línea antes y después de descuentos (cupones, rebajas).
	 *
	 * @param WC_Order $p Pedido.
	 * @return array|WP_Error
	 */
	public static function armar( $p ) {
		$moneda = $p->get_currency();
		if ( ! in_array( $moneda, array( 'CRC', 'USD' ), true ) ) {
			/* translators: %s: currency code. */
			return new WP_Error( 'mipos_fe_moneda', sprintf( __( 'miPOS solo factura en colones o dólares; el pedido está en %s.', 'mipos-factura-electronica' ), $moneda ) );
		}
		$uuid = (string) $p->get_meta( '_mipos_fe_uuid', true );
		if ( '' === $uuid ) {
			$uuid = wp_generate_uuid4();
			$p->update_meta_data( '_mipos_fe_uuid', $uuid );
			$p->save();
		}
		// Sin IVA calculado por WooCommerce y con la opción «precios con IVA», los montos ya traen el IVA.
		$incluido = 'incluido' === MiPOS_FE_Ajustes::get( 'iva' ) && (float) $p->get_total_tax() <= 0;

		$lineas = array();
		foreach ( $p->get_items( 'line_item' ) as $item ) {
			$cant = (float) $item->get_quantity();
			if ( $cant <= 0 ) {
				continue;
			}
			$prod   = $item->get_product();
			$sku    = $prod ? (string) $prod->get_sku() : '';
			$barras = $prod && method_exists( $prod, 'get_global_unique_id' ) ? (string) $prod->get_global_unique_id() : '';
			$sub    = (float) $item->get_subtotal();
			$tot    = (float) $item->get_total();
			if ( $tot > $sub ) { // algunos plugins suben el precio después; no es un descuento
				$sub = $tot;
			}
			$lineas[] = array(
				'sku'             => $sku,
				'barras'          => $barras,
				'producto_tienda' => (int) $item->get_variation_id() ? (int) $item->get_variation_id() : (int) $item->get_product_id(),
				'cabys'           => MiPOS_FE_Cabys::de_producto( $prod ),
				'nombre'          => wp_strip_all_tags( $item->get_name() ),
				'cantidad'        => self::dec( $cant, 3 ),
				'subtotal'        => self::dec( $sub ),
				'total'           => self::dec( max( 0, $tot ) ),
				'impuesto'        => self::dec( $item->get_total_tax() ),
			);
		}
		if ( ! $lineas ) {
			return new WP_Error( 'mipos_fe_vacio', __( 'El pedido no tiene productos.', 'mipos-factura-electronica' ) );
		}
		$envio = array();
		foreach ( $p->get_items( 'shipping' ) as $s ) {
			if ( (float) $s->get_total() > 0 ) {
				$envio[] = array(
					'nombre'   => wp_strip_all_tags( $s->get_name() ),
					'total'    => self::dec( $s->get_total() ),
					'impuesto' => self::dec( $s->get_total_tax() ),
				);
			}
		}
		$cargos = array();
		foreach ( $p->get_items( 'fee' ) as $f ) {
			if ( 0.0 !== (float) $f->get_total() ) {
				$cargos[] = array(
					'nombre'   => wp_strip_all_tags( $f->get_name() ),
					'total'    => self::dec( $f->get_total() ),
					'impuesto' => self::dec( $f->get_total_tax() ),
				);
			}
		}
		$d       = MiPOS_FE_Checkout::datos( $p );
		$nombre  = trim( $p->get_billing_first_name() . ' ' . $p->get_billing_last_name() );
		$empresa = trim( $p->get_billing_company() );
		if ( $d['factura'] ) {
			$ok = MiPOS_FE_Checkout::validar( $d['tipo'], $d['cedula'] );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		$creado = $p->get_date_paid() ? $p->get_date_paid() : $p->get_date_created();
		return array(
			'uuid'                => $uuid,
			'pedido'              => (string) $p->get_id(),
			'numero'              => (string) $p->get_order_number(),
			'creado'              => $creado ? $creado->format( DATE_ATOM ) : gmdate( DATE_ATOM ),
			'moneda'              => $moneda,
			'impuestos_incluidos' => $incluido,
			'total'               => self::dec( $p->get_total() ),
			'metodo_pago'         => wp_strip_all_tags( $p->get_payment_method_title() ),
			'cliente'             => array(
				'nombre'       => '' !== $nombre ? $nombre : $empresa,
				'correo'       => (string) $p->get_billing_email(),
				'telefono'     => (string) $p->get_billing_phone(),
				'factura'      => $d['factura'],
				'tipo'         => $d['factura'] ? $d['tipo'] : '',
				'cedula'       => $d['factura'] ? $d['cedula'] : '',
				'razon_social' => $d['factura'] && '' !== $empresa ? $empresa : '',
			),
			'lineas'              => $lineas,
			'envio'               => $envio,
			'cargos'              => $cargos,
		);
	}

	/* ---------------- administración del pedido ---------------- */

	/**
	 * Caja «miPOS» en la pantalla del pedido (HPOS y entradas clásicas).
	 *
	 * @param string $tipo  Pantalla.
	 * @param mixed  $obj   Pedido o post.
	 */
	public static function caja( $tipo, $obj ) {
		$pantalla = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'mipos-fe', __( 'Factura electrónica miPOS', 'mipos-factura-electronica' ), array( __CLASS__, 'pintar_caja' ), $pantalla, 'side', 'high' );
	}

	/**
	 * Contenido de la caja.
	 *
	 * @param mixed $obj Pedido o post.
	 */
	public static function pintar_caja( $obj ) {
		$p = $obj instanceof WC_Order ? $obj : wc_get_order( $obj->ID );
		if ( ! $p ) {
			return;
		}
		$estado  = (string) $p->get_meta( '_mipos_fe_estado', true );
		$nombres = self::nombres();
		$d       = MiPOS_FE_Checkout::datos( $p );
		echo '<p><strong>' . esc_html__( 'Pidió factura:', 'mipos-factura-electronica' ) . '</strong> ' . ( $d['factura'] ? esc_html( __( 'Sí', 'mipos-factura-electronica' ) . ' · ' . $d['tipo'] . ' ' . $d['cedula'] ) : esc_html__( 'No (tiquete)', 'mipos-factura-electronica' ) ) . '</p>';
		if ( '' === $estado ) {
			echo '<p>' . esc_html__( 'Aún no se envía a miPOS. Se envía al pasar a un estado pagado de los ajustes, o con la acción «Enviar a miPOS».', 'mipos-factura-electronica' ) . '</p>';
			return;
		}
		echo '<p><strong>' . esc_html__( 'Estado:', 'mipos-factura-electronica' ) . '</strong> ' . esc_html( isset( $nombres[ $estado ] ) ? $nombres[ $estado ] : $estado ) . '</p>';
		$cons = (string) $p->get_meta( '_mipos_fe_consecutivo', true );
		if ( '' !== $cons ) {
			$tipo = 'factura' === $p->get_meta( '_mipos_fe_comprobante', true ) ? __( 'Factura electrónica', 'mipos-factura-electronica' ) : __( 'Tiquete electrónico', 'mipos-factura-electronica' );
			echo '<p><strong>' . esc_html( $tipo ) . '</strong><br><code>' . esc_html( $cons ) . '</code></p>';
			$clave = (string) $p->get_meta( '_mipos_fe_clave', true );
			if ( '' !== $clave ) {
				echo '<p><strong>' . esc_html__( 'Clave:', 'mipos-factura-electronica' ) . '</strong><br><code style="word-break:break-all">' . esc_html( $clave ) . '</code></p>';
			}
			echo '<p>' . esc_html( self::hacienda( (string) $p->get_meta( '_mipos_fe_hacienda', true ) ) ) . '</p>';
		}
		$msg = (string) $p->get_meta( '_mipos_fe_mensaje', true );
		if ( '' !== $msg && 'facturado' !== $estado ) {
			echo '<p class="description">' . esc_html( $msg ) . '</p>';
		}
		$faltan = json_decode( (string) $p->get_meta( '_mipos_fe_faltan', true ), true );
		if ( 'por_asignar' === $estado && is_array( $faltan ) && $faltan ) {
			echo '<p>' . esc_html__( 'SKU sin producto en miPOS (asígnelos en miPOS › Configuración › WooCommerce o use el código de miPOS como SKU):', 'mipos-factura-electronica' ) . '</p><ul>';
			foreach ( $faltan as $f ) {
				echo '<li><code>' . esc_html( (string) ( $f['sku'] ?? '' ) ) . '</code> ' . esc_html( (string) ( $f['nombre'] ?? '' ) ) . '</li>';
			}
			echo '</ul>';
		}
	}

	/**
	 * Acciones del pedido.
	 *
	 * @param array    $acciones Acciones.
	 * @param WC_Order $pedido   Pedido.
	 */
	public static function acciones( $acciones, $pedido = null ) {
		$estado = $pedido ? (string) $pedido->get_meta( '_mipos_fe_estado', true ) : '';
		if ( ! in_array( $estado, array( 'facturado', 'ignorado' ), true ) ) {
			$acciones['mipos_fe_enviar'] = __( 'miPOS: enviar el pedido ahora', 'mipos-factura-electronica' );
		}
		if ( '' !== $estado && 'omitido' !== $estado ) {
			$acciones['mipos_fe_consultar'] = __( 'miPOS: consultar el estado', 'mipos-factura-electronica' );
		}
		return $acciones;
	}

	/**
	 * Enviar ahora (también corrige: los datos del pedido reemplazan los de miPOS si aún no se facturó).
	 *
	 * @param WC_Order $pedido Pedido.
	 */
	public static function accion_enviar( $pedido ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		if ( 'omitido' === $pedido->get_meta( '_mipos_fe_estado', true ) ) {
			$pedido->delete_meta_data( '_mipos_fe_estado' ); // el administrador pide el comprobante igual
		}
		$pedido->update_meta_data( '_mipos_fe_proximo', 0 );
		$pedido->update_meta_data( '_mipos_fe_estado', 'en_cola' );
		$pedido->save();
		self::enviar( array( $pedido ) );
	}

	/**
	 * Consultar ahora.
	 *
	 * @param WC_Order $pedido Pedido.
	 */
	public static function accion_consultar( $pedido ) {
		if ( current_user_can( 'edit_shop_orders' ) ) {
			self::consultar( array( $pedido ) );
		}
	}
}
