# Operar el diseño de la tienda y gastronomía

Esta configuración se aplica a una instalación de Bagisto. Cada canal tiene su propio diseño y sus propias opciones de retiro y delivery.

## Actualizar una instalación

1. Ejecutá `composer dump-autoload` para registrar el paquete Food.
2. Ejecutá `php artisan migrate --force` para agregar el historial del editor, las tablas de gastronomía y el encuadre opcional de las fotos de producto.
3. Ejecutá `npm run build` desde `packages/Webkul/Admin` y `packages/Webkul/Shop`, con las dependencias instaladas en cada paquete.
4. Ejecutá `php artisan optimize:clear` antes de reconstruir las cachés que use la instalación.

La migración de diseño agrega columnas opcionales a los bloques existentes. Las fotos existentes mantienen su presentación hasta guardar un encuadre. Gastronomía se habilita por canal y está desactivada inicialmente.

## Personalizar y publicar desde el panel

1. Abrí **Apariencia → Temas → Personalizar** en el tema predeterminado.
2. Elegí el canal y el idioma en el editor.
3. Abrí **Plantillas e historial de publicación** para ver las doce composiciones agrupadas por rubro. **Previsualizar** abre la portada y **Catálogo** abre una página interior con los datos del canal. **Aplicar como borrador** prepara la portada, la marca, el orden de las páginas y los bloques interiores de la plantilla. Al publicar se reemplazan la portada anterior y los bloques instalados por la plantilla anterior. El logo, el favicon, los bloques interiores que agregaste y los datos comerciales se conservan. Para diseñar sin plantilla, marcá **Empezar con un borrador de portada en blanco**, pulsá **Aplicar** y agregá bloques desde el editor.
4. Editá **Marca de la tienda** para ajustar el logo, el favicon, la paleta, la tipografía, las esquinas de los botones y el espaciado. Ordená los bloques arrastrándolos o con los botones de flecha.
5. Usá un bloque **Portada**, **Contenido estático** o carrusel para presentar contenido en portada o en páginas interiores. **Ubicación** define el tipo de página o área y **Posición en la página** permite mostrar el bloque **Antes del contenido** o **Después del contenido** nativo de esa área sin reordenar toda la región. **Ruta de la página de la tienda** permite limitar el bloque a un producto, categoría o página de contenido particular; si la ruta está vacía, el bloque se aplica al área completa. **Ancla de enlace (#)** asigna un identificador limpio al bloque con margen de desplazamiento superior para enlazar secciones internas sin editar HTML.
6. Usá el campo de ruta del marco de vista previa para ver una página de la tienda. Por ejemplo, ingresá `/search` para ver el catálogo. El checkout se previsualiza con un carrito válido de la sesión actual. El botón **Página 404 no encontrada** junto al campo de ruta abre el preview de esa página.
7. Probá los anchos móvil y de escritorio. Los cambios entran en vigor con **Publicar**. Para recuperar la publicación anterior, abrí el historial y confirmá la recuperación.

En **Diseño de páginas**, mové los bloques arrastrando el tirador o con los botones de flecha. Cada área tiene su lista de posiciones para los bloques nativos y personalizados. En el carrito podés ubicar el encabezado, el formulario y las recomendaciones. En el checkout podés mover el encabezado y el bloque de compra. Los pasos de dirección, envío y pago mantienen su secuencia dentro del bloque de compra.

En **Diseño de páginas → Encabezado**, agregá enlaces de campaña con su título y destino. Se muestran debajo de la navegación del catálogo. Para cambiar el orden de los enlaces o de las filas de una galería, usá el tirador o las flechas.

En ese grupo podés elegir una categoría del árbol de navegación y darle un título para el menú. El nombre del catálogo, la ruta y la jerarquía conservan sus datos de Catálogo. Eliminá la fila o vaciá el título para recuperar su nombre habitual. El grupo del aviso superior permite definir el texto, el enlace y en qué dispositivos aparece. Los campos vacíos toman los de **Configurar → General → Contenido → Oferta del encabezado**.

En **Diseño de páginas** también podés escribir el texto de búsqueda del encabezado, el título, la bajada y el botón del boletín, las acciones de compra en fichas y tarjetas, los avisos de catálogo, categoría y favoritos vacíos, las acciones del carrito, y los textos de Contacto y agradecimiento. En **Diseño de páginas → Producto** editá los rótulos de relacionados, recomendaciones y reseñas. En **Carrito** está el título de las sugerencias del carrito. En **Mi cuenta** están los títulos e introducciones de acceso, registro y recuperación, el título de restablecimiento y los avisos de direcciones, reseñas, pedidos y descargas vacíos. Cada campo vacío usa el texto traducido que trae el tema. La vista previa de `/checkout/onepage/success` usa un número de demostración y se puede recargar sin consumir un pedido de la sesión.

En **Marca de la tienda** podés elegir por separado la tipografía principal y la de títulos. Poppins y DM Serif Display se sirven desde Google Fonts con alternativas locales. Georgia, Trebuchet MS y las pilas del sistema y monoespaciada usan fuentes del dispositivo. Cada plantilla define su propia pareja inicial y se puede cambiar después de aplicarla. Para usar una tipografía propia, subí un archivo WOFF o WOFF2 de hasta 2 MB para el cuerpo, los títulos o ambos. Cada archivo se publica con el resto del borrador y el selector de fuente queda como respaldo.

En **Marca de la tienda** podés activar la paleta publicada del encabezado y escribir una introducción y firma comunes de correo. En **Plantilla de correo electrónico**, elegí la notificación para editar su asunto, introducción y firma. Si dejás los campos vacíos, se usa el asunto original y los textos comunes cuando existan. El selector de vista previa muestra el diseño con un dato de muestra sin enviar un correo. El logo específico del canal y su texto alternativo se configuran en **Ajustes → Canales → Diseño**; cuando ese logo está vacío y la paleta de correo está activa, los correos usan automáticamente el logo publicado en **Marca de la tienda**. El remitente y el transporte se editan desde **Configurar → Correo electrónico**.

En **Marca de la tienda → Impresiones en PDF · Paleta** podés aplicar el acento publicado al encabezado de la factura. El logo y el texto del pie se configuran en **Configurar → Ventas → Configuración de facturas → Impresiones en PDF**.

En **Diseño de páginas → Composición · Finalizar compra** podés editar el rótulo del acceso de invitado, el título del resumen y el texto de ejemplo de la nota. En **Composición · ¡Gracias por su pedido!** podés editar la descripción y el rótulo del botón de regreso a la tienda. Si dejás el rótulo de regreso vacío, toma el de Carrito. El mensaje del pedido generado por IA tiene prioridad cuando está disponible.

En **Composición · Producto → Plato** podés personalizar el título y la presentación del bloque de extras de gastronomía en la ficha y en la edición de extras del carrito. El menú de **Catálogo → Extras de gastronomía** administra grupos, opciones y precios.

El encuadre de la foto principal que guardás en **Catálogo → Productos → Imágenes** también se aplica a las tarjetas de grilla, lista y carrusel. Al vaciar ambos ejes vuelve la presentación original.

En **Configurar → General → General → Opciones de Unidades** elegí kilos o libras para el canal. Catálogo muestra los pesos y variantes en esa unidad y los guarda en kilos. La ficha respeta la unidad del canal cuando el atributo Peso está visible. Si un peso anterior se cargó como libras, abrí el producto con el canal configurado en libras, ingresá el valor que corresponde y guardalo. Los importadores y las integraciones siguen usando kilos.

En **Configurar → Ventas → Configuración de envío → Origen** el contacto y el identificador fiscal guardados se muestran en la factura junto con los demás datos del canal del pedido.

Las portadas, las galerías, los carruseles y los bloques de contenido estático admiten fondo, color de texto, tipografía, negrita y espaciado propios. En los grupos de elemento podés ingresar colores HEX para fondo y texto, elegir tipografía, grosor y alineación horizontal (izquierda, centrada o derecha), y ajustar por separado el tamaño de letra a partir de 768 px y por debajo de ese ancho. Un tamaño vacío usa el del tema. Un radio de 0 deja las esquinas rectas. Buscá esos grupos en el bloque correspondiente o dentro de **Diseño de páginas**.

| Dónde | Elementos con estilo independiente |
| --- | --- |
| Portada y carruseles | Título, descripción y enlace de la portada. Título de cada carrusel de productos o categorías. |
| Encabezado y pie | Campo de búsqueda, enlaces del pie y botón de suscripción. |
| CMS, búsqueda y categoría | Cuerpo de la página, título de resultados y descripción de la categoría. |
| Catálogo y producto | Detalles, nombres y botones de las tarjetas. Título, Agregar al carrito y Comprar ahora en la ficha. |
| Carrito y checkout | Títulos de los resúmenes, botón para continuar al checkout y botón para confirmar el pedido. |
| Cuenta | Bloques propios arriba o abajo del contenido, fondo y tipografía del área, enlaces de navegación, títulos y acciones de acceso, registro y recuperación de contraseña. |

En **Contenido estático → Editor visual** podés dar formato al texto, crear listas, enlaces y tablas, y ubicar el bloque en una zona o una ruta concreta. El editor HTML queda disponible para copiar y pegar código o insertar medios.

El carrusel de imágenes permite elegir deslizamiento, fundido o cambio instantáneo, ajustar la velocidad, desactivar la reproducción automática y cambiar el color, tamaño y forma de los puntos. Un tamaño de cero oculta los puntos. Los carruseles de productos y categorías tienen desplazamiento animado o instantáneo. Los carruseles respetan la preferencia de movimiento reducido del dispositivo.

En los carruseles de productos y categorías podés cambiar el texto y destino del enlace, mostrar u ocultar las flechas y escribir un aviso opcional para un conjunto vacío. Una falla de carga sigue su propio comportamiento y no muestra el aviso comercial de conjunto vacío.

La vista previa de una plantilla usa los productos y categorías del canal elegido. La portada permite cargar una foto propia. Si un carrusel de catálogo guardado con una versión anterior perdió el título, los filtros o la cantidad de columnas, abrilo en el editor y volvé a guardar esos valores.

En **Portada → Composición**, **Dividida** coloca la foto junto al texto en escritorio. **Foto a todo lo ancho** extiende la foto de borde a borde debajo del texto. **Dividida con foto de borde a borde en móvil** mantiene las dos columnas en escritorio y lleva la foto hasta los bordes laterales e inferior en móvil. Ajustá el encuadre horizontal y vertical entre 0 y 100. El 50 centra cada eje y el encuadre se aplica a todos los anchos. En una galería o carrusel de imágenes podés ajustar cada foto por separado.

En **Catálogo → Productos → Editar → Imágenes**, abrí **SEO de la imagen** en la foto. Ajustá ambos ejes entre 0 y 100 y usá **Listo** y **Guardar producto**. Para volver al encuadre anterior, vaciá ambos controles y guardá. El foco corresponde al activo compartido del producto y el texto alternativo sigue al idioma. La galería aplica el encuadre en móvil y escritorio. El zoom muestra el archivo original.

En **Diseño de páginas → Página 404**, editá el título, el texto introductorio y el botón que vuelve al inicio. Para colocar un bloque, elegí el área Página 404 en su campo de ubicación. El cambio sigue el circuito de borrador y publicación. La página conserva el estado HTTP 404.

En **Diseño de páginas → Confirmación de compra** y **Contacto** podés subir una imagen y agregar su texto alternativo. Usá **Eliminar** junto a la imagen para recuperar la ilustración de confirmación del tema o el formulario de Contacto sin ilustración. El medio cambia en la tienda al publicar. La confirmación se puede revisar con el pedido de demostración del editor.

En **Catálogo → Categorías**, elegí los atributos filtrables de la raíz del canal para la búsqueda general. Una categoría con atributos propios reemplaza esa lista. Una categoría sin atributos propios hereda la raíz. La vista previa aplica la misma regla al canal y al idioma que estás editando.

En **Diseño de páginas → Catálogo** y **Categoría**, los resultados vacíos pueden mostrar una bajada y un enlace opcional. Completá el texto y el destino para mostrar el enlace. En los mismos grupos podés dar estilo al panel de filtros. En **Diseño de páginas → Carrito**, el título y el aviso del minicarrito tienen sus propios controles de texto y estilo. En **Producto** se puede ajustar el estilo de las pestañas, los encabezados del acordeón móvil y los títulos de las recomendaciones. En **Comparación** se pueden ajustar la tabla y los controles de quitar elementos. En **Catálogo** también se puede fijar el título, la bajada y el estilo de los resultados por imagen. En **Mi cuenta** se puede agregar una introducción opcional a la pantalla de inicio.

En el selector de páginas de Apariencia podés abrir las vistas de Cuenta y de direcciones con ejemplos, incluidas la lista vacía y las pantallas de alta y edición. La vista previa usa datos sintéticos y mantiene los formularios inactivos. En **Diseño de páginas → Mi cuenta** están los controles de superficie y encabezado para Perfil, Direcciones, Pedidos, Favoritos, Reseñas, Descargas, Devoluciones, GDPR y Desistimiento.

En **Diseño de páginas → Producto**, cada grupo de tipos con opciones admite un título opcional y un estilo de superficie. Los productos existentes conservan la presentación anterior cuando esos campos están vacíos. Los valores y reglas de cada opción siguen en **Catálogo → Productos**.

En **Diseño de páginas → Mantenimiento**, ajustá el título, el estilo, una ilustración y los bloques de la página 503. El mensaje operativo se configura en **Ajustes → Canales**. El selector de vista previa muestra la página con estado 503 sin habilitar el mantenimiento. En **Diseño de páginas → Encabezado**, ajustá la superficie y los botones del aviso de cookies. Los textos y el comportamiento del consentimiento se administran en **Configurar → General → GDPR**.

### Programar una campaña

Con cambios sin publicar, abrí **Programar publicación** arriba de la lista de secciones y elegí cuándo se publica el borrador y, si querés, cuándo vuelve el diseño anterior. Las fechas usan la zona horaria del canal. Se publica el borrador como esté en ese momento. Publicar o restaurar a mano cancela la programación. Si al terminar la campaña hay otro borrador empezado, el diseño anterior vuelve recién cuando lo descartes. Hace falta que corra el programador de tareas (`php artisan schedule:run` cada minuto).

### Antes de abrir

**Configuración → Acerca de → Salud del sistema** muestra lo que falta: medios de pago, envíos, dirección del negocio, correo, contraseña inicial y, si vendés comida, modalidad de entrega y pago.

### Recordar carritos abandonados

En **Configuración → Ventas → Finalizar compra → Recordatorio de carrito abandonado**, activalo y elegí después de cuántas horas se envía. Llega una sola vez por carrito, solo a clientes registrados que aceptaron recibir correos de la tienda, e incluye el enlace para darse de baja. No se envía por carritos de más de una semana.

### Guía de talles

Creá un atributo de tipo **Archivo** en **Catálogo → Atributos**, por ejemplo «Guía de talles», marcalo como visible en la tienda y agregalo a la familia de ropa. En cada prenda subí el PDF o la imagen con las medidas, y aparece para descargar en la información adicional del producto.

## Activar retiro y delivery

1. En **Configuración → Ventas → Métodos de envío → Pedidos de gastronomía**, elegí el canal y activá la función y las modalidades que ofrecés.
2. Para delivery, configurá el código de país y los códigos postales. Separá los códigos con comas. Un prefijo como `11*` incluye todos los códigos que empiezan con `11`. Configurá el costo y el subtotal mínimo en la moneda base. Para tarifas diferenciadas, ingresá una zona por línea en **Tarifas por zona**. El formato es `país;códigos;tarifa;mínimo`. El sistema usa la primera zona que coincide. Si no coincide ninguna, evalúa el área general.
3. Configurá los días de atención, las horas de apertura y cierre, la duración de cada franja y el máximo de pedidos por franja. La agenda usa la zona horaria del canal, que se elige en **Configuraciones → Canales**, o `APP_TIMEZONE` si no elegiste ninguna. Acepta reservas para los próximos tres días calendario y ofrece turnos que empiezan al menos 15 minutos después de la hora actual.
4. Habilitá efectivo, transferencia o Stripe Checkout en los métodos de pago del canal. Efectivo y transferencia confirman el pedido y reservan los recursos en una misma operación.
5. Activá la nota del pedido en **Configuración → Ventas → Finalizar compra → Carrito** para recibir instrucciones del cliente.

### Envíos de los otros productos

En **Configuración → Ventas → Métodos de envío** hay dos métodos más, apagados hasta que los actives:

- **Tarifas por zona, peso e importe** cobra la primera fila que coincide con el pedido, así que poné las más específicas arriba. Usá `*` para cualquier país o código postal. El peso se compara con el cargado en los productos y el precio va en la moneda base. Si ninguna fila coincide, el método no se ofrece.
- **Retiro en la tienda** no cobra envío. Escribí la dirección y el horario en la descripción. Si cargaste la dirección en **Configuración → Ventas → Configuración de envío → Origen**, quien retira deja solo sus datos de contacto. Lo mismo pasa con el retiro de comidas. Los impuestos de esos pedidos se calculan con la dirección de la tienda.

Un carrito con comida y otros productos se entrega junto, en la franja de la comida. La tienda lo avisa en el carrito y en el checkout.

### Horarios, cupos y avisos

- **Horarios por día** acepta más de un rango por día y cierres después de medianoche. Si lo cargás, reemplaza la apertura, el cierre y los días generales.
- **Fechas especiales** cambia el horario de un día puntual. Con ambas horas vacías, ese día no se atiende.
- **Platos por turno** limita cada franja por cantidad de platos, además del máximo de pedidos.
- Elegí a cuántas porciones querés recibir el aviso de stock bajo de un ingrediente, y si el cliente recibe un correo cuando la comida se prepara y cuando está lista.

### Stripe Checkout

En **Configuración → Ventas → Métodos de pago → Stripe**, configurá las claves del modo elegido y el secreto de firma del canal. En Stripe, apuntá el webhook a `/stripe/webhook` y suscribilo a `checkout.session.completed` y `checkout.session.expired`, además de los eventos de reembolso y disputa que ya usa la integración. Ejecutá el planificador de Laravel con `php artisan schedule:run` cada minuto para recuperar eventos de expiración o pago que no llegaron.

Stripe se ofrece para franjas que comienzan en más de 31 minutos. El pedido queda en **Pago pendiente** y reserva el cupo, el inventario, los ingredientes y el uso del cupón antes de redirigir. El importe enviado a Stripe es el total del pedido en su moneda base. Mientras el pago esté abierto, el cliente puede volver a la misma sesión desde el checkout. Al confirmar el pago, el pedido pasa a cocina. Si Stripe confirma la expiración, se liberan los recursos y el cliente puede volver a elegir la franja o cambiar el pago. Para probar el flujo, usá el modo de prueba de Stripe.

## Cargar platos y extras

1. Creá un producto de tipo **Plato** desde **Catálogo → Productos**. Configurá el precio, inventario, categoría y visibilidad con los controles habituales. Usá **Horario del menú** para limitar en qué días y franjas se puede preparar el plato.
2. En **Catálogo → Extras de gastronomía**, creá un grupo y asignalo a uno o más platos usando sus SKU. Definí un mínimo de cero para grupos opcionales y un máximo de unidades por plato. Podés ofrecer tamaños con un grupo obligatorio con mínimo y máximo de uno y un recargo por tamaño. Para limitar un extra a un tamaño, elegilo en **Disponible solo con este tamaño**. Asigná ambos grupos a los mismos platos.
3. Agregá extras con su recargo unitario. Para compartir stock, cargá un ingrediente, asocialo a los extras que lo usan e indicá cuántas porciones consume cada unidad. Desactivá un extra para pausarlo.
4. En **Ventas → Pedidos**, abrí el pedido para ver extras, instrucciones, modalidad y franja. El panel de gastronomía permite avanzar de recibido a en preparación y luego a listo, retirado o entregado.
5. Si la tienda tiene varios idiomas, abrí **Nombres en otros idiomas** en el grupo y en cada extra. Los que dejes vacíos usan el nombre principal. La cocina siempre ve el nombre principal.
6. Para tomar un pedido por teléfono, creá el pedido desde **Ventas → Pedidos** y agregá el plato: el panel te pide tamaño y extras.
7. En **Ventas → Cocina** están todos los pedidos pendientes, por etapa y franja, con sus extras y la nota del cliente. Al entregar desde ahí se registra el envío y, si es efectivo contra entrega, la factura pagada. Una transferencia se factura a mano. Si ningún depósito cubre el pedido, el tablero avisa que hay que cargar el envío a mano.
8. Al cancelar un pedido antes de la entrega o retiro se libera el cupo. El sistema repone los ingredientes si el pedido todavía está en estado recibido.
9. En cada tarjeta de **Cocina**, **Imprimir comanda** abre el pedido en formato de ticket. **Reporte de comidas** muestra la demanda por horario y los platos y extras más pedidos entre dos fechas, sin contar los pedidos cancelados ni los que esperan pago.

### Importar platos

En la planilla de productos, usá `dish` en la columna `type` y, si querés, agregá estas dos columnas. Una celda vacía deja lo que el plato ya tenía y un guion (`-`) lo borra.

- `dish_extras`: nombres de grupos de extras que ya existen, separados por `|`. Por ejemplo, `Tamaño|Agregados`.
- `dish_hours`: días y horarios del menú, con lunes como 1 y domingo como 7, y hasta dos franjas por día. Por ejemplo, `1-5=12:00-15:00,20:00-23:30|6=20:00-01:00`.

## Restaurante de prueba

En una instalación separada con `APP_ENV=testing` y una base descartable ya instalada, ejecutá:

```bash
php artisan db:seed --class='Webkul\Food\Database\Seeders\RestaurantDemoSeeder'
```

Abrí `/qa-mushroom-pizza`, elegí el tamaño, agregá hongos y editá la selección en el carrito. El retiro está disponible en el horario configurado. Para probar delivery, usá una dirección de Estados Unidos con código postal que empiece con `10`, por ejemplo `10001`.

## Tiendas de muestra de ropa, electrónica y comercio general

En la instalación local de pruebas, con `APP_URL` apuntando al puerto del servidor, ejecutá `APP_ENV=testing php artisan db:seed --class='Database\Seeders\CommercialStorefrontDemoSeeder'`. Se crean los canales Orilla, Nexo y Almacén del Parque, cada uno con cuatro categorías, once productos con stock, una portada y fotos originales. Si falta Forno Sur, también se instala su menú y la configuración de retiro y delivery. El seeder de pruebas usa los flujos normales de catálogo, medios y publicación. La biblioteca de Apariencia aplica los diseños a los datos del canal que elijas.

Con el servidor local en el puerto 8089, los canales se abren en [Orilla](http://orilla.localhost:8089/), [Nexo](http://nexo.localhost:8089/) y [Almacén del Parque](http://almacen.localhost:8089/). El host de cada canal está configurado en Bagisto.

## Agregar una composición a la biblioteca

En `Webkul\Theme\StorefrontTemplates`, registrá un código y definí el rubro, la paleta, la composición, el orden de los componentes de catálogo y las tipografías de cuerpo y títulos. Usá los tipos registrados en `config/themes.php` y las áreas de `SectionPlacement`. `NativeLayout::REGIONS` define los bloques obligatorios y su orden inicial. `NativeLayout::ELEMENTS` registra los elementos nativos que consumen los estilos del editor. Las secciones se crean para todos los idiomas del canal. Verificá cada variante con el catálogo vacío y poblado, la vista previa, la publicación y la recuperación.
