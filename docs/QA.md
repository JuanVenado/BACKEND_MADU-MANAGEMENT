# Plan de pruebas MADU — Unidad 2 y 3

## Objetivo y alcance
Verificar que el MVP conserva saldos, trazabilidad y permisos, y que React, Laravel y MySQL intercambian datos correctamente. Incluye autenticación, MFA, recuperación, sesiones, catálogos, productos, proveedores, movimientos, alertas, reportes y auditoría. Excluye facturación, POS, multi-almacén y compras automáticas.

## Organización
Responsables propuestos: Carlos García (seguridad, integración y despliegue), Diego Reyes (API, base de datos y regresiones), Edgar Ochoa y Ángel Valenzuela (interfaz, flujos funcionales y evidencias). La asignación final se ratifica en Jira. Ejecutar pruebas en cada PR, repetir integración en staging antes de liberar y registrar defectos y correcciones en Jira. No ejecutar pruebas destructivas sobre datos reales.

| Tipo | Herramienta | Entrada / salida |
|---|---|---|
| Unitaria | PHPUnit / Node test | Funciones aisladas; resultados sin fallos y reporte de cobertura |
| API / integración | PHPUnit, SQLite en memoria, MySQL de pruebas, Postman/Newman | Migraciones aplicadas; casos válidos e inválidos y saldos consistentes |
| Interfaz / E2E | Navegador, React y API real | Cuenta de prueba, datos ficticios; recorridos completos y sin errores bloqueantes |
| Seguridad | PHPUnit y revisión de configuración | Rechazar acceso inválido, ataques de entrada, expiración, reutilización y abuso |
| Operativa | curl, journalctl, MySQL | HTTPS válido, worker activo, respaldo restaurable, servicios saludables |

Criterio de entrada: revisión candidata identificada, ambiente aislado, dependencias instaladas y datos de prueba disponibles. Criterio de salida: todos los Must aprobados, cero defectos críticos/altos abiertos, saldos conciliados, evidencias revisadas, HTTPS y restauración de respaldo comprobados. No dar por aprobadas pruebas no ejecutadas.

## Reproducción
Backend: composer install; copiar .env.example a .env; php artisan key:generate; vendor/bin/phpunit. Para cobertura con Xdebug: XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-text --coverage-clover coverage.xml --log-junit junit.xml. Frontend: npm ci; npm run lint; npm run build; node --test. Para cobertura JS: node --experimental-test-coverage --test. Postman: importar MADU.postman_collection.json, configurar URL y credenciales privadas de una base descartable. Los pipelines QA ejecutan pruebas en cada PR; verificar el resultado en Actions, no asumir éxito por existir YAML.

## Matriz de casos
Resultados históricos se indican solamente cuando hay evidencia; los casos de nube pendientes requieren nueva ejecución y captura sin secretos. Las referencias PHP son archivos en tests/Feature salvo indicación.

| ID | Descripción | Precondición | Pasos | Esperado | Obtenido / evidencia | Estado |
|---|---|---|---|---|---|---|
| CP01 | Login válido | Cuenta activa | POST login con credenciales correctas | Token o reto MFA | Scrum8ApiTest, UsuarioPerfilTest | Aprobado automatizado |
| CP02 | Login incorrecto | Cuenta de prueba | POST login incorrecto | 400, sin token | UsuarioPerfilTest | Aprobado automatizado |
| CP03 | MFA | MFA configurado | Login, código válido, repetir | Token único; rechazo del reuso | MfaTest | Aprobado automatizado |
| CP04 | MFA vencido | Reto existente | Avanzar reloj, verificar | Sin token | MfaTest | Aprobado automatizado |
| CP05 | Roles | Token inventario | Intentar ajuste y administrar usuarios | 403 y saldo intacto | InventarioPermisosApiTest, AdministracionApiTest | Aprobado automatizado |
| CP06 | Sesiones | Dos tokens de una cuenta | Listar y cerrar el segundo | Solo sesión elegida revocada | SesionApiTest | Aprobado automatizado |
| CP07 | Inactividad | Token activo | Avanzar reloj al límite | 401 | SesionApiTest | Aprobado automatizado |
| CP08 | Productos | Catálogos existentes | Alta, duplicado, modificación y baja | 201, 400, actualización correcta | Scrum8ApiTest | Aprobado automatizado |
| CP09 | Entrada | Producto y presentación | Registrar 2.5 unidades | Saldo aumenta 2.50 | Scrum8ApiTest; prueba manual de entrada 5 kg | Aprobado automatizado / manual histórico |
| CP10 | Salida excesiva | Existencia 2.5 | Solicitar salida 3 | 400; saldo intacto | Scrum8ApiTest | Aprobado automatizado |
| CP11 | Ajuste | Administrador y existencia | Ajuste negativo con motivo | Saldo e historial correctos | Scrum8ApiTest | Aprobado automatizado |
| CP12 | Equivalencias | Factor 10.5 | Entrada 2 presentaciones | 21 unidades base | Scrum8ApiTest | Aprobado automatizado |
| CP13 | Proveedor | Producto y proveedor activos | Asociar dos veces | Una relación | ProductoProveedorApiTest | Aprobado automatizado |
| CP14 | Filtros | Catálogo con datos | Combinar criterios | Solo coincidencias | FiltrosInventarioApiTest | Aprobado automatizado |
| CP15 | Reporte | Movimientos por periodo | Consultar totales | No mezclar unidades | ReporteInventarioApiTest | Aprobado automatizado |
| CP16 | Auditoría | Administrador | Alta y cambio de datos; consultar | Actor, fecha y registro | AuditoriaAutomaticaTest | Aprobado automatizado |
| CP17 | Recuperación email | Correo verificado | Solicitar, recibir y restablecer | Nueva contraseña; tokens revocados | PasswordRecoveryTest; prueba manual reportada | Aprobado automatizado / manual histórico |
| CP18 | Pregunta secreta | Respuesta configurada | Restablecer con respuesta | Nueva contraseña | PasswordRecoveryTest; prueba manual reportada | Aprobado automatizado / manual histórico |
| CP19 | SMS | Teléfono verificado | Solicitar SMS, introducir código y cambiar | Nueva contraseña | Adaptador simulado; nube error 60410 observado | Pendiente real en nube |
| CP20 | Llamada | Teléfono verificado | Solicitar llamada, introducir código | Nueva contraseña | Adaptador simulado | Pendiente real en nube |
| CP21 | Token inválido | Sin token válido | GET ruta protegida | 401 | SecurityMiddlewareTest | Aprobado automatizado |
| CP22 | Inyección SQL | Cuenta de prueba | Login con identificador de prueba malicioso | 400 sin token | LoginRateLimitTest | Verificar en nueva suite |
| CP23 | Fuerza bruta | Ambiente aislado | 30 intentos; siguiente solicitud | 429; después del intervalo acepta | LoginRateLimitTest | Verificar en nueva suite |
| CP24 | XSS | Ambiente aislado | Texto HTML en campo permitido, consultar UI | Texto inerte, sin ejecución | Captura y consola por registrar | Pendiente |
| CP25 | CSRF | Sesión bearer, origen distinto | Solicitud sin Authorization | 401; no modificar estado | Revisar configuración CORS y navegador real | Pendiente |
| CP26 | HTTPS | Staging activo | curl /up y /login con TLS validado | 200, certificado válido | Evidencia histórica /up HTTP 200 TLS 0 | Aprobado histórico / repetir |
| CP27 | Respaldo | Base aislada y copia autorizada | Restaurar, comparar conteos y saldos | Coincidencia | Sin ejecución confirmada | Pendiente |
| CP28 | Flujo E2E | Staging y usuario de prueba | Login, alta, entrada, salida, reporte, logout | Saldo correcto y sesión revocada | Prueba manual de login/alta/entrada/persistencia; recorrido completo por repetir | Parcial |

## Registro de defectos
Severidad sugerida para revisión del equipo; estados respaldados por PRs, no sustituyen Jira.

| ID | Defecto / reproducción | Severidad propuesta | Resolución y rastreo | Estado |
|---|---|---|---|---|
| BUG01 | Inventario intenta registrar ajuste | Alta | PR backend 26, autorización | Integrado |
| BUG02 | Cambiar unidad base tras movimientos altera interpretación histórica | Alta | PR backend 25, conservación de unidad; regresiones | Integrado |
| BUG03 | Filtros y asociaciones inconsistentes al guardar | Media | PR frontend 17, pruebas de regresión | Integrado |
| BUG04 | SMS no recibido al recuperar desde nube; Twilio 60410 | Alta | PR backend 19, adaptador Verify; confirmar proveedor | Pendiente validación |
| BUG05 | Seeder local rechazaba MySQL al ejecutar db:seed | Media | PR backend 27, seeder configurable | Integrado; confirmar despliegue |
| BUG06 | Login sin límite explícito por IP | Alta | Limitador y prueba de regresión en esta PR | En revisión |
| BUG07 | Filtros de auditoría limitados a página actual | Media | PR frontend 17 lo documenta; requiere contrato remoto | Pendiente |

## Evidencias y seguimiento
PR backend 25: 64 pruebas/752 aserciones SQLite tras correcciones; también registra una ejecución previa de 63/729 en SQLite y MySQL 8.4. PR backend 27: 68/776 SQLite. PR frontend 17: 30 pruebas, lint y build aprobados, revisión visual a 360 px en Chrome/Edge/Firefox reportada en PR. Estos datos son históricos, no certifican automáticamente la siguiente revisión. Adjuntar salida de Actions y resultados manuales con fecha, revisión, ambiente, operador y estado. No publicar códigos OTP, tokens, correos reales ni contraseñas.

## Ejecución de la revisión QA
Backend en PHP WASM/SQLite: 72 pruebas, 816 aserciones, cero fallos; CP22 y CP23 aprobados en suite automatizada. La cobertura PHP queda pendiente de ejecución con Xdebug en el runner nativo; no se atribuye un porcentaje sin medición.
Frontend: lint y build aprobados; 30 pruebas sin fallos. Cobertura Node de los módulos JS cargados: 92.49% líneas, 85.29% ramas, 82.35% funciones. No incluye componentes JSX no cargados por el runner.

GitHub Actions de la primera revisión: [Backend QA](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/actions/runs/47278587756), 72 pruebas/816 aserciones y 91.34% líneas PHP (1108/1213); artefacto backend-test-results con Clover y JUnit. [Frontend QA](https://github.com/JuanVenado/FRONTED_MADU-MANAGEMENT/actions/runs/47278598179), ejecución satisfactoria. Se añade un job de navegador en ambiente SQLite descartable para CP24, CP25 y CP28; comprobar su ejecución antes de marcarlo aprobado.
