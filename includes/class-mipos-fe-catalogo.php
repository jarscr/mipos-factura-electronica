<?php
/**
 * miPOS manda en el catálogo: precio y existencias de los productos de la tienda cuyo SKU (o código de barras) es un
 * producto de miPOS. No crea, borra ni despublica productos, y no toca el precio rebajado.
 *
 * @package MiPOS_Factura_Electronica
 */

defined( 'ABSPATH' ) || exit;

/** Sincronización de precios y existencias. */
final class MiPOS_FE_Catalogo {

	const LOTE = 200;
	const LOG  = 300; // Cambios que se guardan para el listado del catálogo.

	/** Ganchos. */
	public static function iniciar() {
		add_action( 'mipos_fe_catalogo', array( __CLASS__, 'sincronizar' ) );
		add_action( 'init', array( __CLASS__, 'programar' ) );
	}

	/** Programa (o reprograma, si cambió el intervalo) la sincronización. */
	public static function programar() {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return;
		}
		$activa  = MiPOS_FE_Ajustes::conectado() && ( 'si' === MiPOS_FE_Ajustes::get( 'sync_precio' ) || 'si' === MiPOS_FE_Ajustes::get( 'sync_stock' ) );
		$minutos = (int) MiPOS_FE_Ajustes::get( 'sync_minutos' );
		$actual  = (int) get_option( 'mipos_fe_catalogo_intervalo', 0 );
		if ( ! $activa || $actual !== $minutos ) {
			as_unschedule_all_actions( 'mipos_fe_catalogo', array(), MiPOS_FE_Pedidos::GRUPO );
			delete_option( 'mipos_fe_catalogo_intervalo' );
		}
		if ( $activa && ! as_has_scheduled_action( 'mipos_fe_catalogo', array(), MiPOS_FE_Pedidos::GRUPO ) ) {
			as_schedule_recurring_action( time() + 120, $minutos * MINUTE_IN_SECONDS, 'mipos_fe_catalogo', array(), MiPOS_FE_Pedidos::GRUPO );
			update_option( 'mipos_fe_catalogo_intervalo', $minutos, false );
		}
	}

	/**
	 * Recorre los SKU de la tienda por lotes y aplica lo que dice miPOS.
	 *
	 * @return array Resumen {revisados, actualizados, sin_producto, otra_moneda, error}.
	 */
	public static function sincronizar() {
		$res = array(
			'fecha'        => time(),
			'revisados'    => 0,
			'actualizados' => 0,
			'sin_producto' => 0,
			'otra_moneda'  => 0,
			'error'        => '',
			'sin_lista'    => array(),
		);
		$cambios = array();
		$precio = 'si' === MiPOS_FE_Ajustes::get( 'sync_precio' );
		$stock  = 'si' === MiPOS_FE_Ajustes::get( 'sync_stock' );
		if ( ! MiPOS_FE_Ajustes::conectado() || ( ! $precio && ! $stock ) ) {
			return $res;
		}
		$pendiente = self::cantidades_en_cola();
		$moneda    = get_woocommerce_currency();
		$con_iva   = wc_prices_include_tax() || 'incluido' === MiPOS_FE_Ajustes::get( 'iva' );
		$desde     = 0;
		do {
			$lote = self::skus( $desde, self::LOTE );
			if ( ! $lote ) {
				break;
			}
			$desde = (int) end( $lote )['id'];
			$codigos = array();
			foreach ( $lote as $f ) {
				$codigos[] = $f['sku'];
			}
			$r = MiPOS_FE_API::post( 'catalogo', array( 'codigos' => array_values( array_unique( $codigos ) ) ), 45 );
			if ( is_wp_error( $r ) ) {
				$res['error'] = $r->get_error_message();
				break;
			}
			$por_codigo = array();
			foreach ( (array) ( $r['productos'] ?? array() ) as $m ) {
				if ( ! is_array( $m ) ) {
					continue;
				}
				$por_codigo[ strtolower( (string) $m['codigo'] ) ] = $m;
				if ( '' !== (string) ( $m['barras'] ?? '' ) && ! isset( $por_codigo[ strtolower( (string) $m['barras'] ) ] ) ) {
					$por_codigo[ strtolower( (string) $m['barras'] ) ] = $m;
				}
			}
			foreach ( $lote as $f ) {
				++$res['revisados'];
				$m = isset( $por_codigo[ strtolower( $f['sku'] ) ] ) ? $por_codigo[ strtolower( $f['sku'] ) ] : null;
				if ( ! $m ) {
					++$res['sin_producto'];
					if ( count( $res['sin_lista'] ) < 200 ) {
						$res['sin_lista'][] = array(
							'id'  => (int) $f['id'],
							'sku' => (string) $f['sku'],
						);
					}
					continue;
				}
				$prod = wc_get_product( $f['id'] );
				if ( ! $prod ) {
					continue;
				}
				$cambio       = false;
				$precio_antes = (string) $prod->get_regular_price( 'edit' );
				$stock_antes  = $prod->get_manage_stock( 'edit' ) ? $prod->get_stock_quantity( 'edit' ) : null;
				if ( $precio ) {
					if ( ( $m['moneda'] ?? 'CRC' ) !== $moneda ) {
						++$res['otra_moneda'];
					} else {
						$nuevo = wc_format_decimal( $con_iva ? $m['precio_iva'] : $m['precio'], wc_get_price_decimals() );
						if ( (float) $nuevo > 0 && wc_format_decimal( $prod->get_regular_price( 'edit' ), wc_get_price_decimals() ) !== $nuevo ) {
							$prod->set_regular_price( $nuevo );
							$cambio = true;
						}
					}
				}
				if ( $stock && ! empty( $m['control_inventario'] ) ) {
					$cant = wc_stock_amount( max( 0, (float) $m['existencia'] - ( isset( $pendiente[ $f['id'] ] ) ? $pendiente[ $f['id'] ] : 0 ) ) );
					if ( ! $prod->get_manage_stock( 'edit' ) ) {
						$prod->set_manage_stock( true );
						$cambio = true;
					}
					if ( (float) $prod->get_stock_quantity( 'edit' ) !== (float) $cant ) {
						$prod->set_stock_quantity( $cant );
						$cambio = true;
					}
				}
				if ( $cambio ) {
					$prod->save();
					++$res['actualizados'];
					$cambios[] = array(
						'fecha'        => time(),
						'id'           => (int) $f['id'],
						'sku'          => (string) $f['sku'],
						'nombre'       => $prod->get_name(),
						'precio_antes' => $precio_antes,
						'precio'       => (string) $prod->get_regular_price( 'edit' ),
						'stock_antes'  => $stock_antes,
						'stock'        => $prod->get_manage_stock( 'edit' ) ? $prod->get_stock_quantity( 'edit' ) : null,
					);
				}
			}
		} while ( count( $lote ) === self::LOTE );
		update_option( 'mipos_fe_catalogo_ultima', $res, false );
		if ( $cambios ) {
			$log = get_option( 'mipos_fe_catalogo_log', array() );
			$log = array_slice( array_merge( array_reverse( $cambios ), is_array( $log ) ? $log : array() ), 0, self::LOG );
			update_option( 'mipos_fe_catalogo_log', $log, false );
		}
		return $res;
	}

	/**
	 * Productos y variaciones con SKU, por id (tabla de búsqueda de WooCommerce, sin cargar cada producto).
	 *
	 * @param int $desde  Último id revisado.
	 * @param int $limite Cantidad.
	 * @return array[] {id, sku}
	 */
	private static function skus( $desde, $limite ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lectura por lotes de la tabla de búsqueda de WooCommerce.
		$filas = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.product_id AS id, l.sku FROM {$wpdb->wc_product_meta_lookup} l
				 INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
				 WHERE l.product_id > %d AND l.sku <> '' AND p.post_type IN ('product', 'product_variation') AND p.post_status <> 'trash'
				 ORDER BY l.product_id LIMIT %d",
				$desde,
				$limite
			),
			ARRAY_A
		);
		return is_array( $filas ) ? $filas : array();
	}

	/**
	 * Cantidades vendidas en pedidos que miPOS aún no factura: se restan de la existencia de miPOS para no
	 * devolverle a la tienda unidades ya vendidas.
	 *
	 * @return array id de producto o variación => cantidad.
	 */
	private static function cantidades_en_cola() {
		$pedidos = MiPOS_FE_Pedidos::ordenes(
			array(
				'limit' => 200,
				'type'  => 'shop_order',
			),
			array(
				array(
					'key'     => '_mipos_fe_estado',
					'value'   => array( 'en_cola', 'reintentar', 'pendiente', 'por_asignar', 'error' ),
					'compare' => 'IN',
				),
			)
		);
		// Pedidos que ya rebajaron existencias en la tienda pero aún no se envían (en espera de pago, por ejemplo).
		$sin_enviar = MiPOS_FE_Pedidos::ordenes(
			array(
				'limit'        => 200,
				'type'         => 'shop_order',
				'status'       => array( 'wc-pending', 'wc-on-hold', 'wc-processing' ),
				'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ),
			),
			array(
				array(
					'key'     => '_mipos_fe_estado',
					'compare' => 'NOT EXISTS',
				),
			)
		);
		foreach ( $sin_enviar as $p ) {
			if ( $p->get_data_store()->get_stock_reduced( $p->get_id() ) ) {
				$pedidos[] = $p;
			}
		}
		$out = array();
		foreach ( $pedidos as $p ) {
			foreach ( $p->get_items( 'line_item' ) as $item ) {
				$id         = (int) $item->get_variation_id() ? (int) $item->get_variation_id() : (int) $item->get_product_id();
				$out[ $id ] = ( isset( $out[ $id ] ) ? $out[ $id ] : 0 ) + (float) $item->get_quantity();
			}
		}
		return $out;
	}
}
