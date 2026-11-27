<?php
/**
 * Menú miPOS del administrador: Pedidos (lo que se envió a miPOS y su comprobante), Catálogo (lo que miPOS cambió en
 * precios y existencias) y Ajustes.
 *
 * @package MiPOS_Factura_Electronica
 */

defined( 'ABSPATH' ) || exit;

/** Páginas del administrador. */
final class MiPOS_FE_Admin {

	const PAGINA   = 'mipos-fe';
	const CATALOGO = 'mipos-fe-catalogo';
	const AJUSTES  = 'mipos-fe-ajustes';
	const POR_PAG  = 25;

	/** Ganchos. */
	public static function iniciar() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'registrar' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'estilos' ) );
		add_action( 'admin_post_mipos_fe_probar', array( __CLASS__, 'probar' ) );
		add_action( 'admin_post_mipos_fe_sincronizar', array( __CLASS__, 'sincronizar' ) );
		add_action( 'admin_post_mipos_fe_cola', array( __CLASS__, 'cola' ) );
		add_action( 'admin_post_mipos_fe_pedido', array( __CLASS__, 'pedido' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MIPOS_FE_FILE ), array( __CLASS__, 'enlaces' ) );
		add_action( 'update_option_' . MiPOS_FE_Ajustes::OPCION, array( 'MiPOS_FE_Catalogo', 'programar' ) );
	}

	/** Menú principal «miPOS» con sus tres páginas. */
	public static function menu() {
		$pend  = self::conteo();
		$avisa = (int) $pend['por_asignar'] + (int) $pend['error'];
		$burbuja = $avisa ? ' <span class="awaiting-mod">' . esc_html( number_format_i18n( $avisa ) ) . '</span>' : '';
		add_menu_page( __( 'miPOS Factura Electrónica', 'mipos-factura-electronica' ), __( 'miPOS', 'mipos-factura-electronica' ) . $burbuja, 'manage_woocommerce', self::PAGINA, array( __CLASS__, 'pagina_pedidos' ), 'dashicons-media-spreadsheet', '56.1' );
		add_submenu_page( self::PAGINA, __( 'Pedidos enviados a miPOS', 'mipos-factura-electronica' ), __( 'Pedidos', 'mipos-factura-electronica' ), 'manage_woocommerce', self::PAGINA, array( __CLASS__, 'pagina_pedidos' ) );
		add_submenu_page( self::PAGINA, __( 'Catálogo desde miPOS', 'mipos-factura-electronica' ), __( 'Catálogo', 'mipos-factura-electronica' ), 'manage_woocommerce', self::CATALOGO, array( __CLASS__, 'pagina_catalogo' ) );
		add_submenu_page( self::PAGINA, __( 'Ajustes de miPOS', 'mipos-factura-electronica' ), __( 'Ajustes', 'mipos-factura-electronica' ), 'manage_woocommerce', self::AJUSTES, array( __CLASS__, 'pagina_ajustes' ) );
	}

	/**
	 * Estilos de las páginas del plugin.
	 *
	 * @param string $hook Pantalla.
	 */
	public static function estilos( $hook ) {
		if ( false === strpos( (string) $hook, 'mipos-fe' ) ) {
			return;
		}
		wp_add_inline_style(
			'common',
			'.mipos-fe-res{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}.mipos-fe-res a{display:block;padding:8px 14px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;text-decoration:none;color:#1d2327;min-width:110px}.mipos-fe-res a.actual{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1}.mipos-fe-res b{display:block;font-size:20px;line-height:1.3}'
			. '.mipos-fe-e{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;background:#e5e5e5;white-space:nowrap}.mipos-fe-e.facturado{background:#c6e1c6;color:#2c4700}.mipos-fe-e.error,.mipos-fe-e.por_asignar{background:#f8dda7;color:#573b00}.mipos-fe-e.reintentar,.mipos-fe-e.en_cola,.mipos-fe-e.pendiente{background:#c8d7e1;color:#2e4453}.mipos-fe-e.rechazado{background:#eba3a3;color:#761919}'
			. '.mipos-fe-tabla td{vertical-align:top}.mipos-fe-tabla .num{text-align:right;white-space:nowrap}.mipos-fe-msg{color:#646970;font-size:12px;max-width:28em}.mipos-fe-sube{color:#2c4700}.mipos-fe-baja{color:#761919}'
		);
	}

	/** Opción con su saneamiento. */
	public static function registrar() {
		register_setting(
			'mipos_fe',
			MiPOS_FE_Ajustes::OPCION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'MiPOS_FE_Ajustes', 'sanear' ),
				'default'           => MiPOS_FE_Ajustes::defecto(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Enlaces en la lista de plugins.
	 *
	 * @param array $enlaces Enlaces.
	 */
	public static function enlaces( $enlaces ) {
		array_unshift(
			$enlaces,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::AJUSTES ) ) . '">' . esc_html__( 'Ajustes', 'mipos-factura-electronica' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGINA ) ) . '">' . esc_html__( 'Pedidos', 'mipos-factura-electronica' ) . '</a>'
		);
		return $enlaces;
	}

	/**
	 * Vuelve a una página del plugin con un aviso.
	 *
	 * @param string $aviso  Texto.
	 * @param string $tipo   success, warning o error.
	 * @param string $pagina Página (por defecto, la de origen).
	 */
	private static function volver( $aviso, $tipo = 'success', $pagina = '' ) {
		set_transient(
			'mipos_fe_aviso_' . get_current_user_id(),
			array(
				'texto' => $aviso,
				'tipo'  => $tipo,
			),
			60
		);
		$url = wp_get_referer();
		if ( '' !== $pagina || ! $url || false === strpos( $url, 'page=mipos-fe' ) ) {
			$url = admin_url( 'admin.php?page=' . ( '' !== $pagina ? $pagina : self::PAGINA ) );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/** Aviso pendiente de una acción. */
	private static function aviso() {
		$aviso = get_transient( 'mipos_fe_aviso_' . get_current_user_id() );
		delete_transient( 'mipos_fe_aviso_' . get_current_user_id() );
		if ( is_array( $aviso ) ) {
			echo '<div class="notice notice-' . esc_attr( $aviso['tipo'] ) . ' is-dismissible"><p>' . esc_html( $aviso['texto'] ) . '</p></div>';
		}
	}

	/** Permiso y nonce de las acciones. */
	private static function verificar( $accion, $permiso = 'manage_woocommerce' ) {
		if ( ! current_user_can( $permiso ) ) {
			wp_die( esc_html__( 'No tiene permiso para esto.', 'mipos-factura-electronica' ), 403 );
		}
		check_admin_referer( $accion );
	}

	/**
	 * Botón de una acción de admin-post.
	 *
	 * @param string $accion Acción (y nonce).
	 * @param string $texto  Texto.
	 * @param string $clase  Clases del botón.
	 */
	private static function boton( $accion, $texto, $clase = 'button' ) {
		echo '<a class="' . esc_attr( $clase ) . '" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . $accion ), $accion ) ) . '">' . esc_html( $texto ) . '</a> ';
	}

	/** Fecha corta. */
	private static function fecha( $ts ) {
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ts ) : '—';
	}

	/* ---------------- acciones ---------------- */

	/** Probar conexión. */
	public static function probar() {
		self::verificar( 'mipos_fe_probar' );
		$r = MiPOS_FE_API::post( 'estado', array(), 20 );
		if ( is_wp_error( $r ) ) {
			self::volver( $r->get_error_message(), 'error' );
		}
		$empresa = isset( $r['empresa']['nombre'] ) ? (string) $r['empresa']['nombre'] : '';
		if ( empty( $r['activo'] ) ) {
			/* translators: %s: company name. */
			self::volver( sprintf( __( 'Conexión correcta con %s, pero la facturación de WooCommerce está apagada o incompleta en miPOS (Configuración › WooCommerce). Los pedidos quedan guardados hasta que se active.', 'mipos-factura-electronica' ), $empresa ? $empresa : 'miPOS' ), 'warning' );
		}
		/* translators: %s: company name. */
		self::volver( sprintf( __( 'Conexión correcta. Emite: %s.', 'mipos-factura-electronica' ), $empresa ) );
	}

	/** Sincronizar el catálogo ahora. */
	public static function sincronizar() {
		self::verificar( 'mipos_fe_sincronizar' );
		$r = MiPOS_FE_Catalogo::sincronizar();
		if ( '' !== $r['error'] ) {
			self::volver( $r['error'], 'error' );
		}
		if ( ! MiPOS_FE_Ajustes::conectado() ) {
			self::volver( __( 'Primero escriba el subdominio de miPOS y el token en Ajustes.', 'mipos-factura-electronica' ), 'warning', self::AJUSTES );
		}
		/* translators: 1: updated products, 2: reviewed products, 3: products without match. */
		self::volver( sprintf( __( 'Catálogo sincronizado: %1$d actualizados de %2$d revisados; %3$d SKU sin producto en miPOS.', 'mipos-factura-electronica' ), $r['actualizados'], $r['revisados'], $r['sin_producto'] ) );
	}

	/** Procesar la cola ahora. */
	public static function cola() {
		self::verificar( 'mipos_fe_cola' );
		MiPOS_FE_Pedidos::procesar_cola();
		self::volver( __( 'Cola enviada a miPOS.', 'mipos-factura-electronica' ) );
	}

	/** Enviar o consultar un pedido desde el listado. */
	public static function pedido() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- se verifica abajo.
		self::verificar( 'mipos_fe_pedido_' . $id, 'edit_shop_orders' );
		$p = $id ? wc_get_order( $id ) : false;
		if ( ! $p ) {
			self::volver( __( 'El pedido no existe.', 'mipos-factura-electronica' ), 'error' );
		}
		$hacer = isset( $_GET['hacer'] ) ? sanitize_key( wp_unslash( $_GET['hacer'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verificado arriba (verificar).
		if ( 'consultar' === $hacer ) {
			MiPOS_FE_Pedidos::accion_consultar( $p );
		} else {
			MiPOS_FE_Pedidos::accion_enviar( $p );
		}
		$p       = wc_get_order( $id );
		$nombres = MiPOS_FE_Pedidos::nombres();
		$estado  = (string) $p->get_meta( '_mipos_fe_estado', true );
		/* translators: 1: order number, 2: status. */
		self::volver( sprintf( __( 'Pedido #%1$s: %2$s.', 'mipos-factura-electronica' ), $p->get_order_number(), isset( $nombres[ $estado ] ) ? $nombres[ $estado ] : $estado ) );
	}

	/* ---------------- datos ---------------- */

	/** Cantidad de pedidos por estado local (hasta 999 por estado), una vez por carga. */
	private static function conteo() {
		static $out = null;
		if ( null !== $out ) {
			return $out;
		}
		$out = array();
		foreach ( array_keys( MiPOS_FE_Pedidos::nombres() ) as $estado ) {
			$ids = MiPOS_FE_Pedidos::ordenes(
				array(
					'limit'  => 999,
					'return' => 'ids',
					'type'   => 'shop_order',
				),
				array(
					array(
						'key'   => '_mipos_fe_estado',
						'value' => $estado,
					),
				)
			);
			$out[ $estado ] = count( $ids );
		}
		return $out;
	}

	/* ---------------- páginas ---------------- */

	/** Encabezado común con avisos de conexión. */
	private static function encabezado( $titulo ) {
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html( $titulo ) . '</h1>';
		self::aviso();
		if ( ! MiPOS_FE_Ajustes::conectado() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Falta conectar la tienda con miPOS.', 'mipos-factura-electronica' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::AJUSTES ) ) . '">' . esc_html__( 'Ir a Ajustes', 'mipos-factura-electronica' ) . '</a></p></div>';
		}
	}

	/** Pedidos enviados a miPOS, con filtro por estado y paginación. */
	public static function pagina_pedidos() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filtros de solo lectura.
		$nombres = MiPOS_FE_Pedidos::nombres();
		$filtro  = isset( $_GET['estado'] ) ? sanitize_key( wp_unslash( $_GET['estado'] ) ) : '';
		$filtro  = isset( $nombres[ $filtro ] ) ? $filtro : '';
		$pag     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$conteo = self::conteo();
		$base   = admin_url( 'admin.php?page=' . self::PAGINA );

		self::encabezado( __( 'Pedidos enviados a miPOS', 'mipos-factura-electronica' ) );
		self::boton( 'mipos_fe_cola', __( 'Enviar la cola ahora', 'mipos-factura-electronica' ), 'page-title-action' );
		echo '<hr class="wp-header-end">';
		echo '<p>' . esc_html__( 'Cada pedido pagado se envía a miPOS, que emite el tiquete o la factura electrónica. Si miPOS no responde, el pedido se reintenta solo.', 'mipos-factura-electronica' ) . '</p>';

		echo '<div class="mipos-fe-res">';
		echo '<a href="' . esc_url( $base ) . '" class="' . ( '' === $filtro ? 'actual' : '' ) . '"><b>' . esc_html( number_format_i18n( array_sum( $conteo ) ) ) . '</b>' . esc_html__( 'Todos', 'mipos-factura-electronica' ) . '</a>';
		foreach ( $nombres as $k => $n ) {
			if ( ! $conteo[ $k ] && $k !== $filtro ) {
				continue;
			}
			echo '<a href="' . esc_url( add_query_arg( 'estado', $k, $base ) ) . '" class="' . ( $k === $filtro ? 'actual' : '' ) . '"><b>' . esc_html( number_format_i18n( $conteo[ $k ] ) ) . '</b>' . esc_html( $n ) . '</a>';
		}
		echo '</div>';

		$meta = array(
			'' === $filtro
				? array(
					'key'     => '_mipos_fe_estado',
					'compare' => 'EXISTS',
				)
				: array(
					'key'   => '_mipos_fe_estado',
					'value' => $filtro,
				),
		);
		$r = MiPOS_FE_Pedidos::ordenes(
			array(
				'type'     => 'shop_order',
				'limit'    => self::POR_PAG,
				'paged'    => $pag,
				'paginate' => true,
				'orderby'  => 'date',
				'order'    => 'DESC',
			),
			$meta
		);
		?>
		<table class="widefat striped mipos-fe-tabla">
			<thead><tr>
				<th><?php esc_html_e( 'Pedido', 'mipos-factura-electronica' ); ?></th>
				<th><?php esc_html_e( 'Fecha', 'mipos-factura-electronica' ); ?></th>
				<th><?php esc_html_e( 'Cliente', 'mipos-factura-electronica' ); ?></th>
				<th class="num"><?php esc_html_e( 'Total', 'mipos-factura-electronica' ); ?></th>
				<th><?php esc_html_e( 'Estado en miPOS', 'mipos-factura-electronica' ); ?></th>
				<th><?php esc_html_e( 'Comprobante', 'mipos-factura-electronica' ); ?></th>
				<th><?php esc_html_e( 'Hacienda', 'mipos-factura-electronica' ); ?></th>
				<th><?php esc_html_e( 'Último envío', 'mipos-factura-electronica' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php if ( empty( $r->orders ) ) : ?>
				<tr><td colspan="9"><?php esc_html_e( 'Todavía no hay pedidos enviados a miPOS. Se envían cuando pasan a un estado pagado elegido en Ajustes.', 'mipos-factura-electronica' ); ?></td></tr>
			<?php endif; ?>
			<?php
			foreach ( $r->orders as $p ) :
				$estado  = (string) $p->get_meta( '_mipos_fe_estado', true );
				$cons    = (string) $p->get_meta( '_mipos_fe_consecutivo', true );
				$hac     = (string) $p->get_meta( '_mipos_fe_hacienda', true );
				$msg     = (string) $p->get_meta( '_mipos_fe_mensaje', true );
				$cliente = trim( $p->get_billing_company() ? $p->get_billing_company() : $p->get_formatted_billing_full_name() );
				$enviar  = wp_nonce_url( admin_url( 'admin-post.php?action=mipos_fe_pedido&hacer=enviar&id=' . $p->get_id() ), 'mipos_fe_pedido_' . $p->get_id() );
				$consul  = wp_nonce_url( admin_url( 'admin-post.php?action=mipos_fe_pedido&hacer=consultar&id=' . $p->get_id() ), 'mipos_fe_pedido_' . $p->get_id() );
				?>
				<tr>
					<td><a href="<?php echo esc_url( $p->get_edit_order_url() ); ?>"><strong>#<?php echo esc_html( $p->get_order_number() ); ?></strong></a></td>
					<td><?php echo esc_html( self::fecha( $p->get_date_created() ? $p->get_date_created()->getTimestamp() : 0 ) ); ?></td>
					<td><?php echo esc_html( '' !== $cliente ? $cliente : $p->get_billing_email() ); ?></td>
					<td class="num"><?php echo wp_kses_post( wc_price( $p->get_total(), array( 'currency' => $p->get_currency() ) ) ); ?></td>
					<td><span class="mipos-fe-e <?php echo esc_attr( $estado ); ?>"><?php echo esc_html( isset( $nombres[ $estado ] ) ? $nombres[ $estado ] : $estado ); ?></span>
						<?php if ( '' !== $msg && 'facturado' !== $estado ) : ?>
							<div class="mipos-fe-msg"><?php echo esc_html( $msg ); ?></div>
						<?php endif; ?></td>
					<td><?php
					if ( '' !== $cons ) {
						echo esc_html( 'factura' === $p->get_meta( '_mipos_fe_comprobante', true ) ? __( 'Factura', 'mipos-factura-electronica' ) : __( 'Tiquete', 'mipos-factura-electronica' ) );
						echo '<br><code>' . esc_html( $cons ) . '</code>';
					} else {
						echo '—';
					}
					?></td>
					<td><?php echo '' !== $hac ? '<span class="mipos-fe-e ' . esc_attr( $hac ) . '">' . esc_html( MiPOS_FE_Pedidos::hacienda( $hac ) ) . '</span>' : '—'; ?></td>
					<td><?php echo esc_html( self::fecha( (int) $p->get_meta( '_mipos_fe_enviado', true ) ) ); ?></td>
					<td style="white-space:nowrap">
						<?php if ( in_array( $estado, array( 'en_cola', 'reintentar', 'pendiente', 'error', 'omitido' ), true ) ) : ?>
							<a class="button button-small" href="<?php echo esc_url( $enviar ); ?>"><?php esc_html_e( 'Enviar ahora', 'mipos-factura-electronica' ); ?></a>
						<?php endif; ?>
						<?php if ( in_array( $estado, array( 'pendiente', 'facturado', 'por_asignar', 'error' ), true ) ) : ?>
							<a class="button button-small" href="<?php echo esc_url( $consul ); ?>"><?php esc_html_e( 'Consultar', 'mipos-factura-electronica' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		if ( $r->max_num_pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $pag,
						'total'   => (int) $r->max_num_pages,
					)
				)
			) . '</div></div>';
		}
		echo '</div>';
	}

	/** Lo que miPOS cambió en el catálogo. */
	public static function pagina_catalogo() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$a      = MiPOS_FE_Ajustes::todos();
		$ultima = get_option( 'mipos_fe_catalogo_ultima', array() );
		$log    = get_option( 'mipos_fe_catalogo_log', array() );
		$proxima = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( 'mipos_fe_catalogo', array(), MiPOS_FE_Pedidos::GRUPO ) : false;

		self::encabezado( __( 'Catálogo desde miPOS', 'mipos-factura-electronica' ) );
		self::boton( 'mipos_fe_sincronizar', __( 'Sincronizar ahora', 'mipos-factura-electronica' ), 'page-title-action' );
		echo '<hr class="wp-header-end">';

		if ( 'si' !== $a['sync_precio'] && 'si' !== $a['sync_stock'] ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'La sincronización está apagada. Actívela en Ajustes › Catálogo desde miPOS.', 'mipos-factura-electronica' ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'miPOS manda en el precio normal y las existencias de los productos cuyo SKU (o código de barras) es un producto de miPOS. A las existencias se les restan los pedidos que miPOS aún no factura.', 'mipos-factura-electronica' ) . '</p>';

		echo '<div class="mipos-fe-res">';
		$cajas = array(
			__( 'Última sincronización', 'mipos-factura-electronica' ) => ! empty( $ultima['fecha'] ) ? self::fecha( $ultima['fecha'] ) : __( 'Aún no', 'mipos-factura-electronica' ),
			__( 'Próxima', 'mipos-factura-electronica' )               => is_int( $proxima ) ? self::fecha( $proxima ) : ( true === $proxima ? __( 'En curso', 'mipos-factura-electronica' ) : '—' ),
			__( 'Revisados', 'mipos-factura-electronica' )             => number_format_i18n( (int) ( $ultima['revisados'] ?? 0 ) ),
			__( 'Actualizados', 'mipos-factura-electronica' )          => number_format_i18n( (int) ( $ultima['actualizados'] ?? 0 ) ),
			__( 'SKU sin producto en miPOS', 'mipos-factura-electronica' ) => number_format_i18n( (int) ( $ultima['sin_producto'] ?? 0 ) ),
		);
		foreach ( $cajas as $t => $v ) {
			echo '<a href="#" onclick="return false" style="cursor:default"><b style="font-size:15px">' . esc_html( $v ) . '</b>' . esc_html( $t ) . '</a>';
		}
		echo '</div>';
		if ( ! empty( $ultima['error'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $ultima['error'] ) . '</p></div>';
		}
		if ( ! empty( $ultima['otra_moneda'] ) ) {
			/* translators: %d: products. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( '%d productos tienen en miPOS otra moneda que la tienda: su precio no se cambió.', 'mipos-factura-electronica' ), (int) $ultima['otra_moneda'] ) ) . '</p></div>';
		}
		?>
		<h2><?php esc_html_e( 'Cambios recientes', 'mipos-factura-electronica' ); ?></h2>
		<table class="widefat striped mipos-fe-tabla">
			<thead><tr>
				<th><?php esc_html_e( 'Fecha', 'mipos-factura-electronica' ); ?></th>
				<th><?php esc_html_e( 'Producto', 'mipos-factura-electronica' ); ?></th>
				<th><?php esc_html_e( 'SKU', 'mipos-factura-electronica' ); ?></th>
				<th class="num"><?php esc_html_e( 'Precio', 'mipos-factura-electronica' ); ?></th>
				<th class="num"><?php esc_html_e( 'Existencias', 'mipos-factura-electronica' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( empty( $log ) ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'Sin cambios todavía. Cuando miPOS cambie un precio o una existencia, aparece aquí.', 'mipos-factura-electronica' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( (array) $log as $c ) : ?>
				<tr>
					<td><?php echo esc_html( self::fecha( $c['fecha'] ) ); ?></td>
					<td><a href="<?php echo esc_url( (string) get_edit_post_link( wp_get_post_parent_id( $c['id'] ) ? wp_get_post_parent_id( $c['id'] ) : $c['id'] ) ); ?>"><?php echo esc_html( $c['nombre'] ); ?></a></td>
					<td><code><?php echo esc_html( $c['sku'] ); ?></code></td>
					<td class="num"><?php echo wp_kses_post( self::cambio( $c['precio_antes'], $c['precio'], true ) ); ?></td>
					<td class="num"><?php echo wp_kses_post( self::cambio( $c['stock_antes'], $c['stock'], false ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( ! empty( $ultima['sin_lista'] ) ) : ?>
			<h2><?php esc_html_e( 'SKU que no existen en miPOS', 'mipos-factura-electronica' ); ?></h2>
			<p><?php esc_html_e( 'Estos productos no se sincronizan. Ponga en la tienda el SKU igual al código (o al código de barras) del producto en miPOS.', 'mipos-factura-electronica' ); ?></p>
			<table class="widefat striped mipos-fe-tabla" style="max-width:40em">
				<tbody>
				<?php foreach ( $ultima['sin_lista'] as $s ) : ?>
					<tr><td><a href="<?php echo esc_url( (string) get_edit_post_link( wp_get_post_parent_id( $s['id'] ) ? wp_get_post_parent_id( $s['id'] ) : $s['id'] ) ); ?>"><?php echo esc_html( get_the_title( $s['id'] ) ); ?></a></td><td><code><?php echo esc_html( $s['sku'] ); ?></code></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * «antes → después» de un precio o una existencia.
	 *
	 * @param mixed $antes   Antes.
	 * @param mixed $despues Después.
	 * @param bool  $precio  Es precio.
	 */
	private static function cambio( $antes, $despues, $precio ) {
		$fmt = function ( $v ) use ( $precio ) {
			if ( null === $v || '' === $v ) {
				return '—';
			}
			return $precio ? wc_price( $v ) : esc_html( wc_stock_amount( $v ) );
		};
		if ( (string) $antes === (string) $despues ) {
			return $fmt( $despues );
		}
		$clase = ( null !== $antes && '' !== $antes && (float) $despues < (float) $antes ) ? 'mipos-fe-baja' : 'mipos-fe-sube';
		return '<span style="color:#8c8f94">' . $fmt( $antes ) . ' → </span><strong class="' . $clase . '">' . $fmt( $despues ) . '</strong>';
	}

	/** Ajustes y herramientas. */
	public static function pagina_ajustes() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$a      = MiPOS_FE_Ajustes::todos();
		$o      = MiPOS_FE_Ajustes::OPCION;
		$ultima = get_option( 'mipos_fe_catalogo_ultima', array() );
		echo '<div class="wrap"><h1>' . esc_html__( 'Ajustes de miPOS', 'mipos-factura-electronica' ) . '</h1>';
		self::aviso();
		settings_errors( $o );
		?>
			<p><?php esc_html_e( 'Los pedidos pagados se envían a miPOS, que emite el tiquete o la factura electrónica (con descuentos y cupones) y la envía al correo del cliente. miPOS manda en precios y existencias: la tienda los toma de miPOS por el SKU.', 'mipos-factura-electronica' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'mipos_fe' ); ?>
				<h2><?php esc_html_e( 'Conexión', 'mipos-factura-electronica' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mipos-fe-url"><?php esc_html_e( 'Subdominio de miPOS', 'mipos-factura-electronica' ); ?></label></th>
						<td><code>https://</code><input type="text" class="code" style="width:12em" id="mipos-fe-url" name="<?php echo esc_attr( $o ); ?>[subdominio]" value="<?php echo esc_attr( MiPOS_FE_Ajustes::subdominio() ); ?>" placeholder="miempresa" autocomplete="off" autocapitalize="none" spellcheck="false"><code>.<?php echo esc_html( MiPOS_FE_Ajustes::DOMINIO ); ?></code>
							<p class="description"><?php esc_html_e( 'Solo el nombre con el que entra a miPOS: si entra a https://miempresa.mipos.co.cr, escriba «miempresa».', 'mipos-factura-electronica' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="mipos-fe-token"><?php esc_html_e( 'Token', 'mipos-factura-electronica' ); ?></label></th>
						<td><input type="password" class="regular-text code" id="mipos-fe-token" name="<?php echo esc_attr( $o ); ?>[token]" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( '' !== $a['token'] ? '•••••••• ' . __( '(guardado)', 'mipos-factura-electronica' ) : 'mpw_…' ); ?>">
							<p class="description"><?php esc_html_e( 'Se genera en miPOS › Configuración › WooCommerce. Déjelo vacío para conservar el guardado.', 'mipos-factura-electronica' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Emisión', 'mipos-factura-electronica' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Comprobantes', 'mipos-factura-electronica' ); ?></th>
						<td><fieldset>
							<label><input type="radio" name="<?php echo esc_attr( $o ); ?>[emitir]" value="todos" <?php checked( $a['emitir'], 'todos' ); ?>> <?php esc_html_e( 'Tiquete electrónico a todos; factura a quien la pida', 'mipos-factura-electronica' ); ?></label><br>
							<label><input type="radio" name="<?php echo esc_attr( $o ); ?>[emitir]" value="factura" <?php checked( $a['emitir'], 'factura' ); ?>> <?php esc_html_e( 'Solo facturas (a quien la pida); los demás pedidos no se envían', 'mipos-factura-electronica' ); ?></label>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Enviar cuando el pedido pasa a', 'mipos-factura-electronica' ); ?></th>
						<td><fieldset>
							<?php foreach ( MiPOS_FE_Ajustes::estados_disponibles() as $k => $n ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[estados][]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, (array) $a['estados'], true ) ); ?>> <?php echo esc_html( $n ); ?></label><br>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Con pago contra entrega, deje solo «Completado» y complete el pedido al cobrar.', 'mipos-factura-electronica' ); ?></p>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'IVA', 'mipos-factura-electronica' ); ?></th>
						<td><fieldset>
							<label><input type="radio" name="<?php echo esc_attr( $o ); ?>[iva]" value="wc" <?php checked( $a['iva'], 'wc' ); ?>> <?php esc_html_e( 'WooCommerce calcula el IVA (impuestos configurados)', 'mipos-factura-electronica' ); ?></label><br>
							<label><input type="radio" name="<?php echo esc_attr( $o ); ?>[iva]" value="incluido" <?php checked( $a['iva'], 'incluido' ); ?>> <?php esc_html_e( 'Los precios de la tienda ya incluyen el IVA (sin impuestos en WooCommerce)', 'mipos-factura-electronica' ); ?></label>
							<p class="description"><?php esc_html_e( 'La tarifa de IVA de cada línea sale del producto en miPOS. Si lo cobrado no cuadra con esa tarifa, miPOS no emite y avisa.', 'mipos-factura-electronica' ); ?></p>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Checkout', 'mipos-factura-electronica' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[campos]" value="1" <?php checked( $a['campos'], 'si' ); ?>> <?php esc_html_e( 'Preguntar «¿Desea factura electrónica?» con tipo y número de identificación', 'mipos-factura-electronica' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="mipos-fe-cabys"><?php esc_html_e( 'CAByS por defecto', 'mipos-factura-electronica' ); ?></label></th>
						<td><?php MiPOS_FE_Cabys::buscador( $o . '[cabys]', 'mipos-fe-cabys', $a['cabys'], '', '' ); ?>
							<p class="description"><?php esc_html_e( 'Para los productos cuyo SKU no existe en miPOS y que no tienen su propio CAByS (en el producto › General): miPOS crea el producto con este CAByS y la tarifa de IVA que Hacienda indica. Vacío = esos pedidos quedan «por asignar» en miPOS.', 'mipos-factura-electronica' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Catálogo desde miPOS', 'mipos-factura-electronica' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Sincronizar', 'mipos-factura-electronica' ); ?></th>
						<td><fieldset>
							<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[sync_precio]" value="1" <?php checked( $a['sync_precio'], 'si' ); ?>> <?php esc_html_e( 'Precio normal (el precio rebajado no se toca)', 'mipos-factura-electronica' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[sync_stock]" value="1" <?php checked( $a['sync_stock'], 'si' ); ?>> <?php esc_html_e( 'Existencias (de los productos con control de inventario en miPOS)', 'mipos-factura-electronica' ); ?></label>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><label for="mipos-fe-minutos"><?php esc_html_e( 'Cada', 'mipos-factura-electronica' ); ?></label></th>
						<td><select id="mipos-fe-minutos" name="<?php echo esc_attr( $o ); ?>[sync_minutos]">
							<?php foreach ( array( 5, 15, 30, 60 ) as $m ) : ?>
								<option value="<?php echo esc_attr( $m ); ?>" <?php selected( (int) $a['sync_minutos'], $m ); ?>><?php /* translators: %d: minutes. */ echo esc_html( sprintf( __( '%d minutos', 'mipos-factura-electronica' ), $m ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php if ( ! empty( $ultima['fecha'] ) ) : ?>
							<p class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: date, 2: updated, 3: reviewed, 4: without match. */
										__( 'Última: %1$s · %2$d actualizados de %3$d · %4$d SKU sin producto en miPOS', 'mipos-factura-electronica' ),
										wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ultima['fecha'] ),
										(int) $ultima['actualizados'],
										(int) $ultima['revisados'],
										(int) $ultima['sin_producto']
									)
								);
								if ( ! empty( $ultima['error'] ) ) {
									echo ' · ' . esc_html( $ultima['error'] );
								}
								?>
							</p>
						<?php endif; ?></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Herramientas', 'mipos-factura-electronica' ); ?></h2>
			<p>
				<?php foreach ( array( 'mipos_fe_probar' => __( 'Probar conexión', 'mipos-factura-electronica' ), 'mipos_fe_sincronizar' => __( 'Sincronizar catálogo ahora', 'mipos-factura-electronica' ), 'mipos_fe_cola' => __( 'Enviar la cola ahora', 'mipos-factura-electronica' ) ) as $accion => $texto ) : ?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . $accion ), $accion ) ); ?>"><?php echo esc_html( $texto ); ?></a>
				<?php endforeach; ?>
			</p>
		<?php
		echo '</div>';
	}
}
