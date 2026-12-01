# Backend de MADU

MADU expone una API REST para el frontend en React. Esta guía describe el contrato de la API y el avance de los módulos.

## Arquitectura y entorno local

React envía peticiones HTTP con JSON a Laravel. Sanctum autentica las rutas protegidas. Los Form Requests validan los datos, los controladores coordinan las operaciones, los API Resources dan forma a las respuestas y Eloquent persiste los datos en MySQL. El servicio de movimientos controla las transacciones de inventario.

Usa una versión de PHP compatible con [composer.json](../composer.json) y [composer.lock](../composer.lock), Composer y una base MySQL vacía para desarrollo. El manifiesto declara Laravel `^13.17` y Sanctum `^4.0`.

1. Ejecuta `composer install`.
2. Copia `.env.example` a `.env`. Configura `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` para la base local.
3. Ejecuta `php artisan key:generate` y `php artisan migrate`.
4. Ejecuta `php artisan serve`. La URL base predeterminada es `http://127.0.0.1:8000/api`.
5. Para probar el login, crea un usuario de desarrollo activo en `usuarios` mediante el modelo `App\Models\Usuario`. El modelo aplica hash al guardar la contraseña. El seeder predeterminado usa `App\Models\User`, mientras que el login de MADU consulta `App\Models\Usuario`.

## Contrato HTTP

Envía `Accept: application/json` y, cuando haya un cuerpo JSON, `Content-Type: application/json`. Extrae el token de `data.token` tras el login y envíalo como `Authorization: Bearer <token>` en las rutas protegidas. Sanctum emite un token personal. El logout revoca el token usado en esa petición.

Las respuestas incluyen `success`, `data` y `message`. Para los errores de validación, `data.errors` agrupa los mensajes por campo. La sesión devuelve el rol en `data.usuario.rol`; los roles disponibles son `administrador` y `colaborador`.

| Código | Uso |
| --- | --- |
| `200` | Login, logout, consulta, edición o eliminación completada |
| `201` | Producto o movimiento creado |
| `400` | Datos inválidos, credenciales incorrectas, cuenta inactiva en el login o regla de inventario incumplida |
| `401` | Falta un token válido en una ruta protegida |
| `403` | El rol autenticado no tiene permiso para la operación |
| `404` | Recurso inexistente |
| `405` | Método HTTP no habilitado para la ruta |
| `500` | Error interno con mensaje genérico |

## Rutas integradas

Los cuerpos y los parámetros se detallan debajo de la tabla. La fuente de las rutas es [routes/api.php](../routes/api.php).

| Método y ruta | Acceso | Operación |
| --- | --- | --- |
| `POST /api/login` | Público | Autentica con `nombre` y `password`. Devuelve `data.usuario`, incluido `rol`, y `data.token`. |
| `POST /api/logout` | Token | Revoca el token actual. Devuelve `data: null`. |
| `GET /api/productos`, `GET /api/productos/{id}` | Token | Lista productos con saldo, stock mínimo y presentaciones activas/inactivas; consulta el detalle. |
| `POST /api/productos`, `PUT/PATCH/DELETE /api/productos/{id}` | Administrador | Crea, edita y desactiva productos. |
| `PUT /api/productos/{producto}/presentaciones/{presentacion}` | Administrador | Asigna una presentación o actualiza su factor de conversión. |
| `GET /api/categorias`, `/api/unidades`, `/api/proveedores`, `/api/presentaciones` | Token | Consulta catálogos. |
| `POST`, `PUT/PATCH`, `DELETE` en los recursos de catálogo | Administrador | Crea, edita y desactiva registros de catálogo. |
| `GET /api/usuarios` | Administrador | Lista usuarios sin exponer contraseñas. |
| `POST /api/usuarios` | Administrador | Da de alta un administrador o colaborador con contraseña hasheada. |
| `PUT/PATCH /api/usuarios/{id}`, `DELETE /api/usuarios/{id}` | Administrador | Actualiza cuenta/rol o desactiva la cuenta y revoca sus tokens. No permite degradar al último administrador activo. |
| `GET /api/movimientos`, `GET /api/movimientos/{id}` | Token | Consulta historial y saldos registrados. |
| `POST /api/movimientos` | Token | Registra entrada o salida; solo administrador puede registrar ajustes. |

Las rutas de consulta requieren token válido. El backend aplica permisos aunque se invoquen las rutas sin usar la interfaz; colaboradores reciben `403` en administración de usuarios, cambios de productos/catálogos y ajustes.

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

## Datos y relaciones

| Tablas | Uso |
| --- | --- |
| `categorias`, `unidades`, `productos` | Cada producto referencia una categoría y una unidad. |
| `proveedores`, `presentaciones` | Catálogos asociados a productos. |
| `producto_proveedor`, `producto_presentacion` | Relaciones muchos a muchos. Los movimientos usan el ID de `producto_presentacion`. |
| `usuarios`, `movimientos`, `auditorias` | Autenticación de MADU, historial de inventario y almacenamiento de auditoría. |
| `personal_access_tokens` | Tokens de Sanctum. |

Consulta las [migraciones](../database/migrations), el [DER](DER.jpeg) y el [diccionario de datos](MADU%20-%20Diccionario%20de%20Datos.pdf).

### Roles y alta inicial

La migración agrega `usuarios.rol` con valor predeterminado `colaborador`. No concede privilegios administrativos automáticamente a cuentas preexistentes. Después de migrar, asigna explícitamente el rol a una cuenta responsable y activa antes de habilitar el alta de usuarios:

```sql
UPDATE usuarios
SET rol = 'administrador'
WHERE nombre = 'cuenta-administradora' AND activo = 1;
```

La API solo acepta `administrador` y `colaborador`; protege permisos en servidor y revoca los tokens al cambiar el rol o desactivar a una persona.

## Avance fuera de main

| Módulo | Estado al corte |
| --- | --- |
| Categorías, proveedores, presentaciones y unidades (MADU-12 a MADU-15) | En [PR #8](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/8). Incluye listado, alta, detalle, edición y baja lógica bajo `/api/categorias`, `/api/proveedores`, `/api/presentaciones` y `/api/unidades`. Proveedores valida unicidad y formato del RFC de 12 o 13 caracteres. |
| Administración de usuarios y permisos por rol | `GET/POST/PUT/DELETE /api/usuarios`; los roles se validan en Laravel. Usuarios, productos y catálogos requieren administrador para escritura; ajustes requieren administrador. La consulta de auditorías continúa fuera de las rutas implementadas. |
| Colección Postman (MADU-20) | En [PR #9](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/9). Incluye prueba rápida, productos y movimientos. |

La expiración de tokens por inactividad y un endpoint de auditorías/reportes exportables siguen fuera de la integración implementada. La pantalla de reportes del frontend filtra el historial y deriva alertas desde los endpoints existentes de productos y movimientos.

## Pruebas

- **PHPUnit.** Ejecuta `php artisan test --filter=Scrum8ApiTest`. [phpunit.xml](../phpunit.xml) usa SQLite en memoria; las pruebas cubren saldos, conversión, saldo insuficiente, login/logout, roles, permisos `401/403`, alta y desactivación de usuarios.
- **Postman o Newman.** Levanta Laravel con una base de prueba e importa `docs/MADU.postman_collection.json`. Configura `base_url` sin el sufijo `/api`, `usuario_nombre` y `usuario_password`. Configura los IDs de prueba de categoría, unidad, producto y presentación de catálogo. Ejecuta **Asignar presentación a producto** para guardar el ID de la asociación que se usa en **Movimientos**.
- **Prueba rápida por CLI.** Ejecuta `npx newman run docs/MADU.postman_collection.json --folder "Prueba rápida" -e <entorno-local.json>`, usando un entorno local de Postman con las variables de prueba. El flujo comprueba token en login, acceso con token, rechazo `401` sin token y logout.

### Matriz de alcance de Unidad 1 y evidencia

Los diagramas [T08](MADU%20-%20DIAGRAMAS/T08.png) a [T14](MADU%20-%20DIAGRAMAS/T14.png) describen las entradas, salidas, ajustes, proveedores, filtros, mínimos y reportes del MVP.

| Flujo prioritario | Criterio observable | Evidencia automatizada | Verificación manual en frontend |
| --- | --- | --- | --- |
| Acceso y cierre | Login devuelve nombre, rol y token; logout revoca el token; recargar restaura la sesión de la pestaña. | `test_product_endpoints_and_logout_use_the_api_contract`; prueba `el acceso conserva el contrato…` en `tests/api.test.js`. | Login con administrador y colaborador; recargar; cerrar sesión y verificar que vuelve a Login. |
| Alta de colaborador y permisos | Administrador crea usuarios; colaborador no administra usuarios/productos/catálogos ni registra ajustes. | `test_administrators_manage_users_and_collaborators_receive_forbidden_responses`; `test_deactivating_a_user_revokes_their_existing_token`. | Crear colaborador, iniciar sesión con su cuenta y confirmar que no aparece Usuarios y que una llamada protegida recibe `403`. |
| Productos y catálogos | CRUD disponible para administrador, consulta autenticada, mínimos y equivalencias persistidos. | `test_product_presentations_convert_movements_and_expose_the_current_balance`; pruebas de error `400/401/403` en [api.test.js](../../FRONTED_MADU-MANAGEMENT/tests/api.test.js). | Crear unidad, categoría y presentación; crear producto con mínimo, asignar factor y recargar la pantalla. |
| Entrada y salida | API calcula y devuelve saldo anterior/posterior usando factor vigente; ambos movimientos quedan en historial. | `test_movimientos_update_the_balance_and_reject_invalid_stock_changes`; `test_product_presentations_convert_movements_and_expose_the_current_balance`. | Registrar entrada y salida; comparar el saldo confirmado en la respuesta con Productos y el historial después de recargar. |
| Existencia insuficiente | La API responde `400`, no crea movimiento y conserva el último saldo. | `test_movimientos_update_the_balance_and_reject_invalid_stock_changes` verifica cantidad de filas y saldo tras rechazar la salida. | Intentar una salida mayor al saldo; confirmar el error, saldo sin cambios y que no aparece un registro adicional. |
| Stock mínimo, filtros e historial | Un producto con saldo igual o menor al mínimo aparece en alertas; historial filtra tipo, búsqueda y fechas inclusivas. | `el filtro de stock bajo combina categoría y búsqueda e incluye el mínimo exacto`; `el historial filtra fechas inclusivas y combina tipo con búsqueda` en [inventario.test.js](../../FRONTED_MADU-MANAGEMENT/tests/inventario.test.js). | Configurar mínimo igual al saldo, revisar alerta y filtrar el historial por periodo/tipo. |

Comandos de validación del frontend desde `FRONTED_MADU-MANAGEMENT`: `npm run lint`, `npm run build` y `node --test tests/*.test.js`. La evidencia de ejecución y capturas de cada fila deben adjuntarse a los tickets MADU-21 a MADU-25 en Jira al crear/revisar sus PRs.
