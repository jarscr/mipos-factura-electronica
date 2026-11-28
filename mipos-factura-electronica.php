<?php
/**
 * Plugin Name:          miPOS Factura Electrónica
 * Plugin URI:           https://www.mipos.co.cr/integraciones
 * Description:          Emite tiquetes y facturas electrónicas de Costa Rica con miPOS para los pedidos pagados de WooCommerce, con descuentos y cupones, y mantiene precios y existencias sincronizados con miPOS.
 * Version:              1.0.5
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.6
 * WC tested up to:      11.3
 * Author:               JARS CR (miPOS)
 * Author URI:           https://www.mipos.co.cr
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          mipos-factura-electronica
 * Domain Path:          /languages
 *
 * @package MiPOS_Factura_Electronica
 */

defined( 'ABSPATH' ) || exit;

define( 'MIPOS_FE_VERSION', '1.0.5' );
define( 'MIPOS_FE_FILE', __FILE__ );
define( 'MIPOS_FE_DIR', plugin_dir_path( __FILE__ ) );
define( 'MIPOS_FE_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'miPOS Factura Electrónica necesita WooCommerce activo.', 'mipos-factura-electronica' ) . '</p></div>';
				}
			);
			return;
		}
		require_once MIPOS_FE_DIR . 'includes/class-mipos-fe-ajustes.php';
		require_once MIPOS_FE_DIR . 'includes/class-mipos-fe-api.php';
		require_once MIPOS_FE_DIR . 'includes/class-mipos-fe-checkout.php';
		require_once MIPOS_FE_DIR . 'includes/class-mipos-fe-pedidos.php';
		require_once MIPOS_FE_DIR . 'includes/class-mipos-fe-catalogo.php';
		require_once MIPOS_FE_DIR . 'includes/class-mipos-fe-cabys.php';
		require_once MIPOS_FE_DIR . 'includes/class-mipos-fe-admin.php';

		MiPOS_FE_Checkout::iniciar();
		MiPOS_FE_Pedidos::iniciar();
		MiPOS_FE_Catalogo::iniciar();
		if ( is_admin() ) {
			MiPOS_FE_Cabys::iniciar();
			MiPOS_FE_Admin::iniciar();
		}
	}
);

/** Al desactivar se quitan las tareas programadas; los datos fiscales de los pedidos se conservan. */
register_deactivation_hook(
	__FILE__,
	static function () {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'mipos-fe' );
		}
	}
);
