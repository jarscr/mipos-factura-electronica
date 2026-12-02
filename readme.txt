=== miPOS Factura Electrónica ===
Contributors: jarscr
Tags: electronic invoice, costa rica, hacienda, woocommerce, factura electronica
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Costa Rica electronic invoices and tickets (Hacienda v4.4) for WooCommerce orders through miPOS, with discounts, coupons, and price/stock sync.

== Description ==

**miPOS Factura Electrónica** connects your WooCommerce store with [miPOS](https://www.mipos.co.cr), the point of sale and electronic invoicing system for Costa Rica.

* Every paid order is sent to miPOS, which issues the **electronic ticket** (tiquete electrónico) or the **electronic invoice** (factura electrónica, when the customer asks for it at checkout with their ID number) and emails it to the customer.
* **Discounts, coupons and sale prices** are carried to the invoice line by line. Shipping and fees too.
* The CAByS code, VAT rate and unit of measure come from the product in miPOS, matched by **SKU** (equal to the product code in miPOS) or by barcode.
* **miPOS is the source of truth for the catalog:** the store takes the regular price and stock from miPOS every 5 to 60 minutes.
* It works like one more cash register: every order has a unique ID and goes into a queue with retries. If the connection drops, the order is sent later and **is never issued twice**.
* Each product (and variation) can have its own CAByS code, with a search in the Ministry of Finance catalog, plus a default CAByS. If the SKU does not exist in miPOS, miPOS creates the product with that CAByS.
* A **miPOS** admin menu shows each order's status (consecutive number, key and Hacienda status), the price and stock changes, and the SKUs missing in miPOS.
* Classic checkout and Checkout Blocks. Compatible with HPOS (High-Performance Order Storage).

Requires a miPOS account, version 5.0.3 or later.

The plugin's admin screens and checkout fields are in Spanish, the language of its users in Costa Rica.

= Who develops it =

This plugin is developed and maintained by **JARS CR**, the company that owns **miPOS** ([www.mipos.co.cr](https://www.mipos.co.cr)). It is the official miPOS integration for WooCommerce and it is free.

The plugin connects to the miPOS electronic invoicing service, which issues the documents to the Costa Rica Ministry of Finance (Ministerio de Hacienda). What data is sent, to which domain and when is explained in the "External services" section below.

* miPOS Terms of service: https://www.mipos.co.cr/terminos
* miPOS Privacy policy: https://www.mipos.co.cr/privacidad

== External services ==

This plugin connects to the **miPOS** service of the merchant (`https://<subdomain>.mipos.co.cr`, with the subdomain entered in miPOS › Ajustes). miPOS is the electronic invoicing provider that issues the documents to the Costa Rica Ministry of Finance (Ministerio de Hacienda). The plugin does not work without it.

What is sent and when:

* **When an order reaches a paid status selected in the settings** (and on automatic retries): order number and date, currency, totals, product lines (SKU, barcode, name, quantity, amounts before and after discounts, tax, CAByS code), shipping and fees, payment method title, and the customer's billing name, company, email and phone. If the customer requested an invoice, the identification type and number.
* **Every few minutes while orders are pending**: the order identifiers, to read the invoice status (consecutive number, key and Hacienda status).
* **On the catalog schedule (5–60 minutes) and with "Sincronizar ahora" (Sync now)**: the SKUs of the store products, to receive their price and stock.
* **With "Probar conexión" (Test connection)**: only the store address.

The CAByS search ("Buscar en Hacienda" on a product or in the settings) goes through miPOS, which queries the public **CAByS catalog of the Costa Rica Ministry of Finance**; if miPOS is not connected or does not answer, the plugin queries that catalog directly (`https://api.hacienda.go.cr/fe/cabys`). Only the search words (or the 13-digit code) are sent; no customer or order data. Results are cached for one day. Service of the Ministerio de Hacienda: [Terms and information](https://www.hacienda.go.cr/).

All requests use the token generated in miPOS and the store address. Nothing is sent until the merchant enters the subdomain and token and the connection is active.

The miPOS service is provided by JARS CR, the owner of miPOS. miPOS: [Terms of service](https://www.mipos.co.cr/terminos) · [Privacy policy](https://www.mipos.co.cr/privacidad).

== Installation ==

1. Install and activate the plugin (it requires WooCommerce).
2. In miPOS, go to **Configuración › WooCommerce**: choose the issuing company and the issuing user, and press **Generar token** (Generate token).
3. In WordPress, go to **miPOS › Ajustes** (Settings): enter your miPOS subdomain (if you use https://mycompany.mipos.co.cr, enter "mycompany") and paste the token. Press **Probar conexión** (Test connection).
4. Set the **SKU of each store product equal to the product code in miPOS** (or its barcode), or give it a CAByS code.
5. In miPOS, turn on **Facturar los pedidos de WooCommerce** (Invoice WooCommerce orders).

== Frequently Asked Questions ==

= What happens if a SKU does not exist in miPOS? =

If the product has a CAByS code (in Product › General, with the "Buscar en Hacienda" button) or there is a default CAByS in the settings, miPOS creates the product with that CAByS and the VAT rate given by Hacienda, and issues the invoice. Otherwise the order stays "por asignar" (to be assigned). In miPOS › Configuración › WooCommerce you choose the product for that SKU once; the order is invoiced and later orders no longer ask.

= What happens if the store charged a different VAT than the product in miPOS? =

miPOS does not issue the document and reports the difference, so the invoice always matches what was charged. Fix the rate (in miPOS or in the store) and press "Reintentar" (Retry) in miPOS.

= Does it issue credit notes for refunds? =

Not in this version. If an order with a document is cancelled or refunded, the plugin adds a note to the order; the credit note is issued from miPOS.

= My prices include VAT and I do not use WooCommerce taxes =

Choose "Los precios de la tienda ya incluyen el IVA" (Store prices already include VAT) in the settings. miPOS separates the VAT using each product's rate.

== Changelog ==

= 1.0.6 =
* Checkout Blocks: the identification number field no longer passes the unsupported inputmode attribute, so WooCommerce registers it without notices.
* The classic checkout script is no longer loaded on the Checkout block page.

= 1.0.5 =
* Readme in English, with the author (JARS CR, owner of miPOS) and the external services used by the plugin.
* The product and variation CAByS is saved only with the form nonce and the permission to edit the product.

= 1.0.4 =
* Fixes the CAByS search on the product edit screen (results were not shown).

= 1.0.3 =
* The connection is set up with the miPOS subdomain only.
* The CAByS search goes through miPOS (and directly to Hacienda if miPOS does not answer), showing the reason when it fails.

= 1.0.2 =
* CAByS on each product (and variation) with a search in the Hacienda catalog, and a default CAByS in the settings: if the SKU does not exist in miPOS, miPOS creates the product with that CAByS instead of leaving the order "por asignar".

= 1.0.1 =
* Own "miPOS" admin menu: Pedidos (orders: miPOS status, document, Hacienda, send or check), Catálogo (catalog: price and stock changes, SKUs without a product) and Ajustes (settings).

= 1.0.0 =
* First version: electronic ticket and invoice with line discounts, shipping and fees; queue with retries and no duplicates; Hacienda status on the order; prices and stock from miPOS; classic and Blocks checkout.
