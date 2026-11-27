/* global jQuery, miposFeCabys */
/**
 * Buscador de CAByS (catálogo de Hacienda) en el producto, sus variaciones y los ajustes de miPOS.
 */
(function ($) {
	'use strict';
	var t = miposFeCabys;

	function caja(el) {
		return $(el).closest('.mipos-fe-cabys');
	}

	function buscar($c) {
		var $q = $c.find('.mipos-fe-cabys-q');
		var q = $.trim($q.val()) || $.trim($c.find('.mipos-fe-cabys-codigo').val()) || $.trim($c.data('sugerencia') || '');
		var $res = $c.find('.mipos-fe-cabys-res');
		if (!q) {
			$res.html($('<p>').text(t.escribir));
			return;
		}
		$q.val(q);
		$res.html($('<p>').text(t.buscando));
		$.getJSON(t.ajax, { action: 'mipos_fe_cabys', _ajax_nonce: t.nonce, q: q })
			.done(function (r) {
				$res.empty();
				if (!r || !r.success) {
					$res.html($('<p>').text((r && r.data && r.data.mensaje) || t.nada));
					return;
				}
				if (!r.data.length) {
					$res.html($('<p>').text(t.nada));
					return;
				}
				$.each(r.data, function (i, x) {
					$res.append(
						$('<div>').append(
							$('<code>').text(x.codigo),
							$('<span>').text(x.descripcion),
							$('<em>').text(t.iva + ' ' + x.impuesto + ' %'),
							$('<button type="button" class="button button-small mipos-fe-cabys-elegir">')
								.text(t.elegir)
								.data('x', x)
						)
					);
				});
			})
			.fail(function (x) {
				var m = x && x.responseJSON && x.responseJSON.data && x.responseJSON.data.mensaje;
				if (!m && x && x.responseText === '-1') {
					m = t.sesion; // nonce vencido: la página lleva mucho tiempo abierta
				}
				$res.html($('<p>').text(m || (t.fallo + ' (HTTP ' + (x ? x.status : 0) + ')')));
			});
	}

	$(document)
		.on('click', '.mipos-fe-cabys-buscar', function (e) {
			e.preventDefault();
			buscar(caja(this));
		})
		.on('keydown', '.mipos-fe-cabys-q', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault(); // no enviar el formulario del producto
				buscar(caja(this));
			}
		})
		.on('click', '.mipos-fe-cabys-elegir', function (e) {
			e.preventDefault();
			var $c = caja(this);
			var x = $(this).data('x');
			$c.find('.mipos-fe-cabys-codigo').val(x.codigo).trigger('change');
			$c.find('.mipos-fe-cabys-desc').text(x.descripcion + ' · ' + t.iva + ' ' + x.impuesto + ' %');
			$c.find('.mipos-fe-cabys-res').empty();
			// En las variaciones, WooCommerce necesita saber que hubo cambios para guardarlas.
			$c.closest('.woocommerce_variation').addClass('variation-needs-update');
			$('button.save-variation-changes, button.cancel-variation-changes').prop('disabled', false);
		});
})(jQuery);
