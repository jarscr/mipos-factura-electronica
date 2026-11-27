/* miPOS Factura Electrónica: muestra el tipo y número de identificación solo si el cliente pide factura (checkout clásico). */
(function ($) {
	'use strict';

	function actualizar() {
		var casilla = document.getElementById('mipos_fe_factura');
		var grupo = document.getElementById('mipos-fe-identificacion');
		if (!casilla || !grupo) {
			return;
		}
		var pide = casilla.checked;
		grupo.hidden = !pide;
		['mipos_fe_tipo', 'mipos_fe_cedula'].forEach(function (id) {
			var campo = document.getElementById(id);
			if (!campo) {
				return;
			}
			campo.required = pide;
			campo.disabled = !pide;
			$(campo).closest('.form-row').toggleClass('validate-required', pide);
		});
	}

	$(function () {
		actualizar();
		$(document.body).on('change', '#mipos_fe_factura', actualizar);
		$(document.body).on('updated_checkout', actualizar);
	});
})(jQuery);
