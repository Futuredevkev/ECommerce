# Registro de la auditoría

Punto de entrada para retomar el trabajo sin depender de la conversación. El detalle y la evidencia están en el [informe](2026-12-24-auditoria-integral.md); acá va el estado. Si se contradicen, vale Git y después este registro.

**Última actualización:** 25 de diciembre de 2026.

## Estado en una línea

Auditoría escrita, grupos 1 a 8, 10, 12 y 13 terminados; grupo 11 parcial (S-05); en rama y sin publicar. **El 25 de diciembre el responsable aprobó todas las propuestas y el orden.**

## Cómo retomar

1. Leer este archivo y las secciones J y M del informe.
2. Correr `git status`, `git branch -vv` y `git log --oneline e3f721d932..HEAD`, y comparar con «Ramas».
3. Mirar «Próximas tareas» y seguir desde la primera sin terminar.
4. No repetir lo que figura como confirmado, salvo que haya cambiado el código citado.
5. Al terminar cada tarea, actualizar este archivo antes de empezar otra.

**Significado de los estados:** *Confirmado* = reproducido o medido. *Estático* = visto en el código, sin ejecutarlo. *Corregido* = con commit y prueba que fallaba antes. *Mitigado* = reducido, no eliminado. *No revisado* = nadie lo miró. Nunca pasar algo a *Confirmado* o *Corregido* por figurar en un resumen.

## Propósito y objetivos

Tienda sobre Bagisto que el comerciante adapta a su rubro, diseña y publica sin programar, con gastronomía integrada (platos, extras, turnos, retiro y reparto). Es una deducción de `COMMERCIAL-STOREFRONT.md`, los perfiles de rubro y los commits: **el responsable todavía no la confirmó**. Detalle en M.1.

## Base, historia y arquitectura

- Base: Bagisto 2.5, `7a5c25c5ac`. Fork: 15 commits hasta `e3f721d932`. Etapas en la sección B.
- Mapa de capas, compra, comida y apariencia en la sección C.
- Archivos clave: `Shop/…/API/OnepageController.php` (compra), `Checkout/src/Cart.php`, `Sales/src/Repositories/OrderRepository.php`, `Food/src/Fulfillment.php` (agenda), `Food/src/ReservedCheckout.php`, `Stripe/src/Payment/MealCheckout.php`, `Theme/src/Repositories/SectionRepository.php`, `Attribute/src/CatalogProfiles.php` (rubros).

## Ramas

| Rama | Punta | Contenido | Publicada |
|---|---|---|---|
| `2.5` | `7a5c25c5ac` | Base de Bagisto | Sí |
| `codex/commercial-storefront` | `e3f721d932` | Trabajo original del fork | Sí |
| `audit/fixes-checkout` | `296073a7c9` | Grupo 1, 5 commits | No |
| `audit/fixes-security` | `73e26949f2` | Grupo 2, 5 commits, sale del grupo 1 | No |
| `audit/fixes-architecture` | `c6a47bd04c` | Grupo 3, sale del 2 | No |
| `audit/fixes-functional` | `25f09facff` | Grupo 4, 3 commits, sale del 3 | No |
| `audit/feature-food-agenda` | `da50103e9d` | Grupo 12, sale del 4 | No |
| `audit/feature-food-kitchen` | `39c8c7c0da` | Grupo 13, 2 commits, sale del 12 | No |
| `audit/fixes-database` | `e19a77c43a` | Grupo 5, 3 commits, sale del 13 | No |
| `audit/fixes-performance` | `48c8e0e362` | Grupo 6, 2 commits, sale del 5 | No |
| `audit/fixes-ux` | `4114bb4183` | Grupo 7, 4 commits, sale del 6 | No |
| `audit/fixes-a11y-seo` | `03dfc83715` | Grupo 8, 3 commits, sale del 7 | No |
| `audit/preventive` | `7e94cc6511` | S-05, sale del 8 | No |
| `audit/docs` | ver `git log` | Grupo 10: esta carpeta, CHANGELOG, UPGRADE y guía de operación | No |

`docs/audit/` está versionada desde la rama `audit/docs`. Sin push, las ramas siguen existiendo solo en este disco.

## Hallazgos

| ID | Estado | Referencia o pendiente |
|---|---|---|
| T-01 doble pedido, D-01 índice | Corregido | `00b6702e0c` |
| T-02 numeración | Corregido | `77be5c3517` |
| T-03 total de Stripe | Corregido | `d4663d19e8`; falta sandbox real |
| T-04 cobro sin pedido | Corregido | `599175d332`: queda registrado y avisado; el reembolso es manual |
| T-06 reembolso de comida | Corregido | `296073a7c9` |
| S-01 enlaces de email | Corregido | `411cdf7548` |
| T-05 PhonePe | Corregido | `20bec93313`; falta sandbox real |
| S-04 contraseña por defecto | Mitigado | `d2b0195221`: avisa, no la impide |
| S-02 dependencias | Mitigado | `c2686e0b00`: `composer audit` pasó de 22 a 2 paquetes (`laravel/ai`, `predis`), que exigen versión mayor |
| S-03 frontend sin fijar | Corregido | `73e26949f2`; `npm audit` en 0 |
| T-07 Stripe con filas bloqueadas | Corregido | `c6a47bd04c`; incluye desacople de `Food` y límite de 20 s |
| T-13 errores 500 de negocio | Corregido | `709d7af394`: 409 sin stock, 422 si falta un dato |
| T-14 pasarelas sin configurar | Corregido | `e35d192eae`: nacen apagadas y sin claves. Anotar en UPGRADE (grupo 10) |
| T-08, T-09, T-11 | Corregido | `25f09facff`: stock por canal, liberación manual, firma de cada canal |
| T-10 caché vaciada en cada pedido | Corregido | `b576565ba4`: solo se borra la página del plato cuyo extra se agota o vuelve |
| S-05 mensajes internos al comprador | Corregido | `7e94cc6511`: Stripe, carrito y favoritos; el detalle va al log |
| T-12 mantenibilidad | Pendiente | Sin errores conocidos; no se pueden borrar grupos de extras ni ingredientes |
| S-06 CSP | Fuera del plan | No es requisito y puede romper el editor |
| D-02 consultas por página | Medido, sin cambio | Son de la primera visita tras un cambio; después la caché de repositorios y de página las evita |
| D-03 reservas en listados | Corregido | `48c8e0e362`: de 12 consultas a 1 con 4 productos |
| D-04 claves foráneas y secciones retiradas | Corregido | `daf7261aec`, `a98c4b27d9` |
| D-05 | Estático, pendiente | Depende del despliegue |
| U-01 a U-05, U-08, U-09 | Corregido | `bb3bf067a6`, `f6d0cc4864`; U-09 solo cambia el contenido de ejemplo de instalaciones nuevas |
| U-06, U-07, U-10, U-12 | Corregido | `c85d923063`, `bd6649c7e4` |
| U-11 fuentes de Google | Mitigado | `de59f42b1c`: solo se piden las que se usan; una tienda con las de fábrica las sigue pidiendo |
| Estilos sin compilar de cocina, agenda y seguimiento | Corregido | `4114bb4183`; lo detectó la revisión visual, no las pruebas |

## Funcionalidades incompletas o faltantes

P-01 a P-24, en M.4, aprobadas el 25 de diciembre. **Implementadas con pruebas:** P-01, P-02, P-03, P-04, P-08, P-12 y P-21. El tablero, la agenda y el seguimiento todavía **no se miraron en un navegador**. El resto sigue *Estático* y sin implementar. Importantes: P-01 a P-09. Recomendadas: P-10 a P-18 y P-21. Opcionales: P-19, P-20, P-22, P-23 y P-24.

## Cobertura real

Reconstruida del historial de comandos: lista archivos abiertos o editados **por su nombre**, unos 180. Figurar no significa revisión línea por línea, y las búsquedas generales pasaron por más archivos.

| Paquete | Qué se miró |
|---|---|
| Food | Agenda, reservas, extras, ingredientes, tipo plato, transportista, panel del pedido, estados |
| Sales | Pedidos, ítems, facturas, reembolsos, transacciones, numeración, pagos sin pedido |
| Shop | Compra, sesión, recuperación, pedidos del cliente, retiro UE, vista previa, producto, emails |
| Admin | Pedidos, transacciones, usuarios, sesión, salud del sistema, avisos, apariencia, alta de pedido |
| Stripe, Paypal, PhonePe, PayU, PayGlocal, Payment | Controladores, clases de pago y pruebas principales |
| Razorpay | Clase de pago y prueba; el controlador no figura |
| Theme | Repositorio de secciones, ubicaciones, plantillas y cinco clases de sección |
| Checkout, CartRule, Core, Installer | Archivos centrales |
| Attribute, Customer, DataTransfer, Product, Shipping, User | Uno o dos archivos puntuales |

**Sin ningún archivo abierto por nombre:** BookingProduct, CMS, CatalogRule, Category, DataGrid, DebugBar, EUWithdrawal, FPC, GDPR, ImageCache, Inventory, MagicAI, Marketing, Notification, Omnibus, RMA, Rule, Sitemap, SocialLogin, SocialShare, Tax. Sus pruebas pasan, si las tienen; **su código no se da por auditado**.

## Pruebas

- Última corrida completa: 25 de diciembre, sobre `audit/preventive` (`7e94cc6511`), MySQL 8.0: 4.743 pasan, 3 omitidas, 0 fallan. Incluye todos los grupos terminados.
- Revisión visual en móvil, 768 px y 1280 px según la pantalla: producto, categoría, portada, checkout, cocina, agenda (sin cargar horarios) y seguimiento.
- El contenedor `bagisto-fix-db` guarda los datos en memoria: crearlo con `--skip-log-bin` y 1.900 MB, o se queda sin memoria.
- PostgreSQL 17: solo Sales, Stripe, checkout y pagos sin pedido, sobre el grupo 2. El 25 de diciembre, sobre el grupo 5: las cuatro migraciones nuevas van y vuelven, y pasan 282 pruebas de comida, checkout, Stripe, ventas y secciones. No se corrió la suite completa.
- MariaDB: sin probar; la imagen no está en esta máquina y descargarla requiere permiso.
- Catálogo de 5.000 productos y 150.000 valores, MySQL 8.0, sin caché: listado, filtro, orden y página 400 entre 0,27 y 0,71 s. Justo después de una carga masiva, con estadísticas sin actualizar, la misma consulta llegó a 68 s: conviene correr `ANALYZE TABLE` tras importar mucho. Con 20.000 no se midió: la base de prueba se quedó sin memoria.
- Las pruebas nuevas del grupo 4 no se corrieron contra el código anterior; las del 3 sí.
- Concurrencia real: un pedido por carrito (3 de 3) y 18 de 18 compras simultáneas.
- Contenedores de prueba en uso: `bagisto-fix` y `bagisto-fix-db`; se eliminan al terminar. `bagisto-showcase` y `bagisto-showcase-db` son del responsable: no tocarlos.

## Hallazgos nuevos

| ID | Estado | Detalle |
|---|---|---|
| T-15 facturas de otros pedidos | Corregido | `Order::hasOpenInvoice()` no agrupaba la condición: una factura impaga en cualquier pedido devolvía a «pago pendiente» los pedidos enviados después |
| T-16 devoluciones rechazadas | Descartado: es el diseño; la opción permite reabrir la misma devolución, no crear otra | `RMA/src/Helpers/Helper.php::getOrderItems` descuenta también las devoluciones rechazadas o canceladas; `getRemainingQtyAfterRMA` no |
| T-17 reglas de catálogo superpuestas | Sin efecto: ningún cálculo lee esa fecha | `CatalogRuleProductPrice` usa `min()` con un fin nulo y pierde la fecha de fin; falta ver si afecta el precio |

## Pendiente de investigar

- Los 21 paquetes. Leídos en parte: Tax (`Tax.php`), CatalogRule (los tres `Helpers`) y RMA (`Helper`, `RMARepository`, controlador de tienda). Siguen BookingProduct e Inventory, y después el resto.
- Sandbox real de cada pasarela, con reembolsos y disputas.
- MariaDB, PostgreSQL completo, Playwright, catálogo grande y carga sostenida.
- P-07 en pantalla y P-15 con una importación real.
- Los 24 diseños, idiomas de derecha a izquierda, lector de pantalla, entrega de emails, respaldos y despliegue.

## Decisiones y criterios

- Cada grupo en rama nueva, desde la punta de la anterior; pruebas que primero fallen; commits por tema.
- Efectivo contra entrega: se da por cobrado al entregar. Transferencia: la factura sigue a cargo del administrador.
- El aviso de «entregado» es el email de envío de Bagisto, para no mandar dos por lo mismo.
- Cupo por platos y aviso de stock se configuran por canal.
- Sin push, merge, force push, `reset --hard`, `clean` ni borrado de ramas sin autorización.
- Solo se audita lo que existe o está documentado. Las carencias van como propuestas, con su origen etiquetado.
- No se proponen Redis, servicios separados, aplicación móvil ni venta de terceros: nada los justifica.
- No reabrir los falsos positivos listados en `AGENTS.md`.
- No escribir valores de credenciales en estos documentos.
- El responsable autorizó avanzar entre grupos sin preguntar, después pidió frenar y el 25 de diciembre aprobó todo. Push y merge siguen sin autorización.

## Próximas tareas

1. Grupo 14 (P-06, P-14) y grupo 15 (P-09, P-07, P-13, P-15).
2. Grupo 9: ampliar pruebas (MariaDB, PostgreSQL completo, Playwright).
3. Sin responder: país de venta, foco y canales con comida (M.8). Frena solo P-18 y P-19.
4. Lo que queda del grupo 11 (T-12), grupos 16 a 18 y resto de propuestas aprobadas.

La revisión de paquetes sin abrir es de solo lectura y también está aprobada.

## Bitácora

| Fecha | Qué pasó |
|---|---|
| 2026-12-24 | Informe inicial; grupos 1 y 2 corregidos y probados |
| 2026-12-25 | Sección M con propuestas; grupos 3 en adelante en pausa |
| 2026-12-25 | Se crea este registro; investigación externa breve; P-21 pasa a Recomendado |
| 2026-12-25 | El responsable aprueba todas las propuestas y el orden; empieza el grupo 3 |
| 2026-12-25 | Grupos 3 y 4 terminados en rama; empieza el 12 |
| 2026-12-25 | Grupos 12 y 13 terminados en rama; suite completa en verde |
| 2026-12-25 | Grupos 5 y 6 terminados en rama; la máquina se reinició y se rearmó el entorno de prueba |
| 2026-12-25 | Grupos 7, 8 y 10 terminados; S-05 corregido; T-16 y T-17 descartados tras revisarlos |
