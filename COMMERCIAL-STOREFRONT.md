# Operar el diseño de la tienda y gastronomía

Esta configuración se aplica a una instalación de Bagisto. Cada canal tiene su propio diseño y sus propias opciones de retiro y delivery.

## Actualizar una instalación

1. Ejecutá `composer dump-autoload` para registrar el paquete Food.
2. Ejecutá `php artisan migrate --force` para agregar el historial del editor y las tablas de gastronomía.
3. Ejecutá `npm run build` desde `packages/Webkul/Admin` y `packages/Webkul/Shop`, con las dependencias instaladas en cada paquete.
4. Ejecutá `php artisan optimize:clear` antes de reconstruir las cachés que use la instalación.

La migración de diseño agrega columnas opcionales a los bloques existentes. Gastronomía se habilita por canal y está desactivada inicialmente.

## Personalizar y publicar desde el panel

1. Abrí **Apariencia → Temas → Personalizar** en el tema predeterminado.
2. Elegí el canal y el idioma en el editor.
3. Abrí **Plantillas e historial de publicación** para ver las doce composiciones agrupadas por rubro. **Previsualizar** abre la portada y **Catálogo** abre una página interior con los datos del canal. **Aplicar como borrador** prepara la portada, la marca, el orden de las páginas y los bloques interiores de la plantilla. Al publicar se reemplazan la portada anterior y los bloques instalados por la plantilla anterior. El logo, el favicon, los bloques interiores que agregaste y los datos comerciales se conservan. Para diseñar sin plantilla, marcá **Empezar con un borrador de portada en blanco**, pulsá **Aplicar** y agregá bloques desde el editor.
4. Editá **Marca de la tienda** para ajustar el logo, el favicon, la paleta, la tipografía, las esquinas de los botones y el espaciado. Ordená los bloques arrastrándolos o con los botones de flecha.
5. Usá un bloque **Portada** para presentar texto, imagen y enlace. **Ubicación** define el tipo de página o área. **Ruta de la página de la tienda** permite limitar el bloque a un producto, categoría o página de contenido particular. Si la ruta está vacía, el bloque se aplica al área completa.
6. Usá el campo de ruta del marco de vista previa para ver una página de la tienda. Por ejemplo, ingresá `/search` para ver el catálogo. El checkout se previsualiza con un carrito válido de la sesión actual.
7. Probá los anchos móvil y de escritorio. Los cambios entran en vigor con **Publicar**. Para recuperar la publicación anterior, abrí el historial y confirmá la recuperación.

En **Diseño de páginas**, mové los bloques arrastrando el tirador o con los botones de flecha. Cada área tiene su lista de posiciones para los bloques nativos y personalizados. En el carrito podés ubicar el encabezado, el formulario y las recomendaciones. En el checkout podés mover el encabezado y el bloque de compra. Los pasos de dirección, envío y pago mantienen su secuencia dentro del bloque de compra.

En **Marca de la tienda** podés elegir por separado la tipografía principal y la de títulos. Poppins y DM Serif Display se sirven desde Google Fonts con alternativas locales. Georgia, Trebuchet MS y las pilas del sistema y monoespaciada usan fuentes del dispositivo. Cada plantilla define su propia pareja inicial y se puede cambiar después de aplicarla.

Las portadas, las galerías, los carruseles y los bloques de contenido estático admiten fondo, color de texto, tipografía, negrita y espaciado propios. En los grupos de elemento podés ingresar colores HEX para fondo y texto, elegir tipografía y grosor, y ajustar por separado el tamaño de letra a partir de 768 px y por debajo de ese ancho. Un tamaño vacío usa el del tema. Un radio de 0 deja las esquinas rectas. Buscá esos grupos en el bloque correspondiente o dentro de **Diseño de páginas**.

| Dónde | Elementos con estilo independiente |
| --- | --- |
| Portada y carruseles | Título, descripción y enlace de la portada. Título de cada carrusel de productos o categorías. |
| Encabezado y pie | Campo de búsqueda, enlaces del pie y botón de suscripción. |
| CMS, búsqueda y categoría | Cuerpo de la página, título de resultados y descripción de la categoría. |
| Catálogo y producto | Detalles, nombres y botones de las tarjetas. Título, Agregar al carrito y Comprar ahora en la ficha. |
| Carrito y checkout | Títulos de los resúmenes, botón para continuar al checkout y botón para confirmar el pedido. |
| Cuenta | Fondo y tipografía del área, enlaces de navegación, títulos y acciones de acceso, registro y recuperación de contraseña. |

El carrusel de imágenes permite elegir deslizamiento, fundido o cambio instantáneo, ajustar la velocidad, desactivar la reproducción automática y cambiar el color, tamaño y forma de los puntos. Un tamaño de cero oculta los puntos. Los carruseles de productos y categorías tienen desplazamiento animado o instantáneo. Los carruseles respetan la preferencia de movimiento reducido del dispositivo.

La vista previa de una plantilla usa los productos y categorías del canal elegido. La portada permite cargar una foto propia. Si un carrusel de catálogo guardado con una versión anterior perdió el título, los filtros o la cantidad de columnas, abrilo en el editor y volvé a guardar esos valores.

En **Portada → Composición**, **Dividida** coloca la foto junto al texto en escritorio. **Foto a todo lo ancho** extiende la foto de borde a borde debajo del texto. **Dividida con foto de borde a borde en móvil** mantiene las dos columnas en escritorio y lleva la foto hasta los bordes laterales e inferior en móvil. Ajustá el encuadre horizontal y vertical entre 0 y 100. El 50 centra cada eje y el encuadre se aplica a todos los anchos.

En **Catálogo → Categorías**, elegí los atributos filtrables de la raíz del canal para la búsqueda general. Una categoría con atributos propios reemplaza esa lista. Una categoría sin atributos propios hereda la raíz. La vista previa aplica la misma regla al canal y al idioma que estás editando.

## Activar retiro y delivery

1. En **Configuración → Ventas → Métodos de envío → Pedidos de gastronomía**, elegí el canal y activá la función y las modalidades que ofrecés.
2. Para delivery, configurá el código de país y los códigos postales. Separá los códigos con comas. Un prefijo como `11*` incluye todos los códigos que empiezan con `11`. Configurá el costo y el subtotal mínimo en la moneda base. Para tarifas diferenciadas, ingresá una zona por línea en **Tarifas por zona**. El formato es `país;códigos;tarifa;mínimo`. El sistema usa la primera zona que coincide. Si no coincide ninguna, evalúa el área general.
3. Configurá los días de atención, las horas de apertura y cierre, la duración de cada franja y el máximo de pedidos por franja. La agenda usa `APP_TIMEZONE`, acepta reservas para los próximos tres días calendario y ofrece turnos que empiezan al menos 15 minutos después de la hora actual.
4. Habilitá efectivo, transferencia o Stripe Checkout en los métodos de pago del canal. Efectivo y transferencia confirman el pedido y reservan los recursos en una misma operación.
5. Activá la nota del pedido en **Configuración → Ventas → Finalizar compra → Carrito** para recibir instrucciones del cliente.

### Stripe Checkout

En **Configuración → Ventas → Métodos de pago → Stripe**, configurá las claves del modo elegido y el secreto de firma del canal. En Stripe, apuntá el webhook a `/stripe/webhook` y suscribilo a `checkout.session.completed` y `checkout.session.expired`, además de los eventos de reembolso y disputa que ya usa la integración. Ejecutá el planificador de Laravel con `php artisan schedule:run` cada minuto para recuperar eventos de expiración o pago que no llegaron.

Stripe se ofrece para franjas que comienzan en más de 31 minutos. El pedido queda en **Pago pendiente** y reserva el cupo, el inventario, los ingredientes y el uso del cupón antes de redirigir. El importe enviado a Stripe es el total del pedido en su moneda base. Mientras el pago esté abierto, el cliente puede volver a la misma sesión desde el checkout. Al confirmar el pago, el pedido pasa a cocina. Si Stripe confirma la expiración, se liberan los recursos y el cliente puede volver a elegir la franja o cambiar el pago. Para probar el flujo, usá el modo de prueba de Stripe.

## Cargar platos y extras

1. Creá un producto de tipo **Plato** desde **Catálogo → Productos**. Configurá el precio, inventario, categoría y visibilidad con los controles habituales. Usá **Horario del menú** para limitar en qué días y franjas se puede preparar el plato.
2. En **Catálogo → Extras de gastronomía**, creá un grupo y asignalo a uno o más platos usando sus SKU. Definí un mínimo de cero para grupos opcionales y un máximo de unidades por plato. Podés ofrecer tamaños con un grupo obligatorio con mínimo y máximo de uno y un recargo por tamaño. Para limitar un extra a un tamaño, elegilo en **Disponible solo con este tamaño**. Asigná ambos grupos a los mismos platos.
3. Agregá extras con su recargo unitario. Para compartir stock, cargá un ingrediente, asocialo a los extras que lo usan e indicá cuántas porciones consume cada unidad. Desactivá un extra para pausarlo.
4. En **Ventas → Pedidos**, abrí el pedido para ver extras, instrucciones, modalidad y franja. El panel de gastronomía permite avanzar de recibido a en preparación y luego a listo, retirado o entregado.
5. Al cancelar un pedido antes de la entrega o retiro se libera el cupo. El sistema repone los ingredientes si el pedido todavía está en estado recibido.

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
