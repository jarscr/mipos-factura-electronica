<?php
/**
 * «¿Desea factura electrónica?» en el checkout clásico y en Checkout Blocks.
 *
 * @package MiPOS_Factura_Electronica
 */

defined( 'ABSPATH' ) || exit;

/** Campos de factura electrónica del checkout. */
final class MiPOS_FE_Checkout {

	const CAMPO_FACTURA = 'mipos-fe/factura';
	const CAMPO_TIPO    = 'mipos-fe/tipo';
	const CAMPO_CEDULA  = 'mipos-fe/cedula';

	/** Ganchos. */
	public static function iniciar() {
		if ( 'si' !== MiPOS_FE_Ajustes::get( 'campos' ) ) {
			return;
		}
		add_action( 'woocommerce_init', array( __CLASS__, 'registrar_campos_blocks' ) );
		add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'campos_clasico' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validar_clasico' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'guardar_clasico' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'guardar_blocks' ), 20, 2 );
		add_action( 'woocommerce_checkout_validate_order_before_payment', array( __CLASS__, 'validar_blocks' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'scripts' ) );
	}

	/** Tipos de identificación de Hacienda. */
	public static function tipos() {
		return array(
			'01' => __( 'Cédula física', 'mipos-factura-electronica' ),
			'02' => __( 'Cédula jurídica', 'mipos-factura-electronica' ),
			'03' => __( 'DIMEX', 'mipos-factura-electronica' ),
			'04' => __( 'NITE', 'mipos-factura-electronica' ),
		);
	}

	/**
	 * Solo dígitos.
	 *
	 * @param mixed $valor Texto escrito.
	 */
	public static function digitos( $valor ) {
		return is_scalar( $valor ) ? preg_replace( '/\D+/', '', (string) $valor ) : '';
	}

	/**
	 * Valida tipo y número: física 9, jurídica 10, DIMEX 11 o 12, NITE 10 dígitos.
	 *
	 * @param string $tipo   01..04.
	 * @param string $cedula Número.
	 * @return true|WP_Error
	 */
	public static function validar( $tipo, $cedula ) {
		$largos = array(
			'01' => array( 9 ),
			'02' => array( 10 ),
			'03' => array( 11, 12 ),
			'04' => array( 10 ),
		);
		if ( ! isset( $largos[ $tipo ] ) ) {
			return new WP_Error( 'mipos_fe_tipo', __( 'Elija el tipo de identificación para la factura electrónica.', 'mipos-factura-electronica' ) );
		}
		$cedula = self::digitos( $cedula );
		if ( ! in_array( strlen( $cedula ), $largos[ $tipo ], true ) ) {
			return new WP_Error(
				'mipos_fe_cedula',
				/* translators: 1: identification type, 2: number of digits. */
				sprintf( __( 'La identificación (%1$s) debe tener %2$s dígitos.', 'mipos-factura-electronica' ), self::tipos()[ $tipo ], implode( ' o ', $largos[ $tipo ] ) )
			);
		}
		return true;
	}

	/**
	 * Lo que pidió el cliente: factura (bool), tipo y cédula. Lee los campos de Blocks si aún no se normalizaron.
	 *
	 * @param WC_Order $pedido Pedido.
	 * @return array{factura:bool,tipo:string,cedula:string}
	 */
	public static function datos( $pedido ) {
		$factura = $pedido->get_meta( '_mipos_fe_factura', true );
		if ( '' === $factura ) {
			$nativo  = $pedido->get_meta( '_wc_other/' . self::CAMPO_FACTURA, true );
			$factura = in_array( $nativo, array( true, 1, '1', 'yes', 'true' ), true ) ? 'si' : 'no';
			return array(
				'factura' => 'si' === $factura,
				'tipo'    => (string) $pedido->get_meta( '_wc_other/' . self::CAMPO_TIPO, true ),
				'cedula'  => self::digitos( $pedido->get_meta( '_wc_other/' . self::CAMPO_CEDULA, true ) ),
			);
		}
		return array(
			'factura' => 'si' === $factura,
			'tipo'    => (string) $pedido->get_meta( '_mipos_fe_tipo', true ),
			'cedula'  => self::digitos( $pedido->get_meta( '_mipos_fe_cedula', true ) ),
		);
	}

	/** Checkout Blocks: campos adicionales nativos de WooCommerce, los de identificación solo al marcar la casilla. */
	public static function registrar_campos_blocks() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		$opciones = array();
		foreach ( self::tipos() as $valor => $texto ) {
			$opciones[] = array(
				'value' => $valor,
				'label' => $texto,
			);
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::CAMPO_FACTURA,
				'label'    => __( '¿Desea factura electrónica?', 'mipos-factura-electronica' ),
				'location' => 'order',
				'type'     => 'checkbox',
			)
		);
		$condicionales = version_compare( WC_VERSION, '9.9.0', '>=' );
		$si_marcada    = array(
			'checkout' => array(
				'properties' => array(
					'additional_fields' => array(
						'properties' => array( self::CAMPO_FACTURA => array( 'const' => true ) ),
						'required'   => array( self::CAMPO_FACTURA ),
					),
				),
			),
		);
		$no_marcada = array(
			'checkout' => array(
				'properties' => array(
					'additional_fields' => array(
						'properties' => array( self::CAMPO_FACTURA => array( 'not' => array( 'const' => true ) ) ),
					),
				),
			),
		);
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::CAMPO_TIPO,
				'label'    => __( 'Tipo de identificación', 'mipos-factura-electronica' ),
				'location' => 'order',
				'type'     => 'select',
				'options'  => $opciones,
				'required' => $condicionales ? $si_marcada : false,
				'hidden'   => $condicionales ? $no_marcada : false,
			)
		);
		woocommerce_register_additional_checkout_field(
			array(
				'id'                => self::CAMPO_CEDULA,
				'label'             => __( 'Número de identificación', 'mipos-factura-electronica' ),
				'location'          => 'order',
				'type'              => 'text',
				'required'          => $condicionales ? $si_marcada : false,
				'hidden'            => $condicionales ? $no_marcada : false,
				'sanitize_callback' => array( __CLASS__, 'digitos' ),
				'attributes'        => array(
					'maxLength' => 15,
				),
			)
		);
	}

	/** Script del checkout clásico (muestra u oculta los campos). */
	public static function scripts() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		// El checkout de bloques muestra u oculta los campos por sí mismo: el script solo hace falta en el clásico.
		if ( has_block( 'woocommerce/checkout', (int) wc_get_page_id( 'checkout' ) ) ) {
			return;
		}
		wp_enqueue_script( 'mipos-fe-checkout', plugins_url( 'assets/checkout.js', MIPOS_FE_FILE ), array( 'jquery' ), MIPOS_FE_VERSION, true );
	}

	/**
	 * Valor enviado en el checkout clásico (WooCommerce ya verificó el nonce del checkout).
	 *
	 * @param string $clave Campo.
	 */
	private static function enviado( $clave ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifica el nonce del checkout antes de estos ganchos.
		return isset( $_POST[ $clave ] ) && is_scalar( $_POST[ $clave ] ) ? sanitize_text_field( wp_unslash( $_POST[ $clave ] ) ) : '';
	}

	/**
	 * Campos del checkout clásico.
	 *
	 * @param WC_Checkout $checkout Checkout.
	 */
	public static function campos_clasico( $checkout ) {
		echo '<div id="mipos-fe-campos"><h3>' . esc_html__( 'Comprobante electrónico', 'mipos-factura-electronica' ) . '</h3>';
		woocommerce_form_field(
			'mipos_fe_factura',
			array(
				'type'  => 'checkbox',
				'label' => __( '¿Desea factura electrónica?', 'mipos-factura-electronica' ),
				'class' => array( 'form-row-wide' ),
			),
			$checkout->get_value( 'mipos_fe_factura' )
		);
		echo '<div id="mipos-fe-identificacion">';
		woocommerce_form_field(
			'mipos_fe_tipo',
			array(
				'type'    => 'select',
				'label'   => __( 'Tipo de identificación', 'mipos-factura-electronica' ),
				'class'   => array( 'form-row-first' ),
				'options' => array( '' => __( 'Elija…', 'mipos-factura-electronica' ) ) + self::tipos(),
			),
			$checkout->get_value( 'mipos_fe_tipo' )
		);
		woocommerce_form_field(
			'mipos_fe_cedula',
			array(
				'type'              => 'text',
				'label'             => __( 'Número de identificación', 'mipos-factura-electronica' ),
				'class'             => array( 'form-row-last' ),
				'custom_attributes' => array(
					'inputmode'    => 'numeric',
					'autocomplete' => 'off',
					'maxlength'    => '15',
				),
			),
			$checkout->get_value( 'mipos_fe_cedula' )
		);
		echo '<p class="form-row form-row-wide"><small>' . esc_html__( 'La factura se emite a nombre de la empresa de facturación (si la escribió) o de su nombre, y se envía a su correo.', 'mipos-factura-electronica' ) . '</small></p>';
		echo '</div></div>';
	}

	/**
	 * Validación del checkout clásico.
	 *
	 * @param array    $datos   Datos del checkout.
	 * @param WP_Error $errores Errores.
	 */
	public static function validar_clasico( $datos, $errores ) {
		if ( '1' !== self::enviado( 'mipos_fe_factura' ) ) {
			return;
		}
		$ok = self::validar( self::enviado( 'mipos_fe_tipo' ), self::enviado( 'mipos_fe_cedula' ) );
		if ( is_wp_error( $ok ) ) {
			$errores->add( $ok->get_error_code(), $ok->get_error_message() );
		}
		if ( empty( $datos['billing_email'] ) || ! is_email( $datos['billing_email'] ) ) {
			$errores->add( 'mipos_fe_correo', __( 'Para la factura electrónica escriba un correo válido.', 'mipos-factura-electronica' ) );
		}
	}

	/**
	 * Guarda lo pedido en el checkout clásico.
	 *
	 * @param WC_Order $pedido Pedido.
	 */
	public static function guardar_clasico( $pedido ) {
		$factura = '1' === self::enviado( 'mipos_fe_factura' );
		self::guardar( $pedido, $factura, self::enviado( 'mipos_fe_tipo' ), self::enviado( 'mipos_fe_cedula' ) );
	}

	/**
	 * Checkout Blocks: los campos nativos ya están en el pedido; se copian a los metadatos del plugin.
	 *
	 * @param WC_Order $pedido Pedido.
	 */
	public static function guardar_blocks( $pedido ) {
		$nativo = $pedido->get_meta( '_wc_other/' . self::CAMPO_FACTURA, true );
		$factura = in_array( $nativo, array( true, 1, '1', 'yes', 'true' ), true );
		self::guardar( $pedido, $factura, (string) $pedido->get_meta( '_wc_other/' . self::CAMPO_TIPO, true ), (string) $pedido->get_meta( '_wc_other/' . self::CAMPO_CEDULA, true ) );
	}

	/**
	 * Checkout Blocks: valida antes del pago.
	 *
	 * @param WC_Order $pedido  Pedido.
	 * @param WP_Error $errores Errores.
	 */
	public static function validar_blocks( $pedido, $errores ) {
		$d = self::datos( $pedido );
		if ( ! $d['factura'] ) {
			return;
		}
		$ok = self::validar( $d['tipo'], $d['cedula'] );
		if ( is_wp_error( $ok ) ) {
			$errores->add( $ok->get_error_code(), $ok->get_error_message() );
		}
	}

	/**
	 * Metadatos del plugin.
	 *
	 * @param WC_Order $pedido  Pedido.
	 * @param bool     $factura Pidió factura.
	 * @param string   $tipo    Tipo.
	 * @param string   $cedula  Número.
	 */
	private static function guardar( $pedido, $factura, $tipo, $cedula ) {
		$pedido->update_meta_data( '_mipos_fe_factura', $factura ? 'si' : 'no' );
		$pedido->update_meta_data( '_mipos_fe_tipo', $factura && isset( self::tipos()[ $tipo ] ) ? $tipo : '' );
		$pedido->update_meta_data( '_mipos_fe_cedula', $factura ? self::digitos( $cedula ) : '' );
	}
}
