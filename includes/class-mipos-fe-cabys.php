<?php
/**
 * CAByS (catálogo de bienes y servicios de Hacienda) en la tienda: un campo en cada producto, uno por defecto en los
 * ajustes y la búsqueda en el catálogo público de Hacienda. Si el SKU de un producto no existe en miPOS, miPOS crea el
 * producto con este CAByS en vez de dejar el pedido «por asignar».
 *
 * @package MiPOS_Factura_Electronica
 */

defined( 'ABSPATH' ) || exit;

/** CAByS por producto y búsqueda en Hacienda. */
final class MiPOS_FE_Cabys {

	const META = '_mipos_fe_cabys';
	const API  = 'https://api.hacienda.go.cr/fe/cabys';

	/** Ganchos. */
	public static function iniciar() {
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'campo_producto' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'guardar_producto' ) );
		add_action( 'woocommerce_variation_options_pricing', array( __CLASS__, 'campo_variacion' ), 20, 3 );
		add_action( 'woocommerce_admin_process_variation_object', array( __CLASS__, 'guardar_variacion' ), 10, 2 );
		add_action( 'wp_ajax_mipos_fe_cabys', array( __CLASS__, 'ajax_buscar' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'scripts' ) );
	}

	/**
	 * Solo dígitos; 13 o vacío.
	 *
	 * @param mixed $v Valor.
	 */
	public static function limpiar( $v ) {
		$v = preg_replace( '/\D/', '', (string) $v );
		return 13 === strlen( $v ) ? $v : '';
	}

	/**
	 * CAByS que se envía para un producto: el de la variación, el del producto o el de los ajustes.
	 *
	 * @param WC_Product|false|null $prod Producto.
	 */
	public static function de_producto( $prod ) {
		if ( $prod ) {
			$c = self::limpiar( $prod->get_meta( self::META, true ) );
			if ( '' === $c && $prod->get_parent_id() ) {
				$c = self::limpiar( get_post_meta( $prod->get_parent_id(), self::META, true ) );
			}
			if ( '' !== $c ) {
				return $c;
			}
		}
		return self::limpiar( MiPOS_FE_Ajustes::get( 'cabys' ) );
	}

	/** Scripts en la edición de productos y en los ajustes. */
	public static function scripts( $hook ) {
		$pantalla = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$es_prod  = $pantalla && 'product' === $pantalla->id;
		if ( ! $es_prod && false === strpos( (string) $hook, 'mipos-fe-ajustes' ) ) {
			return;
		}
		wp_enqueue_script( 'mipos-fe-cabys', MIPOS_FE_URL . 'assets/cabys.js', array( 'jquery' ), MIPOS_FE_VERSION, true );
		wp_localize_script(
			'mipos-fe-cabys',
			'miposFeCabys',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'mipos_fe_cabys' ),
				'buscando'  => __( 'Buscando en Hacienda…', 'mipos-factura-electronica' ),
				'nada'      => __( 'Hacienda no encontró nada con esas palabras. Pruebe con otras más generales (por ejemplo «camisa algodón»).', 'mipos-factura-electronica' ),
				'iva'       => __( 'IVA', 'mipos-factura-electronica' ),
				'elegir'    => __( 'Elegir', 'mipos-factura-electronica' ),
				'escribir'  => __( 'Escriba qué es el producto o el código de 13 dígitos.', 'mipos-factura-electronica' ),
				'sesion'    => __( 'La sesión venció. Recargue la página e intente de nuevo.', 'mipos-factura-electronica' ),
				'fallo'     => __( 'No se pudo buscar el CAByS', 'mipos-factura-electronica' ),
			)
		);
		wp_add_inline_style(
			'common',
			'.mipos-fe-cabys{display:inline-block;max-width:100%}.mipos-fe-cabys-res{display:block;max-width:46em;max-height:260px;overflow:auto;background:#fff;border:1px solid #c3c4c7;margin-top:6px}.mipos-fe-cabys-res:empty{display:none}.mipos-fe-cabys-res div{display:flex;gap:10px;align-items:flex-start;padding:6px 8px;border-bottom:1px solid #f0f0f1}.mipos-fe-cabys-res code{white-space:nowrap}.mipos-fe-cabys-res span{flex:1}.mipos-fe-cabys-res em{white-space:nowrap;color:#646970;font-style:normal}.mipos-fe-cabys-res p{margin:6px 8px}.mipos-fe-cabys-desc{display:block;color:#646970;margin-top:4px}'
		);
	}

	/**
	 * HTML del buscador (campo + botón + resultados).
	 *
	 * @param string $nombre      name del campo.
	 * @param string $id          id del campo.
	 * @param string $valor       CAByS actual.
	 * @param string $sugerencia  Texto para buscar si el campo está vacío (nombre del producto).
	 * @param string $placeholder Texto de ayuda.
	 */
	public static function buscador( $nombre, $id, $valor, $sugerencia = '', $placeholder = '' ) {
		echo '<span class="mipos-fe-cabys" data-sugerencia="' . esc_attr( $sugerencia ) . '">';
		echo '<input type="text" class="short mipos-fe-cabys-codigo code" style="width:11em" inputmode="numeric" maxlength="13" pattern="\d{13}" name="' . esc_attr( $nombre ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( $valor ) . '" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="off"> ';
		echo '<input type="search" class="mipos-fe-cabys-q" style="width:16em" placeholder="' . esc_attr__( 'Buscar: «camisa algodón»', 'mipos-factura-electronica' ) . '"> ';
		echo '<button type="button" class="button mipos-fe-cabys-buscar">' . esc_html__( 'Buscar en Hacienda', 'mipos-factura-electronica' ) . '</button>';
		echo '<span class="mipos-fe-cabys-desc"></span><span class="mipos-fe-cabys-res"></span></span>';
	}

	/** Campo en la pestaña General del producto. */
	public static function campo_producto() {
		global $product_object;
		$prod = $product_object instanceof WC_Product ? $product_object : null;
		$def  = self::limpiar( MiPOS_FE_Ajustes::get( 'cabys' ) );
		echo '<div class="options_group"><p class="form-field"><label for="mipos_fe_cabys">' . esc_html__( 'CAByS (miPOS)', 'mipos-factura-electronica' ) . '</label>';
		self::buscador( 'mipos_fe_cabys', 'mipos_fe_cabys', $prod ? self::limpiar( $prod->get_meta( self::META, true ) ) : '', $prod ? $prod->get_name() : '', '' !== $def ? $def : '' );
		echo '<span class="description" style="display:block;clear:both;margin-top:4px">';
		echo esc_html( '' !== $def ? __( 'Solo se usa si el SKU no existe en miPOS: miPOS crea el producto con este CAByS. Vacío = el CAByS por defecto de los ajustes.', 'mipos-factura-electronica' ) : __( 'Solo se usa si el SKU no existe en miPOS: miPOS crea el producto con este CAByS. Si no tiene, el pedido queda «por asignar».', 'mipos-factura-electronica' ) );
		echo '</span></p></div>';
	}

	/**
	 * Guarda el CAByS del producto.
	 *
	 * @param WC_Product $prod Producto.
	 */
	public static function guardar_producto( $prod ) {
		$nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) || ! current_user_can( 'edit_product', $prod->get_id() ) ) {
			return;
		}
		if ( isset( $_POST['mipos_fe_cabys'] ) ) {
			$prod->update_meta_data( self::META, self::limpiar( sanitize_text_field( wp_unslash( $_POST['mipos_fe_cabys'] ) ) ) );
		}
	}

	/**
	 * Campo en cada variación (opcional: si está vacío usa el del producto).
	 *
	 * @param int     $i         Índice.
	 * @param array   $datos     Datos.
	 * @param WP_Post $variacion Variación.
	 */
	public static function campo_variacion( $i, $datos, $variacion ) {
		echo '<p class="form-row form-row-full"><label>' . esc_html__( 'CAByS (miPOS) de esta variación', 'mipos-factura-electronica' ) . '</label><br>';
		self::buscador( 'mipos_fe_cabys_var[' . (int) $i . ']', 'mipos_fe_cabys_var_' . (int) $i, self::limpiar( get_post_meta( $variacion->ID, self::META, true ) ), get_the_title( $variacion->post_parent ), __( 'El del producto', 'mipos-factura-electronica' ) );
		echo '</p>';
	}

	/**
	 * Guarda el CAByS de una variación.
	 *
	 * @param WC_Product_Variation $var Variación.
	 * @param int                  $i   Índice.
	 */
	public static function guardar_variacion( $var, $i ) {
		// Las variaciones se guardan por AJAX (nonce «save-variations») o junto con el producto (nonce del formulario).
		$ajax = isset( $_POST['security'] ) ? sanitize_key( wp_unslash( $_POST['security'] ) ) : '';
		$form = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $ajax, 'save-variations' ) && ! wp_verify_nonce( $form, 'woocommerce_save_data' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_product', $var->get_parent_id() ) ) {
			return;
		}
		if ( isset( $_POST['mipos_fe_cabys_var'][ $i ] ) ) {
			$var->update_meta_data( self::META, self::limpiar( sanitize_text_field( wp_unslash( $_POST['mipos_fe_cabys_var'][ $i ] ) ) ) );
		}
	}

	/**
	 * Busca en el catálogo CAByS de Hacienda (texto o código de 13 dígitos). Primero por medio de miPOS (su servidor
	 * está en Costa Rica y Hacienda a veces no responde a servidores de otros países); si miPOS no está conectado o no
	 * responde, directo a Hacienda.
	 *
	 * @param string $q Texto o código.
	 * @return array[]|WP_Error [{codigo, descripcion, impuesto}]
	 */
	public static function buscar( $q ) {
		$q = trim( (string) $q );
		if ( '' === $q ) {
			return array();
		}
		$clave = 'mipos_fe_cabys_' . md5( strtolower( $q ) );
		$cache = get_transient( $clave );
		if ( is_array( $cache ) ) {
			return $cache;
		}
		$lista = null;
		$error = null;
		if ( MiPOS_FE_Ajustes::conectado() ) {
			$r = MiPOS_FE_API::post( 'cabys', array( 'q' => $q ), 30 );
			if ( is_wp_error( $r ) ) {
				$error = $r;
			} elseif ( isset( $r['cabys'] ) && is_array( $r['cabys'] ) ) {
				$lista = $r['cabys'];
			}
		}
		if ( null === $lista ) {
			$lista = self::directo( $q );
			if ( is_wp_error( $lista ) ) {
				return $error ? $error : $lista;
			}
		}
		$out = array();
		foreach ( $lista as $x ) {
			if ( is_array( $x ) && isset( $x['codigo'] ) && 13 === strlen( (string) $x['codigo'] ) ) {
				$out[] = array(
					'codigo'      => (string) $x['codigo'],
					'descripcion' => sanitize_text_field( (string) ( $x['descripcion'] ?? '' ) ),
					'impuesto'    => (float) ( $x['impuesto'] ?? 0 ),
				);
			}
		}
		set_transient( $clave, $out, DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * Consulta directa al API público de Hacienda.
	 *
	 * @param string $q Texto o código.
	 * @return array|WP_Error
	 */
	private static function directo( $q ) {
		$codigo = (bool) preg_match( '/^\d{13}$/', $q );
		$url    = $codigo ? self::API . '?codigo=' . $q : self::API . '?top=30&q=' . rawurlencode( $q );
		$r      = wp_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'user-agent' => 'miPOS-WooCommerce/' . MIPOS_FE_VERSION,
			)
		);
		if ( is_wp_error( $r ) ) {
			/* translators: %s: technical error. */
			return new WP_Error( 'mipos_fe_cabys', sprintf( __( 'No se pudo consultar a Hacienda desde este servidor (%s).', 'mipos-factura-electronica' ), $r->get_error_message() ) );
		}
		$cod = (int) wp_remote_retrieve_response_code( $r );
		$j   = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( 200 !== $cod || ! is_array( $j ) ) {
			/* translators: %d: HTTP status. */
			return new WP_Error( 'mipos_fe_cabys', sprintf( __( 'Hacienda no respondió la búsqueda de CAByS (HTTP %d). Intente de nuevo en un momento.', 'mipos-factura-electronica' ), $cod ) );
		}
		$lista = $codigo ? $j : ( isset( $j['cabys'] ) ? $j['cabys'] : array() );
		return is_array( $lista ) ? $lista : array();
	}

	/** AJAX del buscador. */
	public static function ajax_buscar() {
		check_ajax_referer( 'mipos_fe_cabys' );
		if ( ! current_user_can( 'edit_products' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'mensaje' => __( 'No tiene permiso para esto.', 'mipos-factura-electronica' ) ), 403 );
		}
		$q = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$r = self::buscar( mb_substr( $q, 0, 100 ) );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'mensaje' => $r->get_error_message() ), 502 );
		}
		wp_send_json_success( $r );
	}
}
