=== HazloListo · Facturación VeriFactu ===
Contributors: lunorlabs
Tags: woocommerce, facturas, verifactu, aeat, invoicing
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Emite facturas VeriFactu de tus pedidos WooCommerce a través de HazloListo: completa o simplificada, envío a la AEAT, PDF con QR y rectificativas por reembolso.

== Description ==

Conecta tu tienda WooCommerce con **HazloListo** para emitir facturas conformes con **VeriFactu** de forma automática:

* Al pagar (o completar) un pedido, se crea y emite la factura en HazloListo.
* **Factura completa (F1)** si el cliente aporta NIF, o **simplificada (F2)** en caso contrario.
* Campo de **NIF/CIF** y casilla **"Quiero factura completa"** en el checkout.
* El PDF con **QR VeriFactu** queda enlazado en el pedido.
* Los **reembolsos totales** generan la **factura rectificativa** (abono) automáticamente.
* Mapeo opcional de tus tasas de IVA a los tipos de impuesto del ERP para exenciones, ISP e intracomunitario.

El obligado tributario es el comercio: cada tienda es un emisor en HazloListo con su propio NIF.

== Installation ==

1. Sube la carpeta del plugin a `/wp-content/plugins/` y actívalo, o instálalo desde el repositorio de plugins.
2. Necesitas WooCommerce activo.
3. Ve a **WooCommerce → Ajustes → HazloListo** e introduce la URL de la API, tus credenciales M2M (Client ID/Secret), el origen, el emisor y la serie.
4. Marca **"Emitir facturas automáticamente"** y elige el disparador.

== Frequently Asked Questions ==

= ¿Dónde consigo las credenciales? =
En el panel de HazloListo (o te las facilita tu proveedor). Son de tipo OAuth2 client_credentials (M2M).

= ¿Funciona con el checkout de bloques? =
El campo de NIF está soportado en el checkout clásico. El checkout de bloques llegará en una versión posterior.

== Changelog ==

= 0.2.0 =
* El PDF de cada factura (y de la rectificativa) se **descarga y guarda** en `wp-content/uploads/hazlolisto-facturas/`, con listado de directorio bloqueado y nombre no adivinable. El enlace del pedido apunta al archivo local permanente (con fallback al enlace firmado remoto).

= 0.1.0 =
* Versión inicial: emisión automática (F1/F2), campo NIF en checkout, PDF en el pedido, rectificativa por reembolso total, mapeo opcional de impuestos y actualizaciones OTA vía GitHub Releases.
