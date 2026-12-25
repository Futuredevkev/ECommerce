# Auditoría integral del ecommerce

Fecha: 24 de diciembre de 2026. Rama auditada: `codex/commercial-storefront` en `e3f721d932`. Base: Bagisto `2.5` en `7a5c25c5ac`.

Las secciones A a L describen el estado **antes** de las correcciones y se escribieron sin modificar código.

**Actualización del 25 de diciembre de 2026.** Los grupos 1 y 2 del plan están corregidos y commiteados en `audit/fixes-checkout` y `audit/fixes-security` (la segunda sale de la primera), sin push ni merge. Los grupos 3 a 11 están aprobados. Se agregó la sección M, con el análisis del producto y sus propuestas: **aprobadas el 25 de diciembre y todavía sin implementar**. El estado al día y cómo retomar están en el [registro](REGISTRO.md).

**Cómo leer la evidencia.** «Probado» = se ejecutó y se observó. «Integración» = probado por HTTP contra una tienda real local con MySQL 8. «Estático» = leído en el código, sin ejecutar. «No verificado» = falta comprobarlo. Prioridades: P0 crítico, P1 alto, P2 medio, P3 bajo, P4 preventivo. «Origen» distingue lo que ya traía Bagisto de lo que introdujo este fork.

## Resumen

La base es sólida y el fork respeta la arquitectura de Bagisto. La compra contra reembolso funciona de punta a punta y no hay sobreventa. No encontré ningún P0, pero **no recomiendo abrir la tienda al público antes de resolver siete problemas P1**, todos sobre dinero, pedidos o cuentas:

1. Dos envíos simultáneos del mismo carrito crean dos pedidos (probado, 3 de 3).
2. Con compradores simultáneos, algunos pedidos fallan por número repetido (probado, 3 de 18).
3. Stripe bloquea carritos legítimos con cupón por un centavo de diferencia (probado, 5 de 30 precios; lo introdujo el fork).
4. Un cobro de Stripe que no coincide con el carrito queda sin pedido, sin reembolso y sin aviso (probado).
5. Un tercero puede hacer que el enlace de recuperación de contraseña apunte a su propio dominio (probado).
6. Un pedido de comida reembolsado conserva el turno ocupado y la cocina lo puede seguir preparando (probado; del fork).
7. Las versiones fijadas de dependencias coinciden con unos 90 avisos de seguridad publicados (comprobado contra Packagist; no se probó cuáles son explotables aquí).

**Desde el punto de vista del producto (sección M):** la tienda y su editor cumplen lo que prometen. Gastronomía vende bien, pero le falta operar: el pedido entra correctamente y después la cocina, el cliente y los horarios quedan cortos. En los demás rubros, la carencia principal es el envío, limitado a tarifa fija o gratis.

## A. Estado general

| Aspecto | Valoración | Motivo |
|---|---|---|
| Madurez | Buena base, no lista para producción | Quedan los P1 anteriores |
| Arquitectura | Buena | Paquetes, repositorios y eventos respetados; acoplamientos puntuales |
| Calidad de código | Buena | Pint sin problemas en 2.784 archivos; algunos archivos demasiado grandes |
| Pruebas | Muy buena cobertura funcional | 4.648 pruebas: 4.645 pasan y 3 se omiten; faltan pruebas de concurrencia |
| UX/UI | Correcta | Compra clara; ajustes de accesibilidad y SEO |
| Seguridad | Buena en permisos y aislamiento | Fallas en enlace de recuperación y dependencias |
| Rendimiento | Correcto con catálogo chico | No se midió con catálogo grande |
| Escalabilidad | Limitada | La numeración de pedidos falla con pocos compradores a la vez |

## B. Reconstrucción histórica

- **Base:** Bagisto 2.5 (`7a5c25c5ac`, 10 de diciembre de 2026). El fork está 15 commits adelante y 0 atrás.
- **Cambios propios:** 747 archivos, +27.135/−2.921 líneas, del 12 al 18 de diciembre.
- **Ramas y remotos:** ramas locales `2.5` y `codex/commercial-storefront`. `origin` es Bagisto y `ecommerce` es el repositorio propio; `ecommerce/main` coincide con la base, así que nada del fork está integrado todavía.

| Etapa | Commits | Contenido |
|---|---|---|
| Editor comercial y comida | `437f3a6a5a`, `364864ff52` | Diseños de portada, paquete `Food`, emails |
| Ajustes y desacople | `ec639d00ca`–`7873e27641` | Checkout y Stripe separados de `Food`; retiro de temas pagos |
| Escala por canal | `867ee8e10e`, `d79a385cc7` | Ingredientes por canal, catálogos por canal |
| Pagos | `3a427a133c` | Conciliación de Stripe |
| Editor avanzado | `1c126aa017`, `44ac55ba92`, `e3f721d932` | Capas adaptables, edición por elemento |
| Formato | `d7485ae486` | Prettier sobre 143 archivos |

**Desviaciones:** commits muy grandes que mezclan temas (hasta 256 archivos) y dificultan revisar o revertir. No se actualizaron `CHANGELOG`, `UPGRADE`, `README`, `packages/Webkul/AGENTS.md` ni `phpunit.xml`. `COMMERCIAL-STOREFRONT.md` habla de doce composiciones y el código define 24.

**Problemas introducidos por el fork:** T-03, T-06, T-07, T-08, T-09, T-10, T-11 y T-12. El resto viene de Bagisto.

## C. Mapa de arquitectura

- **Capas:** `app/` es una cáscara; la lógica vive en `packages/Webkul/*`. Rutas → controladores → repositorios → modelos, con contrato y proxy por entidad.
- **Compra:** `Shop` (API de checkout) → `Checkout` (carrito) → `CartRule`/`Tax`/`Shipping` → `Payment` y pasarelas → `Sales` (pedido, factura, reembolso) → `Inventory`.
- **Comida:** `Food` se engancha por eventos (`checkout.shipping.carriers`, `checkout.payment.allowed`, `checkout.order.save.*`). Agrega platos, extras, ingredientes, turnos y estados de cocina.
- **Pago de comida con Stripe:** `ReservedCheckout` crea el pedido pendiente, reserva turno, ingredientes y cupón, y recién entonces abre la sesión de Stripe. Una tarea por minuto concilia o libera.
- **Apariencia:** `Theme` guarda secciones con borrador, publicación e historial; `Admin` edita y `Shop` dibuja.
- **Infraestructura:** caché de página completa, cola y tareas programadas. La imagen Docker de producción usa cola en base de datos, worker y programador, con depuración desactivada.
- **Acoplamientos que quedan:** `Stripe` importa clases de `Food` y llama a un controlador de `Shop` para validar; `Shop` y `FPC` mencionan `Food`.

## D. Matriz funcional

| Funcionalidad | Estado | Evidencia | Problema | Prioridad |
|---|---|---|---|---|
| Inicio, categorías, producto | Verificado mediante integración | Navegación a 375, 768 y 1440 px | Sin `h1` en categoría | P3 |
| Búsqueda | Verificado mediante pruebas | Suite Shop y API | Sin `h1` | P3 |
| Filtros y orden | Verificado mediante pruebas | API con precio y orden | Orden inicial «Más caros primero» | P3 |
| Carrito y cantidades | Verificado mediante integración | Rechaza 0, negativos, exceso e inexistentes | — | — |
| Cupones | Verificado mediante pruebas | Suite; límite de intentos y bloqueo de fila | Con Stripe, T-03 | P1 |
| Impuestos y envío | Verificado mediante pruebas | Suites Tax y Shipping | — | — |
| Compra como invitado, contra reembolso | Verificado mediante integración | Pedido completado desde la pantalla | Doble envío, T-01 | P1 |
| Pedidos simultáneos | Fallido | 3 de 18 con error 500 | T-02 | P1 |
| Stripe estándar | Verificado mediante pruebas, con API simulada | Suite y pruebas propias | T-03, T-04 | P1 |
| PayPal, Razorpay, PayU, PayGlocal | Verificado mediante pruebas, con API simulada | Suites propias | Sin prueba en sandbox real | P2 |
| PhonePe | Verificado estáticamente, con error | Lectura del controlador | T-05 | P2 |
| Inventario y última unidad | Verificado mediante integración | 4 compradores, 1 unidad: 1 vendida | Mensaje técnico al perdedor | P2 |
| Facturas, envíos, reembolsos | Verificado mediante pruebas | Suites Admin y Sales | — | — |
| Comida: turnos, extras, zonas | Verificado mediante pruebas | Suite Shop | T-08 en varios canales | P2 |
| Comida: reembolso | Fallido | Prueba propia | T-06 | P1 |
| Cuenta, direcciones, pedidos | Verificado mediante pruebas | Suite y revisión de propiedad | — | — |
| Ingreso | Verificado mediante pruebas | Límite de intentos en el controlador | — | — |
| Recuperar contraseña | Fallido en seguridad | Prueba propia | S-01 | P1 |
| Favoritos, comparar, reseñas | Verificado mediante pruebas | Suite Shop | — | — |
| RMA, GDPR, retiro UE | Verificado mediante pruebas | RMA y GDPR no tienen suite propia | — | P3 |
| Editor de apariencia | Verificado mediante pruebas | Suite Admin y carga en navegador | No se probó cada diseño | P3 |
| Permisos del panel | Verificado mediante pruebas | Pruebas de ACL y cruce de rutas | — | — |
| Emails | Verificado mediante pruebas | Con envío simulado | Entrega real no probada | P2 |
| Sitemap y robots | Verificado mediante integración | Responden 200 | Sitemap vacío hasta generarlo | P3 |
| API REST/GraphQL externa | No aplicable | No está instalada | — | — |

## E. Hallazgos técnicos

### T-01 · Doble pedido por doble envío — P1 · Origen: Bagisto
- **Lugar:** `packages/Webkul/Shop/src/Http/Controllers/API/OnepageController.php`, `storeOrder`.
- **Evidencia (integración):** dos solicitudes simultáneas con la misma sesión y el mismo carrito crearon dos pedidos, 3 de 3 veces.
- **Causa:** no hay bloqueo por carrito ni control de pedido previo salvo en «comprar ahora»; `orders.cart_id` no es único. Solo protege el botón deshabilitado.
- **Consecuencia:** pedidos e inventario duplicados ante reintentos de red o doble toque.
- **Solución:** reutilizar el bloqueo de carrito que el fork ya tiene (`CartRepository::withLockedPaymentCart`) y devolver el pedido existente. Agregar un índice en `orders.cart_id`. No imponer unicidad sin revisar antes los datos y el flujo de reserva, que puede dejar un pedido cancelado y otro nuevo para el mismo carrito.

### T-02 · Pedidos rechazados por número repetido — P1 · Origen: Bagisto, agravado en comida
- **Lugar:** `Sales/src/Generators/OrderSequencer.php`, `OrderRepository::createOrderIfNotThenRetry`.
- **Evidencia (integración):** con 6 compradores a la vez, en tres rondas, 3 de 18 recibieron error 500 por clave duplicada en `orders.increment_id`.
- **Causa:** el número es «último id + 1», leído sin bloqueo; se reintenta como máximo 3 veces.
- **Agravantes (estático):** la reserva de comida intenta una sola vez. PayPal Smart Button captura el dinero **antes** de crear el pedido, así que una falla ahí deja un cobro sin pedido.
- **Solución:** contador con bloqueo por canal, compatible con MySQL, MariaDB y PostgreSQL, conservando prefijos y formato. Revisar también la numeración de facturas, que usa el mismo mecanismo.

### T-03 · Stripe bloquea carritos válidos por redondeo — P1 · Origen: fork
- **Lugar:** `Stripe::matchesCart` y `prepareLineItems`; control agregado en `StripeController::redirect`.
- **Evidencia (prueba con carrito real y suma de Stripe simulada):** con cupón, 5 de 30 precios quedaron bloqueados; sin cupón, 0 de 2. Ejemplo: 12,35 con 21 % de impuesto y 10 % de descuento da 13,45 en la tienda y 13,44 en Stripe.
- **Consecuencia:** el comprador vuelve al carrito, siempre, con un mensaje que habla de un pago ya iniciado que no existió.
- **Causa:** la tienda redondea el total una vez; a Stripe se le mandan líneas, impuesto y descuento redondeados por separado.
- **Solución:** hacer que lo enviado sume exactamente el total de la tienda, asignando la diferencia a una línea. Conservar el control: protege contra cobros equivocados. Confirmar en el sandbox de Stripe.

### T-04 · Cobro sin pedido, reembolso ni aviso — P1 · Origen: Bagisto, ampliado por el fork
- **Lugar:** `StripeController::placeOrder` y webhook. Razorpay, PayU, PayGlocal y PhonePe comparten el patrón (estático).
- **Evidencia (prueba):** un pago confirmado que no coincide con el carrito responde 200 `order_not_placed`; 0 pedidos, 0 reembolsos, 0 líneas de registro, 0 notificaciones.
- **Consecuencia:** el cliente paga y nadie en la tienda se entera.
- **Solución:** guardar el pago huérfano, avisar al administrador y permitir resolverlo. El reembolso automático es una decisión de negocio.

### T-05 · PhonePe — P2 · Origen: Bagisto · Estático
- El retorno exitoso guarda el número del pedido *previo* (`$existingOrder?->id`), que es nulo si el pedido se acaba de crear: el comprador que pagó termina en el carrito en vez de la confirmación.
- Es la única pasarela con webhook sin bloqueo entre retorno y webhook: puede duplicar pedidos.

### T-06 · Reembolso de comida incompleto — P1 · Origen: fork
- **Lugar:** `Food/src/Providers/FoodServiceProvider.php`, `MealStatusController.php`.
- **Evidencia (prueba):** tras reembolsar todo, el pedido queda cerrado, la reserva sigue «recibida», el turno sigue ocupado y la cocina pudo pasarla a «en preparación».
- **Causa:** `Food` solo escucha cancelaciones, y un pedido ya cobrado por Stripe no se puede cancelar, solo reembolsar.
- **Solución:** escuchar `sales.refund.save.after`; ante reembolso total, liberar el turno y bloquear la cocina. Devolver ingredientes solo si no empezó la preparación.

### T-07 · Llamada a Stripe con filas bloqueadas — P2 · Origen: fork
- **Lugar:** `ReservedCheckout::start`, `MealReservationRepository::lockChannel`.
- **Evidencia:** el orden de operaciones es estático. El efecto del bloqueo está probado: con la fila de `channels` retenida, crear carritos, pedidos y clientes en ese canal espera hasta agotar el tiempo; leer no se ve afectado.
- **Agravante:** no hay tiempo máximo configurado para las pasarelas.
- **Consecuencia:** si Stripe se demora, se frena toda la tienda, no solo la comida.
- **Solución:** reservar en una transacción corta, llamar a Stripe afuera y compensar si falla. Bloquear una fila propia del turno en vez de `channels`. Fijar tiempos máximos.

### T-08 · Extras compartidos entre canales — P2 · Origen: fork · Estático
Los grupos de extras son globales, pero cada opción apunta a un ingrediente de un solo canal. Un plato vendido en dos canales pierde extras en el segundo. La búsqueda de ingredientes no muestra el canal, y la migración asigna los ingredientes previos al canal de menor id.

### T-09 · Reservas trabadas sin salida manual — P2 · Origen: fork · Estático
Mientras espera el pago, un pedido no se puede cancelar. Si cambian las claves de Stripe o se detiene el programador de tareas, el administrador no puede liberar turno, ingredientes ni cupón.

### T-10 · La caché completa se vacía con cada pedido de comida — P2 · Origen: fork · Estático
Todo pedido que consume ingredientes borra la caché de todos los canales. Con caché en archivos, el borrado puede esperar hasta 30 s y fallar después de guardado el pedido.

### T-11 · Webhooks de reembolso y disputa con varias cuentas de Stripe — P2 · Origen: fork · Estático
El canal viaja en la sesión y no en el cargo. Con una cuenta por canal y una sola URL, esos avisos se validan con el secreto equivocado y se rechazan.

### T-12 · Mantenibilidad — P3 · Origen: fork
- Archivos muy grandes: `SectionRepository` (~1.080 líneas), `studio-script.blade.php` (843), `NativeLayout.php` (715).
- Rutas de `Food` definidas en el proveedor de servicios; consultas directas en sus repositorios; sin carpeta de pruebas propia.
- No se pueden borrar grupos de extras ni ingredientes. Las secciones retiradas se acumulan sin limpieza.

### T-13 · Errores de negocio devueltos como error 500 — P2 · Origen: Bagisto
Sin stock en el último momento o sin dirección, el checkout responde 500. Con depuración activa expone rutas internas. Debe responder 409 o 422 con un mensaje claro.

### T-14 · Pasarelas sin configurar visibles — P2 · Origen: Bagisto
En una instalación nueva el checkout ofrece 9 medios de pago (probado); 7 son pasarelas externas activas por defecto. Stripe, por ejemplo, se considera disponible porque trae claves de relleno. Hay que desactivarlas antes de publicar.

## F. UX/UI, accesibilidad y SEO

**Funciona bien:** sin desborde horizontal en portada, producto ni checkout móvil; compra en una página; filtros fijos al pie en móvil; textos traducidos; vista previa del editor correcta.

| ID | Hallazgo | Prioridad |
|---|---|---|
| U-01 | Categoría, búsqueda y carrito sin `h1`; en la portada el `h1` es el texto promocional; el checkout tiene dos | P3 |
| U-02 | Sin URL canónica en ninguna página revisada; sin etiquetas para redes en portada y categoría; filtros y orden pueden generar contenido duplicado | P2 |
| U-03 | Checkout sin `autocomplete`: el teléfono no puede completar la dirección solo | P2 |
| U-04 | El selector de país no tiene etiqueta accesible asociada | P2 |
| U-05 | Teléfono como texto común: no abre el teclado numérico | P3 |
| U-06 | Empresa es el primer campo y la identificación fiscal también se muestra al consumidor final | P3 |
| U-07 | En móvil, «Agregar al carrito» queda bajo la primera pantalla (986 px) y no es fijo | P3 |
| U-08 | Puntos del carrusel de 16 px, por debajo de los 24 px recomendados | P3 |
| U-09 | Imágenes distintas de la portada comparten el mismo texto alternativo | P3 |
| U-10 | Orden inicial «Más caros primero» | P3 |
| U-11 | Fuentes de Google cargadas en todas las páginas, aunque se elija otra tipografía: velocidad y privacidad | P3 |
| U-12 | A 768 px los filtros ocupan casi la mitad del ancho | P3 |

## G. Seguridad

### Vulnerabilidades probadas

**S-01 · Enlace de recuperación manipulable — P1 · Origen: Bagisto.** Al pedir la recuperación de una cuenta con un encabezado `X-Forwarded-Host` falso, el email generado contiene `https://evil.example/customer/reset-password/…`. Si la víctima abre el enlace, el atacante obtiene el token. Causa: la dirección se arma con el host recibido y el proyecto confía en todos los proxies.

`AGENTS.md` registra `trustProxies(at: '*')` como decisión asentada, por la dirección IP y HTTPS. Esta consecuencia es distinta y **le corresponde decidirla al mantenedor**. La solución propuesta no toca esa decisión: armar el enlace con el dominio configurado del canal o aceptar solo dominios conocidos. No observé contaminación de la caché con el host falso en las tres páginas probadas. No probé el equivalente del panel, que conviene corregir igual.

### Riesgos que requieren validación

- **S-02 · Dependencias — P1.** 22 paquetes de `composer.lock` coinciden con unos 90 avisos publicados; entre ellos `laravel/framework` 13.44.1, `symfony/http-foundation` 8.1.12, `guzzlehttp/guzzle` 7.17.0 y `phpseclib` 4.0.4. El cruce lo hizo un script propio: confirmar con `composer audit`. Muchos avisos pueden no aplicar a este uso.
- **S-03 · Frontend sin versiones fijadas — P2.** `package-lock.json` está ignorado: los builds no son reproducibles y no se pudieron auditar esos paquetes.
- **S-04 · Credenciales por defecto — P2.** La instalación no interactiva crea un administrador con contraseña conocida y documentada. Hay que cambiarla antes de publicar.
- **S-05 · Mensajes de excepción al comprador — P3.** Stripe muestra el texto original del error en compras que no son de comida.
- **S-06 · Sin política de seguridad de contenido (CSP) — P4.** Requiere cuidado: el editor usa estilos incrustados.

### Verificado y correcto
Acceso por dueño en pedidos, direcciones, descargas, RMA y favoritos; permisos del panel; límite de intentos de ingreso, cupones y recuperación; firma de webhooks; precios recalculados en el servidor; sin secretos detectados en los commits del fork; vistas previas protegidas.

## H. Rendimiento y base de datos

| ID | Hallazgo | Evidencia | Prioridad |
|---|---|---|---|
| D-01 | `orders.cart_id` sin índice, consultado por casi todas las pasarelas | `EXPLAIN`: recorre toda la tabla | P2 |
| D-02 | Portada 125 consultas, categoría 148, producto 204, carrito 112, sin caché de página | Medido; buena parte son lecturas y escrituras de la caché en base de datos, con caché fría | P3 |
| D-03 | Consulta repetida de reservas: una por producto de ese tipo en el listado | Medido: 10 en una página | P3 |
| D-04 | Relaciones de `Food` sin clave foránea: canal del ingrediente, carrito y canal de la reserva | Estático | P3 |
| D-05 | Cola síncrona por defecto en `.env.example`: emails dentro de la compra | Estático; la imagen de producción lo corrige | P2 si no se usa esa imagen |

Montos en `decimal(12,4)`: correcto. Con la caché de página, la portada bajó de 1,10 s a 0,07 s. Son tiempos de un equipo local cargado: sirven para comparar, no como referencia de producción. **No se midió con miles de productos.**

## I. Deuda técnica

| Deuda | Impacto | Costo |
|---|---|---|
| Creación de pedidos sin bloqueo ni numeración segura | Alto | Medio |
| Pagos huérfanos sin gestión | Alto | Medio |
| Dependencias atrasadas | Alto | Bajo a medio |
| Falta de pruebas de concurrencia | Alto | Bajo |
| Lógica de cierre de pedido repetida en cada pasarela | Medio | Alto |
| `Food` y `Stripe` acoplados | Medio | Medio |
| Archivos grandes del editor | Medio | Alto |
| Documentación desactualizada | Bajo | Bajo |

## J. Plan de corrección

Cada grupo va en una rama nueva desde `e3f721d932`, con commits chicos, pruebas que primero reproduzcan la falla y sin merge automático.

| # | Grupo y rama | Incluye | Listo cuando |
|---|---|---|---|
| 1 | Críticos de compra · `audit/fixes-checkout` | T-01, T-02, T-03, T-04, T-06, D-01 | Las pruebas de esta auditoría pasan: un carrito, un pedido; 18 de 18 compras simultáneas; 0 precios bloqueados; todo cobro visible |
| 2 | Seguridad e integridad · `audit/fixes-security` | S-01, S-02, S-03, S-04, T-05 | Enlace siempre con dominio propio; `composer audit` sin avisos aplicables |
| 3 | Arquitectura · `audit/fixes-architecture` | T-07 y desacople de `Stripe` y `Food` | Ninguna llamada externa con filas bloqueadas |
| 4 | Funcionalidad · `audit/fixes-functional` | T-08, T-09, T-11, T-13, T-14 | Pruebas con dos canales y liberación manual |
| 5 | Base de datos · `audit/fixes-database` | D-04 y limpieza de secciones retiradas | Migraciones probadas en los tres motores |
| 6 | Rendimiento · `audit/fixes-performance` | T-10, D-02, D-03 y prueba con catálogo grande | Medición antes y después |
| 7 | UX/UI · `audit/fixes-ux` | U-06, U-07, U-10, U-11, U-12 | Revisión visual en tres tamaños |
| 8 | Accesibilidad y SEO · `audit/fixes-a11y-seo` | U-01 a U-05, U-08, U-09 | Compra completa con teclado |
| 9 | Pruebas · `audit/tests` | Suite de `Food`, concurrencia, Playwright del checkout | Corren en CI |
| 10 | Documentación · `audit/docs` | CHANGELOG, UPGRADE, guías, 24 diseños | Coincide con el código |
| 11 | Preventivos · `audit/preventive` | S-05, T-12 | Según necesidad |

Estado: grupos 1 y 2 terminados en rama; 3 a 11 pendientes. Los grupos 12 a 18, de propuestas funcionales, están en la sección M.6 y también fueron aprobados.

## K. Riesgos y dependencias

- T-01 va antes que T-04: resolver pagos huérfanos necesita un cierre de pedido que no duplique.
- T-02 cambia la numeración: hay que conservar el formato y arrancar del último número real.
- T-03 toca montos cobrados: exige probar en el sandbox de Stripe antes de publicar.
- T-07 cambia el orden de la reserva: hacerlo después del grupo 1, con sus pruebas ya en pie.
- S-02 puede cambiar comportamientos: actualizar en su propio commit y correr todas las suites.
- Los índices y claves foráneas sobre tablas con datos necesitan respaldo y revisión de duplicados.
- Tocar el núcleo de Bagisto complica futuras actualizaciones. T-01, T-02, T-05 y S-01 son buenos candidatos para proponer también a Bagisto.

## L. Verificaciones pendientes

- Pagos reales en sandbox de cada pasarela, incluidos reembolsos y disputas.
- MariaDB, y PostgreSQL completo: en PostgreSQL 17 solo se probaron Sales, Stripe, checkout y pagos sin pedido.
- Suite Playwright: no se ejecutó. Tampoco se comprobó si la CI corrió en el repositorio propio.
- Catálogo grande y carga sostenida.
- Los 24 diseños uno por uno, los idiomas de derecha a izquierda y lectores de pantalla.
- Entrega real de emails, respaldos y restauración, monitoreo y despliegue.
- Código de los 21 paquetes que no se abrieron; la lista está en el [registro](REGISTRO.md).
- T-08, T-09, T-10 y T-11: confirmar con una prueba antes de corregir.

## M. Análisis del producto y su propósito

### M.1 Qué es y qué busca

No hay un documento formal de visión. Esta lectura sale de `COMMERCIAL-STOREFRONT.md`, los commits propios, los ocho perfiles de rubro y las 24 composiciones. **Conviene que la confirmes.**

| Pregunta | Respuesta | Base |
|---|---|---|
| ¿Qué es? | Una tienda sobre Bagisto adaptable a distintos rubros, con gastronomía integrada | Documentado |
| ¿Qué problema resuelve? | Que un comerciante arme, cambie y publique su tienda sin programar | Deducido de la guía |
| ¿Para quién? | Comercios de ropa, electrónica, hogar, belleza, deporte, almacén, comida y tiendas generales, solos o combinados | Perfiles y plantillas |
| ¿Qué experiencia ofrece? | Diseño propio por canal e idioma, vista previa fiel, historial, y retiro o delivery por turnos | Documentado |
| ¿Qué calidad pretende? | Comercial: el editor se describe como «commercial storefront» e incluye tiendas de muestra | Deducido |

### M.2 Estado de las capacidades

| Capacidad | Estado | Motivo |
|---|---|---|
| Diseño por canal, borrador, publicación e historial | Completa | Cumple la guía |
| Perfiles de rubro, atributos y filtros | Completa | Preparan familias, filtros y tipo de producto |
| Venta general: catálogo, carrito, checkout, cuenta | Completa | Con las correcciones del grupo 1 |
| Envíos fuera de gastronomía | Parcial | Solo tarifa fija o gratis (P-06) |
| Venta de comida: platos, extras, cupos, zonas | Completa en un canal; parcial en varios | T-08, P-04, P-09 |
| Operación de comida: cocina, avisos, cierre | Iniciada, incompleta | P-01, P-03, P-07, P-08 |
| Agenda | Parcial | P-02, P-04 |
| Pago en línea de comida | Parcial | P-05, T-07, T-09 |
| Puesta en marcha | Deficiente | T-14, P-10 |

### M.3 Coherencia

- **Funciona bien en conjunto:** elegir un rubro en el canal prepara atributos, filtros, tipo de producto sugerido y gastronomía. Diseño, catálogo y correo comparten la marca.
- **Se rompe después de la compra de comida:** hay un circuito para la cocina y otro para el pedido, sin conexión entre sí ni con el cliente.
- **Es desigual entre rubros:** la comida tiene zonas y retiro; el resto, no.
- **Es desigual por canal e idioma:** el diseño los respeta; la agenda y los extras, no.

### M.4 Propuestas

No encontré carencias nuevas de nivel **Crítico**. Las fallas que impedían funciones esenciales eran T-01 a T-04 y T-06, ya corregidas en rama y pendientes de integrar.

Cada propuesta indica su origen: *requisito documentado*, *necesidad funcional justificada* (deducida del propósito) o *sugerencia opcional*. Ninguna es un requisito documentado incumplido: P-05 es una limitación que la propia guía declara. Las complejidades son estimaciones relativas. La evidencia es estática salvo que se indique otra cosa.

### Importante

#### P-01 · Vista de cocina por turno
*Necesidad funcional justificada*
- **Qué falta:** una pantalla con los pedidos del día ordenados por turno y estado, para avanzar cada uno desde ahí.
- **Evidencia:** el estado de cocina solo se ve y se cambia dentro de cada pedido; la lista de pedidos no tiene columnas de turno, modalidad ni estado de cocina.
- **Relevancia:** la guía promete pasar el pedido de recibido a entregado, pero nada muestra qué preparar primero.
- **Beneficio:** cocina ordenada, menos olvidos y demoras.
- **Dependencias:** ninguna; usa las reservas existentes y el permiso `sales.orders.meal_status`.
- **Complejidad:** Media.
- **Si no se hace:** con varios pedidos por turno hay que abrirlos uno por uno.

#### P-02 · Horarios reales de un restaurante
*Necesidad funcional justificada*
- **Qué falta:** más de una franja por día (almuerzo y cena), cierre después de medianoche, horarios distintos según el día y cierres puntuales por feriado o demanda.
- **Evidencia:** hay una sola apertura y un solo cierre para todos los días; si el cierre no es posterior a la apertura, no se ofrece ningún turno. Cada plato también admite una única franja diaria.
- **Relevancia:** sin horarios correctos se venden turnos que el local no atiende.
- **Beneficio:** la agenda coincide con la operación.
- **Dependencias:** conviene hacerlo junto con P-04.
- **Complejidad:** Media.
- **Si no se hace:** un local que cierra a la 1:00 no puede ofrecer esa hora, y uno con corte a la tarde debe limitar plato por plato.

#### P-03 · Avisar al cliente cómo avanza su comida
*Necesidad funcional justificada*
- **Qué falta:** un aviso cuando el pedido está en preparación, listo o entregado, y ese estado visible en su cuenta. Los invitados necesitan un enlace propio.
- **Evidencia:** el cambio de estado solo actualiza la reserva: no dispara eventos ni emails, y las vistas del cliente no lo muestran. Bagisto sí avisa creación, factura, envío, reembolso y cancelación.
- **Relevancia:** quien retira necesita saber cuándo ir.
- **Beneficio:** menos llamadas y esperas.
- **Dependencias:** plantillas de email en 23 idiomas; el enlace de invitado debe usar el dominio de confianza (S-01).
- **Complejidad:** Baja a media.
- **Si no se hace:** el cliente no se entera de que su comida está lista.

#### P-04 · Zona horaria por canal
*Necesidad funcional justificada*
- **Qué falta:** usar la zona del canal en la agenda y poder elegirla en el panel.
- **Evidencia:** `channels.timezone` existe y otras partes del núcleo la usan, pero la agenda lee la zona global y el panel no muestra el campo.
- **Relevancia:** la guía define diseño y gastronomía por canal; un canal puede estar en otra zona.
- **Beneficio:** sucursales con horario correcto.
- **Dependencias:** ninguna; los turnos ya se guardan en UTC.
- **Complejidad:** Baja.
- **Si no se hace:** con canales en zonas distintas, los turnos se ofrecen a la hora equivocada. Con una sola zona no afecta.

#### P-05 · Pago con tarjeta para turnos próximos
*Mejora de una limitación documentada*
- **Qué falta:** ofrecer Stripe también cuando faltan menos de 31 minutos.
- **Evidencia:** la guía y el código limitan Stripe a turnos que empiezan en más de 31 minutos, lo que dura la sesión de pago.
- **Relevancia:** es la única pasarela en línea para comida; lo pedido para ya queda en efectivo o transferencia.
- **Beneficio:** más ventas inmediatas pagadas.
- **Dependencias:** después de T-07 (grupo 3); hay que cerrar la sesión desde la tienda antes del turno y probar en el sandbox.
- **Complejidad:** Media a alta.
- **Si no se hace:** se pierden ventas con tarjeta de último momento.

#### P-06 · Envíos para los rubros que no son comida
*Necesidad funcional justificada*
- **Qué falta:** tarifas por zona, peso o importe, y retiro en el local.
- **Evidencia:** los únicos métodos generales son tarifa fija (por pedido o por unidad) y gratis. Zonas y retiro existen solo para gastronomía. El envío gratis desde un monto ya se puede lograr con reglas de carrito.
- **Relevancia:** hay diseños y perfiles para ropa, electrónica, hogar y deporte; un sillón y una remera no cuestan lo mismo de enviar.
- **Beneficio:** costos reales sin perder margen.
- **Dependencias:** peso cargado en los productos; se puede reutilizar el formato de zonas existente.
- **Complejidad:** Media.
- **Si no se hace:** la tienda cobra de más o absorbe la diferencia.

#### P-07 · Tomar pedidos de comida desde el panel
*Necesidad funcional justificada*
- **Qué falta:** elegir tamaño y extras al crear un pedido en el panel.
- **Evidencia:** el alta tiene pantallas para siete tipos de producto y ninguna para platos, aunque el plato exige elegir opciones. Verificado estáticamente; falta probarlo en pantalla.
- **Relevancia:** los pedidos por teléfono o mostrador son habituales en gastronomía.
- **Beneficio:** todos los pedidos comparten turnos, ingredientes y cocina.
- **Dependencias:** ninguna.
- **Complejidad:** Media.
- **Si no se hace:** esos pedidos quedan afuera y el cupo deja de ser confiable.

#### P-08 · Unir la entrega con el cierre del pedido
*Necesidad funcional justificada*
- **Qué falta:** al marcar retirado o entregado, completar también el envío y, si corresponde, la factura.
- **Evidencia:** avanzar la cocina cambia únicamente la reserva; el pedido sigue su propio circuito.
- **Relevancia:** son dos circuitos para el mismo hecho.
- **Beneficio:** menos trabajo doble y reportes fieles.
- **Dependencias:** decidir cuándo se da por cobrado el efectivo.
- **Complejidad:** Media.
- **Si no se hace:** pedidos ya entregados siguen abiertos.

#### P-09 · Extras e ingredientes en varios idiomas
*Necesidad funcional justificada*
- **Qué falta:** traducir los nombres de grupos y opciones.
- **Evidencia:** se guardan como texto único, mientras el resto del catálogo se traduce.
- **Relevancia:** el producto trabaja con 23 idiomas y diseño por idioma.
- **Beneficio:** menú coherente en cada idioma.
- **Dependencias:** hacerlo junto con T-08, que cambia la misma estructura.
- **Complejidad:** Media, con migración.
- **Si no se hace:** una tienda bilingüe muestra los extras en un solo idioma.

### Recomendado

#### P-10 · Guía de puesta en marcha
*Necesidad funcional justificada*
- **Qué falta:** una lista en el panel, según el rubro, con lo pendiente antes de publicar: pagos, envíos, correo, horarios y contraseña.
- **Evidencia:** no hay guía en el panel; una instalación nueva ofrece pasarelas sin configurar (T-14).
- **Relevancia:** el producto apunta a que el comerciante opere sin programar.
- **Beneficio:** publicar sin errores.
- **Dependencias:** ampliar «Salud del sistema»; resolver T-14.
- **Complejidad:** Media.
- **Si no se hace:** los olvidos se descubren con clientes reales.

#### P-11 · Publicación programada del diseño
*Sugerencia opcional*
- **Qué falta:** elegir cuándo empieza y termina una portada.
- **Evidencia:** hay borrador, publicación e historial, pero ninguna fecha.
- **Relevancia:** la guía ya contempla enlaces de campaña.
- **Beneficio:** campañas sin trabajo nocturno.
- **Dependencias:** programador de tareas y el historial existente.
- **Complejidad:** Media.
- **Si no se hace:** hay que publicar y revertir a mano.

#### P-12 · Aviso de ingrediente por agotarse
*Necesidad funcional justificada*
- **Qué falta:** notificar al administrador al llegar a un mínimo configurable.
- **Evidencia:** el inventario marca stock bajo (1 a 5) solo al abrir esa pantalla.
- **Relevancia:** sin el ingrediente, el extra deja de venderse.
- **Beneficio:** reposición a tiempo.
- **Dependencias:** sistema de notificaciones existente.
- **Complejidad:** Baja.
- **Si no se hace:** se descubre cuando ya se perdió la venta.

#### P-13 · Pedir solo los datos necesarios para retirar
*Necesidad funcional justificada*
- **Qué falta:** no exigir dirección completa si se retira en el local.
- **Evidencia:** el checkout valida la dirección antes de ofrecer modalidades y no distingue el retiro.
- **Relevancia:** para retirar alcanzan nombre y contacto.
- **Beneficio:** compra más corta en el móvil.
- **Dependencias:** reglas de impuestos y facturación por dirección.
- **Complejidad:** Media.
- **Si no se hace:** más pasos y abandono.

#### P-14 · Reglas claras para carritos mixtos
*Necesidad funcional justificada*
- **Qué falta:** explicar o separar la entrega cuando hay comida y otros productos.
- **Evidencia:** con un plato en el carrito, solo se ofrece la entrega de gastronomía para todo.
- **Relevancia:** el catálogo mixto es una opción prevista.
- **Beneficio:** el comprador entiende por qué cambian envío y pagos.
- **Dependencias:** P-06.
- **Complejidad:** Baja si se explica; alta si se divide el pedido.
- **Si no se hace:** quien está fuera de la zona de reparto no puede comprar el resto junto con la comida.

#### P-15 · Menú por importación
*Necesidad funcional justificada*
- **Qué falta:** cargar extras y horarios junto con los platos.
- **Evidencia:** el importador acepta el tipo plato, pero no contempla extras ni horarios. No se probó si los platos importados quedan bien indexados.
- **Relevancia:** un menú grande a mano es lento.
- **Beneficio:** alta rápida de restaurantes.
- **Dependencias:** T-08 y P-09.
- **Complejidad:** Media.
- **Si no se hace:** carga manual plato por plato.

#### P-16 · Disponibilidad real en los datos para buscadores
*Defecto existente*
- **Qué falta:** informar «sin stock» cuando corresponde.
- **Evidencia:** el dato estructurado del producto dice siempre «en stock»; se publica solo si está activada esa opción.
- **Relevancia:** la tienda ya ofrece esa función.
- **Beneficio:** resultados de búsqueda veraces.
- **Dependencias:** ninguna.
- **Complejidad:** Baja.
- **Si no se hace:** buscadores muestran disponible algo agotado.

#### P-17 · Recuperar carritos abandonados
*Sugerencia opcional*
- **Qué falta:** un recordatorio por email, con consentimiento.
- **Evidencia:** existe el reporte de carritos abandonados, pero ninguna acción.
- **Relevancia:** el dato ya está y hoy no se aprovecha.
- **Beneficio:** recupera ventas.
- **Dependencias:** consentimiento (GDPR) y correo configurado.
- **Complejidad:** Media.
- **Si no se hace:** el reporte queda solo informativo.

#### P-18 · Alérgenos por plato y por extra
*Sugerencia opcional*
- **Qué falta:** declarar alérgenos y mostrarlos.
- **Evidencia:** solo hay un atributo de texto para ingredientes y los extras no tienen ninguno.
- **Relevancia:** el sistema incluye funciones para vender en la Unión Europea, donde informar alérgenos es obligatorio.
- **Beneficio:** compra más segura.
- **Dependencias:** confirmar el país de venta.
- **Complejidad:** Baja a media.
- **Si no se hace:** si se vende comida en la UE, hay riesgo legal; en ese caso pasa a Importante.

#### P-21 · Cupo por carga de trabajo
*Necesidad funcional justificada*
- **Qué falta:** limitar cada turno por cantidad de platos, no solo de pedidos.
- **Evidencia:** el cupo cuenta pedidos: uno de diez platos ocupa lo mismo que uno de uno. Otros sistemas ya limitan por ítems o minutos de preparación ([Owner.com](https://help.owner.com/en/articles/15083053-how-do-i-limit-how-many-orders-my-kitchen-accepts-at-once), [Tillster](https://www.tillster.com/blog/how-order-throttling-can-improve-your-delivery-amp-kitchen-operations)), y hay operadores que se quejan del límite por pedidos ([foro de Square](https://community.squareup.com/t5/Food-Beverage/How-is-everyone-dealing-with-order-throttling-kitchen-capacities/m-p/802438)).
- **Relevancia:** el cupo existe para no saturar la cocina, y así no mide su carga.
- **Beneficio:** horarios que se pueden cumplir.
- **Dependencias:** ninguna obligatoria; conviene hacerlo con P-02.
- **Complejidad:** Media.
- **Si no se hace:** unos pocos pedidos grandes desbordan un turno que figura con lugar.

### Opcional

Todas son sugerencias.

| ID | Qué | Por qué es relevante hoy | Beneficio | Dependencias | Complejidad | Si no se hace |
|---|---|---|---|---|---|---|
| P-19 | **Pasarela local:** cobrar con un medio habitual del país del comerciante | están Stripe, PayPal y cuatro pasarelas orientadas a India; la guía está en español rioplatense y no hay ninguna latinoamericana | mayor alcance de cobro | país de venta; cuenta en la pasarela | Media a alta | se vende con lo que ya existe |
| P-20 | **Comanda imprimible:** imprimir el pedido para la cocina | no hay formato de comanda | cocina sin pantalla | P-01 | Baja | se usa la pantalla |
| P-22 | **Reporte por turno y extra:** mostrar demanda por franja y extras más vendidos | los reportes no distinguen gastronomía | mejores decisiones de compra y personal | datos acumulados | Media | se decide sin datos |
| P-23 | **Guía de talles:** mostrar una tabla de medidas en ropa | hay atributo de talle, sin tabla | menos devoluciones | ninguna; hoy se puede aproximar con un bloque de contenido | Baja | queda como contenido manual |
| P-24 | **Textos iniciales con IA por rubro:** proponer textos de portada y descripciones | el paquete `MagicAI` ya está integrado; las plantillas no lo aprovechan | publicar más rápido | proveedor con costo por uso | Media | se escribe a mano |

### M.5 Revisado con el criterio de alcance

- **U-02 (URL canónica) se mantiene:** el producto ya tiene sitemap, metadatos y datos estructurados, así que completa una función existente.
- **S-06 (CSP) sale del plan:** no figura en ningún requisito y puede romper el editor. Queda como nota preventiva.
- **No propongo** aplicación móvil, programa de puntos, venta de terceros, API externa, Redis ni servicios separados: nada en el proyecto los justifica.
- **No es una carencia** la analítica: el panel permite agregar scripts propios.

### M.6 Orden sugerido

| # | Grupo | Incluye | Condición |
|---|---|---|---|
| 12 | Agenda correcta | P-04, P-02 | Ninguna |
| 13 | Operación de cocina | P-01, P-03, P-08, P-12, P-21 | Ninguna |
| 14 | Envíos generales | P-06, P-14 | Ninguna |
| 15 | Comida completa | P-09 junto con T-08, P-07, P-13, P-15 | Grupo 4 |
| 16 | Pago próximo | P-05 | Grupo 3 y sandbox de Stripe |
| 17 | Publicación y venta | P-10 junto con T-14, P-11, P-16, P-17, P-18 | Grupo 4 |
| 18 | Opcionales | P-19, P-20, P-22 a P-24 | Según uso real |

### M.7 Innovación: en qué puede diferenciarse

Investigación externa breve (tres búsquedas, sobre resúmenes de resultados y no sobre un estudio de mercado). La diferencia posible no es una función aislada, sino **unir en una tienda propia el diseño por rubro con la operación real del local**.

| Oportunidad | Qué muestra el mercado | Lectura para este producto |
|---|---|---|
| Agenda que entiende la cocina (P-02, P-21) | Los sistemas gastronómicos limitan por ítems o minutos | Es la más valiosa: combina la agenda con recetas e ingredientes, que ya existen |
| Campañas programadas (P-11) | [Shopify](https://www.shopify.com/news/winter-26-edition-merchant) ya anuncia programación de temas en su panel | Iguala una expectativa; no diferencia por sí sola |
| Ayuda con IA para el diseño (P-24) | Shopify permite pedir cambios desde su editor | Solo suma si usa el rubro y el catálogo reales; tiene costo por uso |
| Retiro con menos datos (P-13) | [Baymard](https://baymard.com/research/checkout-usability) señala que la cantidad de campos pesa más que la de pasos | Mejora justificada; no es innovación |

### M.8 Lo que solo puede decidir el responsable

1. **País o países de venta:** define P-18 y P-19.
2. **Peso de la gastronomía:** si es el foco, van primero 12 y 13; si es un rubro más, primero 14.
3. **Uno o varios canales con comida:** define la urgencia de P-04, P-09 y T-08.

## Respuestas directas

| Pregunta | Respuesta |
|---|---|
| ¿Cuál era la arquitectura original? | Bagisto modular sobre Laravel: paquetes, repositorios y eventos |
| ¿Qué cambió y por qué? | Editor visual, comida, catálogos por canal y conciliación de Stripe, para venderla como tienda multirubro |
| ¿Se respetó? | En lo esencial sí; quedan acoplamientos puntuales |
| ¿Qué funciona de punta a punta? | Compra de invitado contra reembolso. Lo demás tiene pruebas automáticas, sin validación en servicios reales |
| ¿Qué está incompleto? | Operación de cocina, agenda, extras en varios canales y envíos generales (sección M). El reembolso de comida y los pagos huérfanos se corrigieron en el grupo 1 |
| ¿La compra es confiable? | Para un comprador a la vez, sí. Con simultaneidad, todavía no |
| ¿Pagos y pedidos son consistentes? | No siempre: T-01, T-03 y T-04 |
| ¿El inventario resiste la concurrencia? | Sí, en la prueba de última unidad |
| ¿La experiencia es realmente buena? | Clara y ordenada; faltan autocompletado y accesibilidad para ser muy buena |
| ¿Y en móvil? | Usable y sin desbordes en lo revisado |
| ¿Qué impide escalar? | Numeración de pedidos, bloqueo del canal y vaciado total de caché |
| ¿Qué corregir primero? | Integrar los grupos 1 y 2; después, grupos 3 y 4 y la agenda y cocina (12 y 13) |
| ¿Qué mantener tal cual? | Bloqueo de inventario, reserva de turnos, eventos genéricos, borrador/publicación, permisos, imagen de producción |
| ¿Qué sería complejidad innecesaria? | Microservicios, reescribir el editor o sumar Redis u otro buscador sin mediciones que lo justifiquen |

## Pruebas ejecutadas

Entorno desechable: PHP 8.4.28, MySQL 8.0, sin Internet durante las suites. Ya fue eliminado.

| Prueba | Resultado |
|---|---|
| Suite Shop | 923 pasan |
| Suite Admin | 2.367 pasan |
| Suite Installer | 34 pasan |
| Resto de suites | 1.321 pasan, 3 omitidas |
| Pint | Sin problemas en el proyecto |
| Traducciones | 374 de 374 |

En la primera corrida fallaron 19 pruebas (6 de Shop, 12 de Admin y 1 del resto) porque los grupos corrían a la vez y compartían la carpeta de discos simulados. Repetidos por separado, los archivos afectados de Shop y Admin pasaron completos (230 de 230) y la prueba restante también.
