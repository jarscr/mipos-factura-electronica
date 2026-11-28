# miPOS Factura Electrónica para WooCommerce

Plugin de WordPress que conecta una tienda **WooCommerce** con **[miPOS](https://www.mipos.co.cr)** para emitir el **tiquete electrónico** o la **factura electrónica** de Costa Rica (Hacienda v4.4) de cada pedido pagado.

> **English:** WooCommerce plugin that sends paid orders to miPOS, which issues the Costa Rica electronic ticket or invoice (Ministerio de Hacienda), with line discounts, coupons, shipping and fees. Orders are queued with a unique ID and retried safely, so nothing is invoiced twice. miPOS also syncs the regular price and stock by SKU. Requires a miPOS account.

## Qué hace

- **Comprobante por cada pedido pagado.** El pedido se envía a miPOS, que emite el tiquete o la factura y se la manda al cliente por correo.
- **Descuentos bien hechos.** Cupones, rebajas y descuentos por línea pasan a la factura línea por línea. El envío y los cargos adicionales también; los cargos negativos se reparten como descuento.
- **Nunca duplica.** Cada pedido tiene un identificador único y entra a una cola con reintentos. Si miPOS no responde, se reenvía después sin emitir dos veces.
- **Factura a quien la pida.** El checkout pregunta «¿Desea factura electrónica?» con tipo de identificación (física, jurídica, DIMEX o NITE) y número. Funciona con el checkout clásico y con Checkout Blocks.
- **miPOS manda en el catálogo.** Precio normal y existencias se toman de miPOS por SKU o código de barras, cada 5 a 60 minutos. A las existencias se les restan los pedidos que miPOS aún no factura.
- **CAByS en la tienda.** Cada producto (y variación) puede llevar su CAByS, con búsqueda en el catálogo de Hacienda, y hay un CAByS por defecto. Si el SKU no existe en miPOS, miPOS crea el producto con ese CAByS.
- **Todo a la vista.** Menú **miPOS** en el administrador con el estado de cada pedido (consecutivo, clave, estado de Hacienda), los cambios de precio y existencias, y los SKU que no existen en miPOS.
- Compatible con **HPOS** (almacenamiento de pedidos de alto rendimiento).

## Requisitos

- WordPress 6.4 o superior, PHP 7.4 o superior.
- WooCommerce 8.6 o superior.
- Una cuenta de miPOS (versión 5.0.3 o superior).

## Instalación

1. Descargue el zip de la [última versión](https://github.com/jarscr/mipos-factura-electronica/releases) o instálelo desde el directorio de WordPress cuando esté publicado.
2. En WordPress: **Plugins › Añadir nuevo › Subir plugin**, y actívelo.
3. En miPOS, **Configuración › WooCommerce**: elija la empresa y el usuario que emiten y presione **Generar token**.
4. En WordPress, **miPOS › Ajustes**: escriba el subdominio de miPOS (si entra a `https://miempresa.mipos.co.cr`, escriba `miempresa`), pegue el token y presione **Probar conexión**.
5. Ponga en cada producto el **SKU igual al código del producto en miPOS** (o el código de barras), o un CAByS.
6. En miPOS active **Facturar los pedidos de WooCommerce**.

## Servicios externos

- **miPOS** (`https://<subdominio>.mipos.co.cr`): recibe los pedidos para facturarlos, responde el estado de los comprobantes y el catálogo (precio y existencias). [Política de privacidad](https://www.mipos.co.cr/privacidad).
- **Catálogo CAByS de Hacienda** (`https://api.hacienda.go.cr/fe/cabys`): solo cuando un administrador busca un CAByS, y solo si miPOS no responde la búsqueda. Se envían únicamente las palabras buscadas.

El detalle de qué datos se envían y cuándo está en [`readme.txt`](readme.txt).

## Estructura

```
mipos-factura-electronica.php   Archivo principal (cabeceras, carga de clases)
includes/
  class-mipos-fe-ajustes.php    Ajustes y su validación
  class-mipos-fe-api.php        Cliente HTTP del API de miPOS
  class-mipos-fe-checkout.php   Campos de factura en el checkout (clásico y Blocks)
  class-mipos-fe-pedidos.php    Cola de pedidos, envío, reintentos y estado de Hacienda
  class-mipos-fe-catalogo.php   Sincronización de precios y existencias
  class-mipos-fe-cabys.php      CAByS por producto y búsqueda en Hacienda
  class-mipos-fe-admin.php      Menú miPOS: Pedidos, Catálogo y Ajustes
assets/                         JavaScript del checkout y del buscador de CAByS
languages/                      Plantilla de traducción (.pot)
uninstall.php                   Limpieza al borrar (conserva los datos fiscales de los pedidos)
```

## Contribuir

Los reportes de errores y las mejoras son bienvenidos en [Issues](https://github.com/jarscr/mipos-factura-electronica/issues). Antes de enviar un cambio, pase [Plugin Check](https://wordpress.org/plugins/plugin-check/):

```sh
wp plugin check mipos-factura-electronica
```

## Licencia

[GPL-2.0-or-later](LICENSE). © JARS CR, dueño de miPOS. Términos: https://www.mipos.co.cr/terminos · Privacidad: https://www.mipos.co.cr/privacidad
