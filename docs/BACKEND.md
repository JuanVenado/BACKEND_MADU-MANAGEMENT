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

Las respuestas incluyen `success`, `data` y `message`. Para los errores de validación, `data.errors` agrupa los mensajes por campo.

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
| `GET /api/productos` | Token | Lista productos sin paginación. |
| `POST /api/productos` | Token | Crea un producto. |
| `GET /api/productos/{id}` | Token | Consulta un producto. |
| `PUT /api/productos/{id}`, `PATCH /api/productos/{id}` | Token | Edita un producto. Ambos métodos requieren los campos obligatorios. |
| `DELETE /api/productos/{id}` | Token | Desactiva el producto y conserva su historial. |
| `PUT /api/productos/{producto}/presentaciones/{presentacion}` | Token | Asigna una presentación al producto o actualiza su factor de conversión. |
| `GET /api/movimientos` | Token | Lista movimientos sin paginación, con los más recientes primero. |
| `POST /api/movimientos` | Token | Registra una entrada, salida o ajuste. |
| `GET /api/movimientos/{id}` | Token | Consulta un movimiento. |


### Perfil y login de usuarios (MADU-5)

Envía `password` y exactamente uno de estos campos en `POST /api/login`:

| Campo | Uso |
| --- | --- |
| `correo_institucional` | Correo sin distinción entre mayúsculas y minúsculas. |
| `id_colaborador` | Número de usuario mostrado en el diseño, por ejemplo `USR-2026-001`. |
| `nombre` | Identificador heredado para las cuentas y el frontend actuales. |

El login sigue devolviendo `data.usuario` y `data.token`. Si faltan identificadores, hay varios campos de identificación (aunque alguno sea nulo o los valores apunten a la misma cuenta), las credenciales son incorrectas o la cuenta está inactiva, responde `400`. Las solicitudes con varios campos reciben `data.errors.identificador`. Un nombre heredado que coincide con más de una cuenta también se rechaza.

`POST /api/usuarios` exige `nombre` completo, `cargo`, `correo_institucional`, `rol_id` existente y `password`. `telefono` admite omisión o `null`. El correo se guarda en minúsculas y es único. El backend genera `id_colaborador` con el año de alta y la clave primaria de la cuenta, con un mínimo de tres dígitos en el sufijo. El consecutivo es global y puede tener saltos. El ID permanece estable y cualquier envío de ese campo en alta o edición se rechaza.

`PATCH /api/usuarios/{id}` aplica únicamente los campos enviados. Si se envían correo, cargo o rol, deben ser válidos. Los perfiles heredados conservan correo, cargo y teléfono nulos hasta que se completen. La migración solo les asigna su ID de colaborador, usando el año de creación registrado cuando está disponible. Las rutas de administración siguen exigiendo cuenta activa y rol administrador.

El administrador sigue proporcionando la contraseña en el alta. La generación, entrega y cambio obligatorio de una contraseña temporal quedan pendientes de definición. Los recursos de usuarios y el objeto de usuario de login omiten contraseña y hash.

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

### Movimiento

Envía el ID de `producto` y el ID de la asociación `producto_presentacion` de ese producto. `cantidad` acepta hasta dos decimales y debe ser positiva en entradas y salidas. En ajustes puede ser positiva o negativa, debe ser distinta de cero y requiere `motivo`. `referencia` y `folio` son opcionales. Si omites el folio, se genera uno.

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

## Datos y relaciones

| Tablas | Uso |
| --- | --- |
| `categorias`, `unidades`, `productos` | Cada producto referencia una categoría y una unidad. |
| `proveedores`, `presentaciones` | Catálogos asociados a productos. |
| `producto_proveedor`, `producto_presentacion` | Relaciones muchos a muchos. Los movimientos usan el ID de `producto_presentacion`. |
| `usuarios`, `movimientos`, `auditorias` | Autenticación de MADU, historial de inventario y almacenamiento de auditoría. |
| `personal_access_tokens` | Tokens de Sanctum. |

Consulta las [migraciones](../database/migrations), el [diagrama de usuarios actualizado](DER-USUARIOS.md), el [DER histórico](DER.jpeg) y el [diccionario de datos](MADU%20-%20Diccionario%20de%20Datos.pdf).

## Avance fuera de main

| Módulo | Estado al corte |
| --- | --- |
| Categorías, proveedores, presentaciones y unidades (MADU-12 a MADU-15) | En [PR #8](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/8). Incluye listado, alta, detalle, edición y baja lógica bajo `/api/categorias`, `/api/proveedores`, `/api/presentaciones` y `/api/unidades`. Proveedores valida unicidad y formato del RFC de 12 o 13 caracteres. |
| Administración de usuarios y consulta de auditorías (MADU-16 y MADU-17) | CRUD de usuarios y consulta paginada de auditorías con Sanctum y rol administrador activo. La desactivación de una cuenta y los cambios de contraseña o rol revocan sus tokens. |
| Colección Postman (MADU-20) | En [PR #9](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/9). Incluye prueba rápida, productos y movimientos. |

Siguen pendientes la autorización por roles en las operaciones de inventario y la expiración de tokens por inactividad.

## Pruebas

- **PHPUnit.** Ejecuta `php artisan test`. [phpunit.xml](../phpunit.xml) usa SQLite en memoria para las pruebas.
- **Postman o Newman.** Levanta Laravel con una base de prueba e importa `docs/MADU.postman_collection.json`. Configura `base_url` sin el sufijo `/api`, `usuario_nombre` y `usuario_password`. Para la colección completa, proporciona también `usuario_correo_institucional`. Configura los IDs de prueba de categoría, unidad, producto y presentación de catálogo. Ejecuta **Asignar presentación a producto** para guardar el ID de la asociación que se usa en **Movimientos**.
- **Prueba rápida por CLI.** Ejecuta `npx newman run docs/MADU.postman_collection.json --folder "Prueba rápida" -e <entorno-local.json>`, usando un entorno local de Postman con las variables de prueba. El flujo comprueba token en login, acceso con token y rechazo `401` sin token. La carpeta Cierre de la colección completa incluye el logout.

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
