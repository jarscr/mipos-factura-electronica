<?php
/**
 * Al borrar el plugin: se quitan los ajustes y las tareas. Los datos fiscales guardados en los pedidos
 * (consecutivo, clave, estado) se conservan porque son parte del registro de la venta.
 *
 * @package MiPOS_Factura_Electronica
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'mipos_fe_ajustes' );
delete_option( 'mipos_fe_catalogo_ultima' );
delete_option( 'mipos_fe_catalogo_log' );
delete_option( 'mipos_fe_catalogo_intervalo' );
delete_option( 'mipos_fe_cola_bloqueo' );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'mipos-fe' );
}
