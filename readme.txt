=== miPOS Factura Electrónica ===
Contributors: mipos
Tags: factura electronica, costa rica, hacienda, woocommerce, tiquete electronico
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Costa Rica electronic invoices and tickets (Hacienda v4.4) for WooCommerce orders through miPOS, with discounts, coupons, and price/stock sync.

== Description ==

**miPOS Factura Electrónica** conecta su tienda WooCommerce con [miPOS](https://mipos.co.cr), el sistema de punto de venta y facturación electrónica para Costa Rica.

* Cada pedido pagado se envía a miPOS, que emite el **tiquete electrónico** o la **factura electrónica** (si el cliente la pide en el checkout con su cédula) y la envía al correo del cliente.
* Los **descuentos, cupones y rebajas** pasan a la factura línea por línea. El envío y los cargos adicionales también.
* El CAByS, la tarifa de IVA y la unidad de medida salen del producto en miPOS, buscado por el **SKU** (igual al código del producto en miPOS) o por el código de barras.
* **miPOS manda en el catálogo:** la tienda toma de miPOS el precio normal y las existencias, cada 5 a 60 minutos.
* Funciona como una caja más: cada pedido tiene un identificador único y una cola con reintentos. Si se cae la conexión, el pedido se envía después y **nunca se emite dos veces**.
* Checkout clásico y Checkout Blocks. Compatible con HPOS (almacenamiento de pedidos de alto rendimiento).
* En cada pedido: tipo de comprobante, consecutivo, clave y estado de Hacienda.

Necesita una cuenta de miPOS con la versión 5.0.3 o superior.

== External services ==

This plugin connects to the **miPOS** service of the merchant (`https://<subdomain>.mipos.co.cr`, with the subdomain entered in miPOS › Settings). miPOS is the electronic invoicing provider that issues the documents to the Costa Rica Ministry of Finance (Ministerio de Hacienda). The plugin does not work without it.

What is sent and when:

* **When an order reaches a paid status selected in the settings** (and on automatic retries): order number and date, currency, totals, product lines (SKU, barcode, name, quantity, amounts before and after discounts, tax), shipping and fees, payment method title, and the customer's billing name, company, email and phone. If the customer requested an invoice, the identification type and number.
* **Every few minutes while orders are pending**: the order identifiers, to read the invoice status (consecutive number, key and Hacienda status).
* **On the catalog schedule (5–60 minutes) and with "Sync now"**: the SKUs of the store products, to receive their price and stock.
* **With "Test connection"**: only the store address.

The CAByS search ("Buscar en Hacienda" on a product or in the settings) goes through miPOS, which queries the public **CAByS catalog of the Costa Rica Ministry of Finance**; if miPOS is not connected or does not answer, the plugin queries that catalog directly (`https://api.hacienda.go.cr/fe/cabys`). Only the search words (or the 13-digit code) are sent; no customer or order data. Results are cached for one day. Service of the Ministerio de Hacienda: [Terms and information](https://www.hacienda.go.cr/).

All requests use the token generated in miPOS and the store address. miPOS: [Privacy policy](https://www.mipos.co.cr/privacidad).

== Installation ==

1. Instale y active el plugin (necesita WooCommerce).
2. En miPOS, **Configuración › WooCommerce**: elija la empresa emisora y el usuario que emite, y presione **Generar token**.
3. En WordPress, **miPOS › Ajustes**: escriba el subdominio de miPOS (si entra a https://miempresa.mipos.co.cr, escriba «miempresa») y pegue el token. Presione **Probar conexión**.
4. Ponga en cada producto de la tienda el **SKU igual al código del producto en miPOS** (o el código de barras).
5. En miPOS active **Facturar los pedidos de WooCommerce**.

== Frequently Asked Questions ==

= ¿Qué pasa si un SKU no existe en miPOS? =

Si el producto tiene CAByS (en Producto › General, con el botón «Buscar en Hacienda») o hay un CAByS por defecto en los ajustes, miPOS crea el producto con ese CAByS y la tarifa de IVA que indica Hacienda, y factura. Si no, el pedido queda «por asignar». En miPOS › Configuración › WooCommerce se elige el producto para ese SKU una sola vez; el pedido se factura y los siguientes ya no preguntan.

= ¿Qué pasa si la tienda cobró un IVA distinto al del producto en miPOS? =

miPOS no emite y avisa la diferencia, para que el comprobante coincida con lo cobrado. Corrija la tarifa (en miPOS o en la tienda) y presione «Reintentar» en miPOS.

= ¿Emite notas de crédito por devoluciones? =

No en esta versión. Si un pedido con comprobante se cancela o reembolsa, el plugin lo anota en el pedido; la nota de crédito se emite desde miPOS.

= ¿Mis precios incluyen IVA y no uso los impuestos de WooCommerce? =

Elija «Los precios de la tienda ya incluyen el IVA» en los ajustes. miPOS separa el IVA con la tarifa de cada producto.

== Changelog ==

= 1.0.4 =
* Corrige el buscador de CAByS en la edición del producto (no mostraba los resultados).

= 1.0.3 =
* La conexión se configura solo con el subdominio de miPOS.
* La búsqueda de CAByS pasa por miPOS (y directo a Hacienda si miPOS no responde), con el motivo cuando falla.

= 1.0.2 =
* CAByS en cada producto (y variación) con búsqueda en el catálogo de Hacienda, y CAByS por defecto en los ajustes: si el SKU no existe en miPOS, miPOS crea el producto con ese CAByS en lugar de dejar el pedido «por asignar».

= 1.0.1 =
* Menú propio «miPOS» en el administrador: Pedidos (estado en miPOS, comprobante, Hacienda, enviar o consultar), Catálogo (cambios de precio y existencias, SKU sin producto) y Ajustes.

= 1.0.0 =
* Primera versión: tiquete y factura electrónica con descuentos por línea, envío y cargos; cola con reintentos sin duplicados; estado de Hacienda en el pedido; precios y existencias desde miPOS; checkout clásico y Blocks.
