# OdontoSmart — Correcciones técnicas en revisión

Esta rama incorpora correcciones de la auditoría del 10/12/2026. **No se considera
lista para producción ni para usar tarjetas reales.** Es un proyecto académico
con pagos simulados. No sustituye pruebas de seguridad, integración y concurrencia.

## Preparación para probar en Laragon

1. Hacer respaldo SQL de `odontosmart_db` en phpMyAdmin.
2. Traer la rama de revisión con Git Bash:
   ```bash
   cd /c/laragon/www/odontosmart
   git fetch origin
   git switch -c fix/auditoria-2026-12-10 --track origin/fix/auditoria-2026-12-10
   ```
3. En phpMyAdmin, seleccionar `odontosmart_db` y ejecutar una sola vez:
   - `DB/migraciones/2026_12_10_citas_unicas.sql`
   - `DB/migraciones/2026_12_10_productos_unicos.sql`
   Si hay un mensaje de duplicidad, detenerse y revisar los datos; no eliminarlos
   automáticamente. La migración no se ejecuta con `git pull`.
4. Reiniciar Apache y probar como Cliente, Administrador, Médico y Recepcionista.

## Cambios de seguridad y funcionalidad

- Facturas: autenticar y comprobar que sean propias o que tenga rol administrativo.
- Carrito: verificar propietario, roles, tokens CSRF y cantidades positivas.
- Pago simulado: validar antes de abrir transacción; venta, pago, detalles,
  stock, lotes y vaciado del carrito de forma atómica.
- Lotes: descuento FEFO solo de lotes vigentes. Productos antiguos sin
  lotes se descuentan del stock general.
- Servicios: acceso visible desde el menú; los servicios no reducen
  inventario físico al registrar una venta.
- Promociones: elegir una promoción activa de manera determinista por producto
  (ID más alto); almacenar descuento en detalles de venta.
- Citas: control de permiso en POST, estados y cancelación con CSRF; reserva
  por odontólogo. La unicidad ante concurrencia se refuerza con migración.
- Inventario: no usar `MAX(id_producto)`; producto y lote en transacción,
  validación de número de lote y fecha de caducidad obligatoria.
- Salidas HTML: escape de nombres/descripciones en catálogos, carrito,
  facturas, inventario e informes.
- Autenticación: limitar 15 intentos fallidos por IP en 15 minutos.
- Configuración MySQL: variables de entorno opcionales y errores internos
  solo en logs; valores locales originales siguen como predeterminados.
- Interfaz: menú sin emojis, iconos SVG y hojas de estilo compartidas.

## Nuevas pantallas de ventas y promoción

- **Cliente > Mis compras:** `modulos/ventas/mis_compras.php` muestra únicamente
  las compras del usuario autenticado y permite abrir sus facturas.
- **Administrador > Promociones:** `modulos/ventas/gestion_promociones.php`
  crea campañas con descuento porcentual o monto fijo, selecciona productos,
  define fechas de inicio/fin y activa o desactiva campañas existentes.
- Los descuentos se aplican automáticamente a través de la vista SQL
  `v_productos_con_promocion` en el carrito y al procesar la venta.
- El pago/facturación muestra subtotal antes del descuento, descuento y
  subtotal con descuento sin restar el importe dos veces.
- El historial de ventas ahora distingue un histórico general de los totales
  diarios, semanales y mensuales; la columna de usuario no se llama vendedor.
- No requieren migración SQL nueva: reutilizan las tablas `promociones`,
  `promocion_productos` y `ventas` existentes.

### Prueba manual de RF-19

1. Ir como administrador a **Promociones**.
2. Crear una campaña de **10 %** para **Guantes de Látex**, con fecha de inicio
   anterior al momento de la prueba y vencimiento futuro, sin solapar otras
   promociones del mismo producto.
3. Como cliente, agregar una unidad (precio habitual ₡3.500) al carrito:
   subtotal esperado ₡3.150; impuesto simulado al 13 % ₡409,50 y total ₡3.559,50.
4. Probar cancelación de la compra y, si corresponde, procesar una compra simulada.
   Verificar el desglose de descuento en la factura y en la base de datos.
5. Como administrador, **Desactivar** la campaña y confirmar que el precio base
   vuelve a aplicarse a carritos/ventas posteriores.
6. Como cliente, revisar **Mis compras**. Probar acceso directo a
   `factura.php?id_venta=` con una venta de otra cuenta: debe rechazarse.

**Nota:** cuando coinciden varias campañas para un artículo, el código elige
la promoción vigente con mayor `id_promocion`, sin acumular descuentos.
Se recomienda no superponer campañas durante la presentación.

## Nueva experiencia de facturación y bitácora (11/12/2026)

- El menú **Mis compras** y el **Historial de ventas** ahora abren un
  comprobante en un **modal accesible**, sin pestañas nuevas.
- El comprobante usa un formato de **ticket térmico**, con nombre de clínica,
  cliente, número, fecha, artículos, descuentos, impuestos y total.
- El botón **Imprimir** usa la impresión del navegador y una hoja de estilos
  de 80 mm; **Vista completa** se conserva como respaldo.
- Al terminar una compra simulada se redirige al historial correspondiente
  y se abre el comprobante en el modal (patrón Post/Redirect/Get).
- Se mantuvieron las rutas originales `factura.php` y `admin_factura.php`;
  ambas usan una plantilla compartida y siguen autorizando las consultas.
- La bitácora incorpora búsqueda por texto, filtro por acción y paginación
  de 25 eventos. No se borró ningún registro.
- La nueva prueba automática `tests/factura_smoke.php` revisa permisos,
  pertenencia de las facturas y representación de sus importes. La sintaxis
  del JavaScript del modal también se comprueba en CI.
- El comprobante sigue siendo **de demostración**, no una factura
  electrónica válida ante la Administración Tributaria.

### Pruebas manuales antes de fusionar

1. Como **Cliente**, abrir **Mis compras** y pulsar **Ver factura**:
   el comprobante debe aparecer en el modal sin salir de esa página.
2. Confirmar **Cerrar**, tecla **Esc**, **Imprimir**, y **Vista completa**.
3. Como **Administrador**, abrir **Historial de ventas** y repetir la prueba.
4. Procesar una **compra simulada**: debe volver al historial correcto
   y abrir automáticamente el nuevo comprobante.
5. Como Cliente, intentar abrir la URL de una factura de otro usuario:
   debe responder que no existe y no mostrar datos.
6. Si la factura tiene promoción, los importes netos deben coincidir
   con los ya guardados (sin volver a restar el descuento).
7. En **Bitácora**, buscar `VENTA_SIMULADA`, filtrar por
   `PROMOCION_CREAR` y recorrer los resultados con Anterior/Siguiente.
8. En móvil, comprobar el tamaño del modal y la facilidad para cerrarlo.

## Segunda auditoría de lógica e interfaz — 11/12/2026

### Problemas corregidos

1. **Carrito de compras:** sustituimos el único botón de resta por controles
   `− / cantidad / +` y un botón **Eliminar** independiente. La cantidad
   mínima es una unidad; al restar desde uno no se borra el producto.
   Las operaciones requieren POST + CSRF, comprueban el propietario y bloquean
   los registros con `SELECT ... FOR UPDATE`.
2. **GET sin mutaciones:** consultar el carrito ya no elimina productos
   vencidos ni cambia cantidades por su cuenta. Si se agotan existencias,
   se avisa y se bloquea el enlace al pago.
3. **Carritos concurrentes:** agregar artículos bloquea la fila de usuario,
   comprueba el stock y ejecuta el cambio dentro de una transacción.
4. **Servicios:** las prestaciones clínicas no dependen de stock físico
   para verse en catálogo o añadirse al carrito.
5. **Mensajes:** nuevas ventanas modales locales con **fondo desenfocado**,
   foco en el botón X y sin cierre accidental mediante fondo ni Escape.
   Los errores POST se devuelven a su vista original mediante flash + 303;
   los avisos del inicio de sesión y del registro público usan el mismo diseño.
6. **Pago:** la pantalla de pago también puede abrirse en un modal desde
   el carrito; la versión autónoma sigue disponible como respaldo.
7. **Protección del importe:** al abrir el pago se guarda en la sesión un
   presupuesto de 15 minutos con el total mostrado. Al procesar el pago se
   compara el total actual, el usuario y el carrito. Si cambió una promoción
   o la cantidad, no se realiza la venta y se solicita revisar el importe.
8. **Contraseñas:** restablecimiento de contraseña y eliminación del token
   dentro de una transacción única, con CSRF y token de un solo uso.
   La solicitud de recuperación también exige POST y CSRF.
9. **Bitácora:** se eliminó el desplegable interminable de eventos técnicos;
   ahora presenta categorías como botones, búsqueda y paginación.
10. **Protección de pruebas:** los scripts `tests/*.php` se restringen
    a ejecución CLI y la carpeta `tests/` se bloquea mediante Apache.
11. **Robustez CSRF:** valores malformados o arreglos son rechazados sin
    lanzar errores PHP.

### Nueva suite automática

- `php-lint`: sintaxis de todos los PHP, además de los JavaScript
  `factura-modal.js`, `dialogos.js` y `pago-modal.js`.
- `mysql-schema-smoke`: importación y migraciones, permisos de facturas,
  cálculo de promociones, renderizado de ticket, CSRF y cantidades de carrito.
- `tests/carrito_smoke.php`: detecta si la vista GET modifica datos o
  habilita pagar con cantidades superiores al stock.
- `tests/checkout_quote_smoke.php`: contrasta subtotales, impuestos,
  servicios y rechazo de productos sin existencias.
- **Las pruebas automatizadas no ejecutan un navegador ni Laravel/Laragon
  local: los modales y los flujos completos siguen requiriendo pruebas manuales.**

### Casos críticos que deben probarse en Laragon

1. Agregar dos unidades; restar a una; verificar que **sigue en el carrito**.
   El botón «Eliminar» debe pedir confirmación, desenfocar el fondo y cerrarse
   solo con X.
2. Sumar hasta el límite del stock; verificar que no permita excederlo.
3. Abrir «Confirmar pago»: debe aparecer modal con total de la compra.
4. Abrir el pago y, en otra pestaña, desactivar la promoción; el pago debe
   rechazar el importe anterior y devolver al carrito sin registrar una venta.
5. Confirmar pago de prueba válido, sin tarjeta bancaria real; debe abrir
   el ticket de la nueva factura.
6. Desde otra sesión de cliente, intentar consultar un comprobante ajeno:
   debe rechazarse.
7. En Bitácora, usar **Ventas y pagos** y **Promociones**; buscar por
   texto y cambiar de página; comprobar que no haya desplegable largo.
8. Restablecer una contraseña de prueba; intentar reutilizar el mismo token:
   debe resultar inválido.
9. Probar el mismo flujo en portátil y móvil, incluyendo apertura e impresión
   de factura y cierre con X de los modales.

### Riesgos que siguen pendientes

- La recuperación continúa siendo **local y de demostración**: no envía
  correo real. El enlace mostrado no es apropiado para despliegue público.
- Las operaciones de citas dependen parcialmente de procedimientos
  almacenados que deberían reforzar dentro de la base las transiciones
  y permisos para una instalación de producción.
- El 13 % de impuesto uniforme es una simplificación del ejercicio; **no**
  constituye cálculo fiscal válido para todas las prestaciones.
- Sin pruebas manuales de todos los perfiles, concurrencia y seguridad,
  **no es posible afirmar que el sistema esté libre de fallas**.

## Pruebas de aceptación obligatorias

- Cliente A no puede ver factura de B ni modificar carrito de B.
- Médico A no puede cambiar citas del médico B ni citas atendidas/canceladas.
- Cancelar una cita requiere POST CSRF; una cita atendida no admite cancelación.
- Dos odontólogos pueden reservar la misma hora; uno solo no puede duplicarla.
- Carrito rechaza cero, negativos, productos caducados/inactivos y cantidades
  mayores al stock; suma y resta correctamente.
- Pago SIMULADO inválido no genera venta ni reduce stock; pago válido
  genera factura y descuenta existencias de productos, no de servicios.
- Lotes: varios lotes se descuentan sin duplicar cantidades, priorizando
  fecha de vencimiento; lotes vencidos no se consumen.
- Promociones coincidentes no duplican líneas, descuentos y factura cuadran.
- Admin, cliente, médico y recepcionista mantienen las opciones autorizadas.
- Móvil y tablet: menús, tablas, formularios y modales siguen utilizables.
- Repetir las pruebas RF-01 a RF-23. Los reportes fiscales y el 13 % de IVA
  son simplificaciones académicas que requieren revisión normativa aparte.

## Limitaciones conocidas

- La recuperación de contraseña muestra un enlace local con token; requiere
  correo real, mensajes no enumerables y limitación por usuario antes de
  despliegue público.
- Datos y hashes de demostración ya están en la historia del repositorio:
  añadir `.htaccess` no los retira de GitHub.
- Las pruebas CI revisan sintaxis PHP e importación SQL; no ejecutan los
  formularios en Laragon ni sustituyen pruebas humanas de comportamiento.
- IVA 13 % uniforme y validación local de tarjeta NO son un cobro bancario real.
