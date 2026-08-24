# HazloListo · Facturación VeriFactu (plugin WooCommerce)

Plugin de WordPress/WooCommerce que emite facturas **VeriFactu** de los pedidos de la tienda a
través de la API M2M de **HazloListo** (ERP). Es la primera pieza del funnel WooCommerce → ERP
descrito en `docs/proyecto-woocommerce.md` del repositorio del ERP.

## Qué hace (v0.1.0 — MVP)

- **Emisión automática** al pasar el pedido a *Procesando* (pagado) o *Completado* (configurable).
- **Upsert del cliente** por id externo (`PUT /v1/clients/external/woocommerce/{id}`) → obtiene `cliente_id`.
- **Mapeo pedido → factura**: líneas de productos, envío y comisiones, en **céntimos** y base neta;
  **F1** (completa) si hay NIF o **F2** (simplificada) si no.
- **Crear + emitir** (`POST /v1/facturas` idempotente por pedido → `POST /v1/facturas/{id}/emitir`).
- **PDF con QR** descargado y **guardado localmente** en `wp-content/uploads/hazlolisto-facturas/`
  (listado de directorio bloqueado + nombre no adivinable); el enlace del pedido apunta al archivo
  local permanente, con *fallback* al enlace firmado remoto (`POST /v1/facturas/{id}/enlace-pdf`).
- **Checkout**: campo NIF/CIF + casilla "Quiero factura completa" (checkout clásico).
- **Reembolso total → rectificativa** (`POST /v1/facturas/{id}/rectificar` + emitir).
- **Mapeo de impuestos** opcional: tasa IVA → `tax_code` del catálogo `GET /v1/impuestos`
  (para exentas E1–E6, ISP, intracomunitario).
- Procesado **asíncrono** vía Action Scheduler (incluido en WooCommerce) con caída a síncrono.

## Requisitos

- WordPress ≥ 6.2, WooCommerce ≥ 7.0, PHP ≥ 7.4.
- Un tenant/emisor en HazloListo con credenciales **M2M** (OAuth2 client_credentials) de origen
  `woocommerce`, y una **serie** con actividad + tipo AEAT configurados.

## Actualizaciones OTA

El plugin se actualiza **por aire desde GitHub Releases** (no depende de WordPress.org). El
comprobador (`includes/class-hlvf-updater.php`) consulta el último *release* de
`alcaudon89/woocommerce-hazlolisto`, y si hay una versión mayor la ofrece en el flujo estándar de
actualización de plugins de WordPress (con su "Ver detalles" y su botón de actualizar).

Publicar una nueva versión:

1. Sube la versión en la cabecera de `hazlolisto-verifactu.php` (`Version:`) y en `HLVF_VERSION`.
2. `git commit` + `git push`.
3. Crea el release con el ZIP empaquetado:
   ```sh
   git archive --format=zip --prefix=woocommerce-hazlolisto/ -o dist/hazlolisto-verifactu.zip HEAD
   gh release create vX.Y.Z dist/hazlolisto-verifactu.zip --title "vX.Y.Z" --notes "Cambios…"
   ```
   El tag (`vX.Y.Z`) es la versión que ven los sitios instalados.

## Configuración

WooCommerce → Ajustes → **HazloListo**: URL de la API, Client ID/Secret, origen, emisor (UUID),
serie (UUID), disparador, mapa de IVA y captura de NIF.

## Estructura

```
hazlolisto-verifactu.php      Bootstrap y cabecera del plugin
includes/
  class-hlvf-plugin.php       Orquestador (hooks de estado, reembolsos, async)
  class-hlvf-settings.php     Pestaña de ajustes en WooCommerce
  class-hlvf-api-client.php   Cliente OAuth2 M2M + endpoints
  class-hlvf-invoicer.php     Mapeo pedido → factura + emisión + guardado del PDF
  class-hlvf-storage.php      Almacén local de PDF en uploads (carpeta protegida)
  class-hlvf-checkout.php     Campos de checkout (NIF, factura completa)
  class-hlvf-refunds.php      Reembolso → rectificativa
  class-hlvf-order-admin.php  Metabox y acción de emisión manual
  class-hlvf-updater.php      Actualizaciones OTA (GitHub Releases)
  class-hlvf-logger.php       Logs (WooCommerce)
uninstall.php                 Limpieza de opciones
```

## Pendiente (siguientes fases)

- Checkout de **bloques** (Store API additional fields).
- Rectificativa por **reembolso parcial** (mapeo de importes por línea).
- Validación **VIES** en vivo en el checkout (hoy formato + validación en el ERP).
- **Metering/tiers** y onboarding self-service (Fase 2 del proyecto).
- Empaquetado y publicación en WordPress.org.
