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
