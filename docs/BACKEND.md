# Backend de MADU

MADU expone una API REST para el frontend en React. Esta guía describe el contrato de la API y el avance de los módulos.

## Arquitectura y entorno local

React envía peticiones HTTP con JSON a Laravel. Sanctum autentica las rutas protegidas. Los Form Requests validan los datos, los controladores coordinan las operaciones, los API Resources dan forma a las respuestas y Eloquent persiste los datos en MySQL. El servicio de movimientos controla las transacciones de inventario.

Usa una versión de PHP compatible con [composer.json](../composer.json) y [composer.lock](../composer.lock), Composer y una base MySQL vacía para desarrollo. El manifiesto declara Laravel `^13.17` y Sanctum `^4.0`.

1. Ejecuta `composer install`.
2. Copia `.env.example` a `.env`. Configura `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` para la base local.
3. Ejecuta `php artisan key:generate` y `php artisan migrate`.
4. Ejecuta `php artisan serve`. La URL base predeterminada es `http://127.0.0.1:8000/api`.
5. Para probar el login y el catálogo con datos de ejemplo, sigue la preparación de SQLite local indicada más abajo.

## Contrato HTTP

Envía `Accept: application/json` y, cuando haya un cuerpo JSON, `Content-Type: application/json`. Extrae el token de `data.token` tras el login y envíalo como `Authorization: Bearer <token>` en las rutas protegidas. Sanctum emite un token personal. El logout revoca el token usado en esa petición.

Las respuestas incluyen `success`, `data` y `message`. Para los errores de validación, `data.errors` agrupa los mensajes por campo. La sesión devuelve el rol relacionado en `data.usuario.rol` (`id` y `nombre`). El seeder local crea `administrador` e `inventario`; la tabla `roles` admite los perfiles definidos por el proyecto.

| Código | Uso |
| --- | --- |
| `200` | Login, logout, consulta, edición o eliminación completada |
| `201` | Usuario, producto o movimiento creado |
| `400` | Datos inválidos, credenciales incorrectas, cuenta inactiva en el login o regla de inventario incumplida |
| `401` | Falta un token válido en una ruta protegida |
| `403` | Cuenta inactiva o rol no autorizado en una ruta protegida |
| `404` | Recurso inexistente |
| `405` | Método HTTP no habilitado para la ruta |
| `500` | Error interno con mensaje genérico |

## Rutas integradas

Los cuerpos y los parámetros se detallan debajo de la tabla. La fuente de las rutas es [routes/api.php](../routes/api.php).

| Método y ruta | Acceso | Operación |
| --- | --- | --- |
| `POST /api/login` | Público | Autentica con correo institucional, número de usuario o nombre heredado, y contraseña. Devuelve `data.usuario` y `data.token`. |
| `POST /api/logout` | Token | Revoca el token actual. Devuelve `data: null`. |
| `GET /api/productos`, `GET /api/productos/{id}` | Token | Lista productos con saldo, stock mínimo y presentaciones activas/inactivas; consulta el detalle. |
| `POST /api/productos`, `PUT/PATCH/DELETE /api/productos/{id}` | Administrador | Crea, edita y desactiva productos. |
| `PUT /api/productos/{producto}/presentaciones/{presentacion}` | Administrador | Asigna una presentación o actualiza su factor de conversión. |
| `GET /api/categorias`, `/api/unidades`, `/api/proveedores`, `/api/presentaciones` | Token | Consulta catálogos. |
| `POST`, `PUT/PATCH`, `DELETE` en los recursos de catálogo | Administrador | Crea, edita y desactiva registros de catálogo. |
| `GET /api/roles` | Administrador | Lista los roles disponibles para el alta y edición de usuarios. |
| `GET /api/usuarios`, `GET /api/usuarios/{id}` | Administrador | Lista y consulta usuarios sin exponer contraseñas. |
| `POST /api/usuarios` | Administrador | Da de alta un usuario con un `rol_id` existente y perfil validado; si omite `password`, genera una contraseña temporal de 24 horas. |
| `PUT/PATCH /api/usuarios/{id}`, `DELETE /api/usuarios/{id}` | Administrador | Actualiza cuenta/rol o desactiva la cuenta y revoca sus tokens. No permite degradar al último administrador activo. |
| `GET /api/movimientos`, `GET /api/movimientos/{id}` | Token | Consulta historial y saldos registrados. |
| `POST /api/movimientos` | Token | Registra entrada o salida; solo administrador puede registrar ajustes. |

### Acceso a rutas protegidas (MADU-27)

Envía el encabezado HTTP `Authorization: Bearer <token>` en todas las rutas protegidas. Un token ausente, inválido o vencido devuelve `401`. Una cuenta desactivada que conserva un token válido recibe `403`, incluso en consultas de inventario y `POST /api/logout`. Los permisos se comprueban antes de escribir movimientos o modificar existencias.

```json
{"message":"La cuenta está desactivada.","error":"inactive_account"}
```

Las rutas de consulta requieren token válido. El backend aplica permisos aunque se invoquen las rutas sin usar la interfaz; los usuarios sin rol administrador reciben `403` en administración de usuarios, cambios de productos/catálogos y ajustes.


### Perfil y login de usuarios (MADU-5)

Envía `password` y exactamente uno de estos campos en `POST /api/login`:

| Campo | Uso |
| --- | --- |
| `correo_institucional` | Correo sin distinción entre mayúsculas y minúsculas. |
| `id_colaborador` | Número de usuario mostrado en el diseño, por ejemplo `USR-2026-001`. |
| `nombre` | Identificador heredado para las cuentas y el frontend actuales. |

El login sigue devolviendo `data.usuario` y `data.token`. Si faltan identificadores, hay varios campos de identificación (aunque alguno sea nulo o los valores apunten a la misma cuenta), las credenciales son incorrectas o la cuenta está inactiva, responde `400`. Las solicitudes con varios campos reciben `data.errors.identificador`. Un nombre heredado que coincide con más de una cuenta también se rechaza.

`POST /api/usuarios` exige `nombre` completo, `cargo`, `correo_institucional` y un `rol_id` existente. `password` es opcional: si se omite, el backend genera una contraseña temporal. `telefono` admite omisión o `null`. El correo se guarda en minúsculas y es único. El backend genera `id_colaborador` con el año de alta y la clave primaria de la cuenta, con un mínimo de tres dígitos en el sufijo. El consecutivo es global y puede tener saltos. El ID permanece estable y cualquier envío de ese campo en alta o edición se rechaza.

`PATCH /api/usuarios/{id}` aplica únicamente los campos enviados. Si se envían correo, cargo o rol, deben ser válidos. Los perfiles heredados conservan correo, cargo y teléfono nulos hasta que se completen. La migración solo les asigna su ID de colaborador, usando el año de creación registrado cuando está disponible. Las rutas de administración siguen exigiendo cuenta activa y rol administrador.

Los recursos de usuarios omiten contraseña y hash. El objeto de usuario de login incluye el nombre del rol; las rutas administrativas requieren una cuenta activa con el rol `administrador`.

Referencias de diseño: [Login](https://www.figma.com/design/QooH8XDGz8NV638pHfENwx/MADU_Project?node-id=10-72), [Nuevo usuario](https://www.figma.com/design/QooH8XDGz8NV638pHfENwx/MADU_Project?node-id=233-3857), [Gestión de usuarios](https://www.figma.com/design/QooH8XDGz8NV638pHfENwx/MADU_Project?node-id=236-3154).

### Producto

En alta y edición, envía `nombre`, `coding` único y los IDs existentes de `unidad` y `categoria`. Los campos opcionales son `descripcion`, `activo`, `existencial` y `stock_min` (entero mayor o igual a cero).

```json
{
  "nombre": "Tornillo hexagonal",
  "coding": "TORN-003",
  "unidad": 1,
  "categoria": 1,
  "stock_min": 10
}
```

El recurso devuelve `categoria_id` y `unidad_id` para el formulario, así como `categoria` con el nombre y `unidad` con la abreviatura. `saldo_actual` es una cadena con dos decimales y `stock_min` es el mínimo configurado. El detalle incluye `presentaciones`. En cada asignación, `id` identifica la fila que recibe `producto_presentacion` en un movimiento y `presentacion_id` identifica el catálogo de presentaciones.

Para asignar una presentación envía `factor_conversion` en la ruta `PUT`. El factor es la cantidad de unidades base por presentación, admite hasta cuatro decimales y va de `0.0001` a `9999.9999`. Para una caja de 12 piezas envía `{"factor_conversion": 12}`. Si guardas de nuevo la misma asociación, conserva su `id`.

### Asociaciones de productos y proveedores (RF-10)

| Método y ruta | Acceso | Operación |
| --- | --- | --- |
| `GET /api/productos/{producto}/proveedores` | Cuenta activa con token | Lista los proveedores asociados. |
| `GET /api/proveedores/{proveedor}/productos` | Cuenta activa con token | Lista los productos asociados. |
| `PUT /api/productos/{producto}/proveedores/{proveedor}` | Administrador activo | Asocia dos registros activos. Se puede repetir sin duplicar la asociación. |
| `DELETE /api/productos/{producto}/proveedores/{proveedor}` | Administrador activo | Retira la asociación. También admite registros desactivados y se puede repetir. |

Usa los IDs numéricos de los catálogos en la ruta. Las solicitudes se envían sin cuerpo. Las consultas y cambios exitosos devuelven `200`. El `PUT` devuelve el proveedor en `data` y el `DELETE` devuelve `data: null`. Un ID inexistente devuelve `404`; un `PUT` con un producto o proveedor inactivo devuelve `400` con el campo correspondiente en `data.errors`. Un token inválido devuelve `401` y una cuenta o rol sin acceso devuelve `403`.

El recurso de producto incluye `proveedores` en sus respuestas de catálogo y detalle. El detalle de proveedor incluye `productos`. Las consultas muestran asociaciones existentes aunque un registro esté desactivado y devuelven su campo `activo`.

```json
{"success":true,"data":null,"message":"Asociación eliminada."}
```

### Movimiento

Envía el ID de `producto` y el ID de la asociación `producto_presentacion` de ese producto. `cantidad` acepta hasta dos decimales y debe ser positiva en entradas y salidas. En ajustes puede ser positiva o negativa, debe ser distinta de cero y requiere `motivo`; solo un administrador puede registrarlo. `referencia` y `folio` son opcionales. Si omites el folio, se genera uno.

```json
{
  "producto": 1,
  "producto_presentacion": 1,
  "tipo": "entrada",
  "cantidad": 3,
  "referencia": "Compra de ejemplo"
}
```

El servicio multiplica la cantidad por el factor vigente, redondea a dos decimales en unidad base, calcula el nuevo saldo y guarda el movimiento dentro de una transacción. Una salida que dejaría saldo negativo o un movimiento sobre un producto desactivado devuelve `400`. Las asociaciones previas conservan equivalencia 1:1 hasta que se configure otro factor. El historial incluye la cantidad base guardada, ambos saldos, motivo y referencia.

### Filtros de productos y movimientos (RF-11)

`GET /api/productos` y `GET /api/movimientos` admiten los siguientes parámetros de consulta combinables. No requieren cuerpo y conservan la estructura de respuesta de los listados.

| Parámetro | Productos | Movimientos |
| --- | --- | --- |
| `q` | Coincidencia parcial en `coding`, nombre o descripción | Búsqueda en el producto del movimiento |
| `codigo`, `nombre`, `descripcion` | Coincidencia parcial en cada campo indicado | Filtro sobre el producto del movimiento |
| `categoria_id`, `proveedor_id` | ID existente de la categoría o del proveedor asociado | Filtra por la categoría y las asociaciones actuales del producto |
| `presentacion_id` | ID del catálogo de presentaciones asignadas al producto | ID de la presentación utilizada en el movimiento |
| `producto_id`, `tipo` | | ID del producto y tipo `entrada`, `salida` o `ajuste` |
| `fecha_inicio`, `fecha_fin` | | Fechas opcionales `AAAA-MM-DD` que incluyen ambos días en la zona horaria de la aplicación |

Ejemplo para inventario: `GET /api/movimientos?codigo=TORN&tipo=entrada&fecha_inicio=2026-12-01&fecha_fin=2026-12-02`. Ambos listados requieren un token válido (`401` sin autenticación). Devuelven `200` con `data: []` cuando no hay coincidencias y `400` con `data.errors` cuando un parámetro es inválido. Los recursos de movimiento agregan `producto_id`, `coding`, `unidad_id`, `unidad`, `producto_presentacion_id`, `presentacion_id` y `presentacion` en listados, detalle y alta. La unidad expuesta es la registrada en el movimiento; los registros legados sin unidad guardada utilizan la unidad vigente del producto.

```json
{"success":true,"data":[],"message":"Lista de movimientos"}
```

## Datos y relaciones

| Tablas | Uso |
| --- | --- |
| `categorias`, `unidades`, `productos` | Cada producto referencia una categoría y una unidad. |
| `proveedores`, `presentaciones` | Catálogos asociados a productos. |
| `producto_proveedor`, `producto_presentacion` | Relaciones muchos a muchos. Los movimientos usan el ID de `producto_presentacion`. |
| `roles`, `usuarios`, `movimientos`, `auditorias` | Perfiles de autorización, autenticación de MADU, historial de inventario y almacenamiento de auditoría. |
| `personal_access_tokens` | Tokens de Sanctum. |

Consulta las [migraciones](../database/migrations), el [diagrama de usuarios actualizado](DER-USUARIOS.md), el [DER histórico](DER.jpeg) y el [diccionario de datos](MADU%20-%20Diccionario%20de%20Datos.pdf).

### Roles y alta inicial

La relación entre usuarios y roles se almacena en `usuarios.rol_id`. El seeder local/de pruebas crea los roles `administrador` e `inventario`. En producción, verifica que existan los roles y una cuenta activa con rol `administrador` antes de habilitar las rutas administrativas; los roles nuevos se asignan por su `rol_id`.

La API protege los permisos en servidor y revoca los tokens al cambiar el rol o desactivar a una persona. Tampoco permite desactivar o degradar al último administrador activo.

## Reporte de inventario por periodo (RF-14)

`GET /api/reportes/inventario?fecha_inicio=2026-12-01&fecha_fin=2026-12-02` recibe dos fechas obligatorias con formato `AAAA-MM-DD`, sin cuerpo. El intervalo incluye ambos días completos en la zona horaria de la aplicación y requiere una cuenta activa con token. Devuelve `200`, `400` por fecha inválida o rango invertido, `401` sin token válido y `403` si la cuenta está desactivada.

`movimientos` cuenta los registros por tipo dentro del periodo. `cantidades_por_producto` suma las cantidades ya convertidas por producto, unidad base y tipo. Identifica la unidad mediante `unidad_id` y su abreviatura. Las salidas se reportan como cantidades positivas y los ajustes conservan su signo. El historial conserva productos desactivados. `existencias` contiene los saldos actuales de los productos activos, incluso los que no tuvieron movimientos en el periodo. `productos_en_minimo` contiene los IDs activos cuyo saldo es igual o menor que su `stock_min`.

```json
{
  "success": true,
  "data": {
    "periodo": {"fecha_inicio":"2026-12-01","fecha_fin":"2026-12-02"},
    "movimientos": {"entradas":2,"salidas":0,"ajustes":0},
    "cantidades_por_producto": [
      {"producto_id":1,"coding":"TORN-003","producto":"Tornillo","unidad_id":1,"unidad":"pz","tipo":"entrada","movimientos":2,"cantidad_base":"10.00"}
    ],
    "existencias": [
      {"id":1,"nombre":"Tornillo","descripcion":null,"coding":"TORN-003","categoria_id":1,"categoria":"Ferretería","unidad_id":1,"unidad":"pz","activo":true,"stock_min":10,"saldo_actual":"10.00","created_at":"2026-12-01 09:00:00"}
    ],
    "productos_en_minimo": [1]
  },
  "message": "Reporte de inventario."
}
```

Las cantidades históricas provienen de `movimientos.cantidad_base`. Cada movimiento nuevo registra la unidad base vigente. La actualización de un producto con movimientos registrados rechaza cambios de unidad base con HTTP `400` y `data.errors.unidad`, incluso si el saldo es cero. Se permite cambiarla antes del primer movimiento y editar los demás campos después. Si una modificación externa deja la unidad actual distinta a la del último movimiento, el registro de nuevas operaciones se rechaza con `400` hasta corregir esa inconsistencia. La migración asigna a los movimientos anteriores la unidad que tiene el producto al aplicarla, ya que el esquema previo solo guardaba la unidad en el catálogo.

## Avance fuera de main

| Módulo | Estado al corte |
| --- | --- |
| Categorías, proveedores, presentaciones y unidades (MADU-12 a MADU-15) | En [PR #8](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/8). Incluye listado, alta, detalle, edición y baja lógica bajo `/api/categorias`, `/api/proveedores`, `/api/presentaciones` y `/api/unidades`. Proveedores valida unicidad y formato del RFC de 12 o 13 caracteres. |
| Administración de usuarios y consulta de auditorías (MADU-16 y MADU-17) | CRUD de usuarios y consulta paginada de auditorías con Sanctum y rol administrador activo. La desactivación de una cuenta y los cambios de contraseña o rol revocan sus tokens. |
| Colección Postman (MADU-20) | En [PR #9](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/9). Incluye prueba rápida, productos y movimientos. |

La pantalla de reportes del frontend filtra el historial de movimientos y deriva alertas desde los endpoints existentes de productos y movimientos.

## Auditoría automática (RF-16)

`GET /api/auditorias?page=1&per_page=15` lista las auditorías en orden descendente de fecha e ID. `per_page` admite de 1 a 100. `GET /api/auditorias/{id}` devuelve una auditoría. Ambas consultas se envían sin cuerpo y requieren un administrador activo con token. Devuelven `200`, `400` por parámetros inválidos, `401` sin autenticación válida, `403` sin permisos y `404` para un ID inexistente.

La API guarda la auditoría junto al cambio. Registra `crear`, `modificar` y `desactivar` en productos y catálogos, `cambiar_rol` y `cambiar_estado` en usuarios, y `entrada`, `salida` y `ajuste` para movimientos. Las auditorías guardan el ID del usuario responsable, la fecha en UTC, la tabla, la operación y el ID del registro. Carecen de copias del cuerpo de la solicitud y de valores de credenciales.

```json
{
  "success": true,
  "data": {"id":42,"operacion":"ajuste","usuario":1,"fecha":"2026-12-02T18:30:00.000000Z","registro_afectado":91,"tabla_afectada":"movimientos"},
  "message": "Auditoría obtenida"
}
```

En el listado, `data` es una lista de auditorías y se agregan `meta` y `links` para la paginación.

## Pruebas

- **PHPUnit.** Ejecuta `php artisan test`. [phpunit.xml](../phpunit.xml) usa SQLite en memoria para las pruebas.
- **Postman o Newman.** Levanta Laravel con una base de prueba e importa `docs/MADU.postman_collection.json`. Configura `base_url` sin el sufijo `/api`, `usuario_nombre` y `usuario_password`. Para la colección completa, proporciona también `usuario_correo_institucional`. Configura los IDs de prueba de categoría, unidad, producto y presentación de catálogo. Ejecuta **Asignar presentación a producto** para guardar el ID de la asociación que se usa en **Movimientos**.
- **Prueba rápida por CLI.** Ejecuta `npx newman run docs/MADU.postman_collection.json --folder "Prueba rápida" -e <entorno-local.json>`, usando un entorno local de Postman con las variables de prueba. El flujo comprueba token en login, acceso con token y rechazo `401` sin token. La carpeta Cierre de la colección completa incluye el logout.

### Matriz de alcance de Unidad 1 y evidencia

Los diagramas [T08](MADU%20-%20DIAGRAMAS/T08.png) a [T14](MADU%20-%20DIAGRAMAS/T14.png) describen entradas, salidas, ajustes, proveedores, filtros, mínimos y reportes del MVP.

| Flujo prioritario | Criterio observable | Evidencia automatizada | Verificación manual en frontend |
| --- | --- | --- | --- |
| Acceso y cierre | Login devuelve nombre, rol y token; logout revoca el token; recargar restaura la sesión de la pestaña. | `test_product_endpoints_and_logout_use_the_api_contract`; prueba `el acceso conserva el contrato` en `tests/api.test.js`. | Iniciar sesión con cuentas de prueba, recargar, cerrar sesión y verificar que vuelve al acceso. |
| Alta y permisos por rol | Administrador crea y administra usuarios; usuarios sin rol administrador reciben `403` para administración. | `test_users_can_be_managed_by_an_active_administrator_without_exposing_credentials`; `test_administration_requires_authentication_and_denies_access_without_the_administrator_role`. | Crear usuario desde la pantalla administrativa; revisar el rol y comprobar que la cuenta no administradora no puede editar. |
| Productos y catálogos | CRUD de administrador, consulta autenticada, mínimos y factores de conversión persistidos. | `test_product_presentations_convert_movements_and_expose_the_current_balance`; errores `400/401/403` en [api.test.js](../../FRONTED_MADU-MANAGEMENT/tests/api.test.js). | Crear categoría, unidad, presentación y producto; configurar mínimo/factor y recargar. |
| Entrada y salida | Laravel calcula y devuelve saldos anterior/posterior usando el factor vigente; movimientos persisten en el historial. | `test_movimientos_update_the_balance_and_reject_invalid_stock_changes`; `test_product_presentations_convert_movements_and_expose_the_current_balance`. | Registrar entrada y salida, comparar el saldo devuelto con Productos y el historial tras recargar. |
| Existencia insuficiente | La API responde `400`, no crea movimiento y conserva el saldo. | `test_movimientos_update_the_balance_and_reject_invalid_stock_changes` comprueba filas y saldo tras rechazar la salida. | Intentar una salida mayor al saldo y confirmar el error, saldo sin cambios y ausencia de un movimiento nuevo. |
| Stock mínimo, filtros e historial | El saldo igual o menor al mínimo aparece como alerta; el historial combina tipo, búsqueda y fechas. | Pruebas de filtros en [inventario.test.js](../../FRONTED_MADU-MANAGEMENT/tests/inventario.test.js). | Igualar el mínimo al saldo y revisar alerta; filtrar historial por periodo y tipo. |

Comandos de validación del frontend desde `FRONTED_MADU-MANAGEMENT`: `npm run lint`, `npm run build` y `node --test tests/*.test.js`. Adjunta resultados y capturas por flujo a MADU-21 a MADU-25 en Jira.

### Base SQLite de prueba (MADU-19)

Desde la raíz, con PHP, Composer y Node disponibles:

~~~powershell
Copy-Item .env.example .env.testing -ErrorAction Stop
New-Item -ItemType File -Path database/madu-testing.sqlite
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = (Resolve-Path database/madu-testing.sqlite).Path
$env:DB_URL = ''
php artisan key:generate --env=testing
php artisan migrate --seed --env=testing
php artisan serve --env=testing --host=127.0.0.1 --port=8000
~~~

Si ya tienes un archivo .env.testing, conserva su configuración y utiliza una base SQLite de prueba dedicada. El seeder crea las cuentas admin-prueba (administrador) e inventario-prueba (inventario), ambas con la contraseña local madu-local-2026. Incluye categoría, unidad, presentación, proveedor y un producto relacionado, además de una entrada de auditoría.

Para crear o recuperar únicamente el administrador local, sin eliminar los datos de inventario, ejecuta:

```bash
php artisan migrate
php artisan db:seed --class=AdminLocalSeeder
```

Acceso local: `admin-prueba@madu.example` (o `admin-prueba`), contraseña `madu-local-2026`. El seeder restaura la cuenta de prueba a su rol activo de administrador, con contraseña permanente, y limpia su configuración MFA y de recuperación. Revoca sus tokens si modifica la cuenta. Puede repetirse sin duplicar usuarios. Solo admite SQLite en los ambientes local y testing; nunca se ejecuta en producción.


En otra terminal, ejecuta la colección completa sobre una base recién sembrada:

~~~powershell
npx newman run docs/MADU.postman_collection.json --env-var usuario_nombre=admin-prueba --env-var usuario_password=madu-local-2026 --env-var usuario_correo_institucional=admin-prueba@madu.example --env-var categoria_id=1 --env-var unidad_id=1 --env-var presentacion_id=1
~~~

Para repetir la colección sobre la misma base, pasa un producto_codigo distinto mediante --env-var. En una base que ya tenía registros, utiliza los IDs de la categoría, unidad y presentación sembradas.

## Contraseña temporal

En el alta administrativa `POST /api/usuarios`, omite `password` para generar una
contraseña aleatoria con vigencia de 24 horas. La respuesta de alta devuelve
`data.password_temporal` una sola vez y lleva `Cache-Control: no-store`. El
frontend administrativo debe mostrarla en ese momento y evitar persistirla.
Las altas que envían explícitamente `password` conservan el contrato anterior.

Si el usuario presenta una contraseña temporal vigente en `POST /api/login`,
la API responde `403` con `data.requiere_cambio_password = true` y sin token.
El frontend puede enviar a `POST /api/cambiar-password-temporal` el mismo
identificador de login, la contraseña temporal en `password`, y los campos
`password_nueva` y `password_nueva_confirmation`. Tras un `200`, el usuario
inicia sesión con la nueva contraseña. Esta operación admite cinco intentos
por minuto. Si la contraseña temporal caduca, un administrador puede
establecer una nueva contraseña mediante la edición de la cuenta.

## Verificación en dos pasos (MADU-28)

Con una sesión activa, la pantalla **Configuración** permite iniciar el alta con la contraseña actual. En la app de autenticación, agrega una cuenta MADU basada en tiempo e introduce la clave manualmente. Confirma el alta con el código de seis dígitos. La confirmación revoca las sesiones anteriores. Usa el siguiente código del autenticador para el nuevo acceso.

| Método y ruta | Entrada | Respuesta |
| --- | --- | --- |
| `GET /api/mfa` | Token de la sesión | `data.activo` |
| `POST /api/mfa/configurar` | Token y `password` actual | `data.clave`, disponible durante el alta |
| `POST /api/mfa/confirmar` | Token y `codigo` | `data.activo: true` y revocación de sesiones anteriores |
| `POST /api/login` | Identificador y contraseña | Para cuentas con MFA, `202` con `data.requiere_mfa` y `data.desafio` |
| `POST /api/mfa/verificar` | `desafio` y `codigo` como cadenas | `200` con el token de Sanctum y el perfil |

El desafío vence en cinco minutos y se consume al verificar. El último intervalo TOTP aceptado se conserva para rechazar códigos reutilizados incluso con otro desafío. Cinco códigos rechazados dentro de la ventana bloquean la cuenta para este flujo durante cinco minutos. `410` pide reiniciar el acceso y `429` indica el límite de intentos.

Laravel cifra la clave TOTP con `APP_KEY`. La clave se devuelve solamente en la respuesta del alta y queda fuera de las respuestas de perfil. Ejecuta `php artisan test --filter=MfaTest` para validar el flujo.

## Recuperación de contraseña (MADU-30)

Desde **Configuración**, el usuario verifica los contactos registrados en su perfil con su contraseña actual y el código recibido. Los teléfonos usan formato internacional E.164, por ejemplo `+525512345678`. Se puede verificar el número por SMS o por llamada. La pregunta secreta requiere correo verificado y se guarda con hash.

Desde **Acceso → ¿Olvidaste tu contraseña?**, usa el correo institucional para identificar la cuenta. El código se envía al contacto previamente verificado del método elegido. La vía de pregunta exige tanto la respuesta como el código enviado al correo. El código caduca a los diez minutos, se consume al cambiar la contraseña y tiene un máximo de cinco intentos. Un reenvío se admite después de un minuto y conserva el límite y el vencimiento originales. Se revocan las sesiones anteriores y el MFA sigue activo si ya estaba habilitado.

| Método y ruta | Entrada |
| --- | --- |
| `GET /api/recuperacion/configuracion` | Token de sesión |
| `POST /api/recuperacion/contactos` | Token, `canal` y `password` actual |
| `POST /api/recuperacion/contactos/confirmar` | Token, `canal` y `codigo` |
| `PUT /api/recuperacion/pregunta` | Token, `password` actual y `respuesta` |
| `POST /api/recuperacion/solicitar` | `correo` y `metodo`; la respuesta es genérica |
| `POST /api/recuperacion/restablecer` | `correo`, `metodo`, `codigo`, `password_nueva`, `password_nueva_confirmation` y `respuesta` solo para `pregunta` |

Canales: `correo`, `sms`, `llamada`. Métodos: los mismos tres más `pregunta`. En todos los casos envía el código de ocho dígitos como cadena.

### Configuración y verificación

1. Configura `APP_KEY`, aplica `php artisan migrate` y deja corriendo `php artisan queue:work database` para procesar las solicitudes de recuperación.
2. Para correo, configura SMTP y `MAIL_FROM_ADDRESS` con el remitente del proveedor. `RECOVERY_MAILER=smtp` selecciona el transporte de recuperación. Para desarrollo se puede usar un buzón SMTP de pruebas como Mailpit.
3. Para telefonía, configura `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_SMS_FROM` y `TWILIO_VOICE_FROM` con remitentes autorizados y destino de prueba.
4. Corre `php artisan test --filter=PasswordRecoveryTest` para verificar las cuatro vías con adaptadores simulados. Para evidenciar entrega real, repite cada vía con un buzón o número de prueba y documenta recepción y cambio, omitiendo códigos y datos de contacto.

### Resend para una prueba local

En `.env.testing`, reemplaza los valores de correo y elimina `MAIL_URL` si apunta a Mailpit. Conserva el `APP_KEY` y la configuración de base de datos del entorno local.

```dotenv
RECOVERY_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.resend.com
MAIL_PORT=465
MAIL_USERNAME=resend
MAIL_PASSWORD="re_REEMPLAZAR_CON_CLAVE_DE_ENVIO"
MAIL_FROM_ADDRESS=onboarding@resend.dev
MAIL_FROM_NAME="MADU"
```

Con el remitente de prueba, usa como destinatario el correo de tu propia cuenta de Resend. Para otros destinatarios, usa un remitente de un dominio verificado en Resend. Limpia la caché de configuración con `php artisan config:clear` y reinicia la API y el worker.

Guarda las claves y tokens en el archivo local del entorno. El archivo versionado de referencia es `.env.example`.

### Twilio Verify en modo Trial

En `config/recovery.php`, la variable `TWILIO_VERIFY_SERVICE_SID` activa Verify para SMS y llamadas. Copia el identificador `VA...` de la URL que aparece en **Try out Verify** y configura `TWILIO_ACCOUNT_SID` y `TWILIO_AUTH_TOKEN`. Verify entrega un código estándar de seis dígitos al destinatario verificado en Twilio. El correo conserva sus ocho dígitos. Los números remitentes se usan únicamente con el adaptador anterior.

Usa el mismo almacén de caché compartido para la API y el worker. Establece las variables en el entorno de ambos procesos, limpia la caché de configuración y reinícialos. Prueba primero el registro del teléfono en Configuración y después la recuperación sin sesión, con un código nuevo. Completa una operación por número antes de iniciar otra.

## Sesiones de acceso (MADU-29 y RF-17)

Con un token de una cuenta activa, `GET /api/sesiones` lista sus sesiones vigentes. Cada inicio de sesión exitoso emite un token independiente, también tras verificar MFA. Una actividad aceptada por Sanctum actualiza la hora del token que se presentó. La fecha de emisión se usa como última actividad hasta la primera petición autenticada. El dispositivo y el navegador se estiman usando el agente de usuario del inicio de sesión y pueden aparecer como `null` en clientes desconocidos o sesiones anteriores.

```json
{
  "success": true,
  "data": [
    {
      "id": 42,
      "actual": true,
      "dispositivo": "Móvil",
      "navegador": "Safari",
      "ultima_actividad": "2026-12-02T20:10:00.000000Z",
      "creada_en": "2026-12-02T20:00:00.000000Z"
    }
  ],
  "message": "Lista de sesiones activas."
}
```

- `DELETE /api/sesiones/{id}` revoca una sesión propia con ese ID numérico. Devuelve `200` con `{"success":true,"data":null,"message":"Sesión cerrada."}`. Una sesión ajena o inexistente devuelve `404`. Si se elige la actual, el cliente debe volver al login.
- `DELETE /api/sesiones/otras` revoca todos los demás tokens de la cuenta y conserva el actual. Devuelve `200` con `data: null`.
- Las tres rutas se envían sin cuerpo y devuelven `401` con un token ausente, vencido o revocado, y `403` para una cuenta inactiva con token aún válido. Las fechas del listado están en UTC.
- `API_SESSION_IDLE_MINUTES` controla la inactividad permitida, con valor predeterminado de `30` y mínimo de un minuto. Al llegar al límite el token se revoca cuando vuelve a presentarse. `php artisan sesiones:depurar` puede limpiar los tokens vencidos antes de que el cliente vuelva a utilizarlos. El scheduler de Laravel ejecuta esa limpieza cada hora donde esté configurado.
