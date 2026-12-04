# Registro y gestión de defectos — MADU Inventario

**Equipo 1 · Desarrollo Web Integral · Unidad 2 y 3**  
**Fecha de corte:** 4 de diciembre de 2026 (México).  
**Alcance:** React, Laravel, MySQL, autenticación, inventario, integración, despliegue y automatización.

## 1. Objetivo y metodología

Conservar la trazabilidad de las incidencias detectadas durante desarrollo, revisión de Pull Requests, pruebas funcionales y despliegue. Se mantienen los identificadores BUG01–BUG07 del registro histórico de [QA.md](QA.md) y se amplía el seguimiento. Los pasos se reproducen en una base descartable, no en producción; las severidades son propuestas retrospectivas, no mediciones oficiales de Jira. Los estados se basan en PR integradas, pruebas verificadas y observaciones reportadas; no se inventan fechas individuales ni resultados.

**Severidad:** crítica = compromiso grave o indisponibilidad total confirmada; alta = riesgo significativo de seguridad, integridad o bloqueo de un flujo principal; media = flujo limitado, regresión o impacto operativo acotado; baja = presentación o documentación. Una alerta de dependencia no confirma explotación. **Estado:** integrado = corrección en main; pendiente = requiere solución o evidencia; validación pendiente = solución implementada pero prueba real incompleta.

## 2. Inventario de defectos e incidencias

| ID | Módulo / incidencia | Severidad propuesta | Estado | Referencia |
|---|---|---|---|---|
| BUG01 | Ajustes accesibles incorrectamente según rol y pruebas antiguas incompatibles | Alta | Integrado | Backend [#16](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/16), [#26](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/26) |
| BUG02 | Cambio de unidad base altera la interpretación histórica | Alta | Integrado | Backend [#25](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/25) |
| BUG03 | Regresiones en filtros, carga, indicadores y guardado parcial de proveedores | Media | Integrado | Frontend [#17](https://github.com/JuanVenado/FRONTED_MADU-MANAGEMENT/pull/17) |
| BUG04 | SMS de recuperación no recibido en nube (Twilio 60410) | Alta | Validación pendiente | Backend [#19](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/19), MADU-30 |
| BUG05 | Seeder de prueba rechazaba ejecución en MySQL productivo | Media | Integrado | Backend [#27](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/27) |
| BUG06 | Login sin limitación explícita de solicitudes por IP | Alta | Integrado | Backend [#28](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/28) |
| BUG07 | Búsqueda de auditoría limitada a página cargada | Media | Pendiente | Frontend [#17](https://github.com/JuanVenado/FRONTED_MADU-MANAGEMENT/pull/17) |
| BUG08 | Token válido de cuenta desactivada podía acceder a rutas generales | Alta | Integrado | Backend [#26](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/26), MADU-27 |
| BUG09 | Configuración de MFA devolvía 500 por APP_KEY ausente | Alta | Resuelto en ambiente de prueba | Diagnóstico Laravel; backend [#17](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/17) |
| BUG10 | Formulario telefónico rechazaba códigos de seis dígitos | Media | Integrado | Frontend [#14](https://github.com/JuanVenado/FRONTED_MADU-MANAGEMENT/pull/14), backend [#19](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/19) |
| BUG11 | Contraste y paleta inconsistentes | Baja | Integrado | Frontend [#16](https://github.com/JuanVenado/FRONTED_MADU-MANAGEMENT/pull/16) |
| BUG12 | Catálogos inactivos no podían reactivarse desde la interfaz | Media | Integrado | Frontend [#19](https://github.com/JuanVenado/FRONTED_MADU-MANAGEMENT/pull/19), backend [#29](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/29) |
| BUG13 | Pipeline E2E incompatible con runner Ubuntu 26.04 | Media | Integrado | Backend [#28](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/28) |
| BUG14 | Playwright no localizaba el campo Producto | Media | Integrado | Backend [#28](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/28), commit 0f08dc2 |
| BUG15 | npm audit reporta una vulnerabilidad crítica | Crítica (alerta reportada) | Pendiente diagnóstico | Salida de despliegue 4/12/2026 |
| BUG16 | Manual PDF v2 contiene instrucciones y evidencias desactualizadas | Media | Pendiente | Backend [#30](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/30) |
| BUG17 | Recuperación por llamada no revalidada en nube | Alta | Validación pendiente | Backend [#19](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/pull/19), MADU-30 |

## 3. Fichas de reproducción, resultado y resolución

### BUG01 — Autorización de ajustes
- **Precondición:** producto con saldo, presentación y cuentas administrador e inventario activas.
- **Pasos:** registrar entrada; intentar ajuste con inventario; repetir con administrador y motivo válido.
- **Esperado:** inventario recibe 403 sin modificar saldo; administrador autorizado recibe 201.
- **Observado:** las pruebas Scrum8ApiTest antiguas esperaban 201 sin cuenta con rol adecuado; recibían 403 en las dos operaciones de ajuste. La regla correcta exige administrador.
- **Resolución:** restringir ajustes por rol y separar los escenarios de éxito y rechazo en las pruebas.
- **Evidencia:** InventarioPermisosApiTest; Scrum8ApiTest; PR #16 y #26. No se considera fallo del control que una solicitud no autorizada reciba 403.

### BUG02 — Unidad histórica de movimientos
- **Precondición:** producto con historial, incluso si saldo actual es cero.
- **Pasos:** registrar movimientos, intentar cambiar su unidad base y consultar reporte.
- **Esperado:** conservar la unidad vigente al momento del movimiento y rechazar un cambio incompatible.
- **Observado:** durante revisión se identificó que interpretar movimientos con la unidad corriente podía alterar el significado de cantidades antiguas.
- **Resolución:** almacenar unidad_base por movimiento, bloquear cambios de unidad con historial, validar consistencia bajo transacción y agrupar cantidades por unidad. Los registros legados sin unidad histórica reciben la unidad vigente al migrar; no se reconstruyen unidades desconocidas.
- **Evidencia:** ReporteInventarioApiTest; PR #25 (54/662 en rama y 64/752 integración SQLite; MySQL no repetido para ese último parche).

### BUG03 — Filtros, indicadores y asociaciones del frontend
- **Precondición:** productos/proveedores asociados y datos de movimientos.
- **Pasos:** combinar filtros, actualizar un producto, consultar indicadores/reportes; provocar fallo parcial al guardar asociaciones en ambiente de prueba y reintentar.
- **Esperado:** resultados coherentes, indicadores actualizados y reintento sin asociaciones duplicadas ni pérdidas.
- **Observado:** regresiones de carga de productos, indicadores/reportes desactualizados y guardados parciales detectados en revisión de PR.
- **Resolución:** reconciliar asociaciones, actualizar consultas e indicadores y alinear los filtros con el contrato API.
- **Evidencia:** frontend #17, lint/build y 30 pruebas aprobadas; pruebas de inventario y API.

### BUG04 — SMS no recibido en recuperación de contraseña
- **Precondición:** cuenta con teléfono verificado, worker activo, Twilio Verify configurado.
- **Pasos:** cerrar sesión; solicitar recuperación por SMS desde la aplicación desplegada; revisar logs del worker y Verify.
- **Esperado:** código recibido y restablecimiento válido con revocación de sesiones.
- **Observado:** job RequestPasswordRecovery terminó; diagnóstico directo del adaptador devolvió HTTP 403, código Twilio 60410; no se guardó reto Verify. Lectura del servicio devolvió HTTP 200. No se confirmó entrega posterior.
- **Resolución:** adaptador Twilio Verify e interfaz compatibles integrados; revisar restricciones del proveedor y repetir flujo real. Las pruebas simuladas no acreditan entrega.
- **Evidencia:** backend #19, frontend #14, PasswordRecoveryTest y diagnóstico operativo. No publicar teléfonos, códigos ni tokens.

### BUG05 — Seeder incompatible con nube
- **Precondición:** MySQL de prueba en ambiente production con versión previa.
- **Pasos:** ejecutar db:seed explícitamente.
- **Esperado:** creación del administrador inicial utilizando configuración privada.
- **Observado:** RuntimeException «Los datos de prueba requieren una base SQLite local».
- **Resolución:** separar AdminLocalSeeder de AdminCloudSeeder; en producción usar correo y contraseña configurables, no crear inventario ficticio ni modificar contraseñas/MFA de cuentas existentes.
- **Evidencia:** backend #27, AdminCloudSeederTest y AdminLocalSeederTest; 68 pruebas/776 aserciones. Despliegues posteriores incluyen la corrección; no confundir db:seed con migrate:fresh, que borra datos.

### BUG06 — Protección de login
- **Precondición:** ambiente de prueba, cuenta activa.
- **Pasos:** realizar 30 solicitudes de autenticación fallidas desde la misma IP; realizar una adicional y repetir después de 61 segundos.
- **Esperado:** HTTP 429 al exceder el límite, ningún token por intentos fallidos, acceso legítimo al pasar el intervalo.
- **Observado:** en la revisión del código se detectó ausencia de limitador explícito en /api/login; no se afirma que se haya explotado.
- **Resolución:** throttle:login con 30 solicitudes/minuto por IP y pruebas de regresión.
- **Evidencia:** backend #28; LoginRateLimitTest y pipeline 47280497218. El límite por IP no equivale a una auditoría integral de seguridad.

### BUG07 — Auditoría paginada y búsqueda
- **Precondición:** auditoría con eventos distribuidos en varias páginas.
- **Pasos:** filtrar por usuario/operación/fecha que no aparezca en la página visible.
- **Esperado:** búsqueda global si se ofrece como tal.
- **Observado:** filtros locales solo inspeccionan la página cargada.
- **Resolución pendiente:** definir filtros remotos, aplicar antes de paginar y adaptar el frontend; verificar coincidencias en páginas distintas.
- **Evidencia:** limitación expresamente documentada en frontend #17. No presentar como búsqueda global implementada.

### BUG08 — Acceso con cuenta desactivada
- **Precondición:** token aún válido emitido antes de desactivar la cuenta.
- **Pasos:** desactivar cuenta, usar dicho token para consultar productos o registrar movimiento.
- **Esperado:** 403 sin exponer datos o modificar existencias.
- **Observado:** rutas generales aceptaban tokens de cuentas desactivadas.
- **Resolución:** middleware de cuenta activa en rutas autenticadas y verificación de permisos antes de resolver registros.
- **Evidencia:** backend #26, InventarioPermisosApiTest y SecurityMiddlewareTest; integración reportada 63 pruebas/729 aserciones SQLite y MySQL 8.4.

### BUG09 — Error 500 al configurar MFA
- **Precondición:** Laravel local sin APP_KEY efectiva, sesión de prueba.
- **Pasos:** Configuración → Configurar autenticador con contraseña válida; revisar log.
- **Esperado:** devolver clave de configuración protegida y permitir confirmar TOTP.
- **Observado:** HTTP 500 y MissingAppKeyException. El origen fue configuración de entorno, no un defecto del algoritmo TOTP.
- **Resolución:** configurar clave de aplicación válida en entorno de prueba, limpiar caché, reiniciar servicio. El usuario confirmó funcionamiento. No regenerar APP_KEY de una instalación con información cifrada.
- **Evidencia:** diagnóstico de logs del 30/11; MfaTest y backend #17 (27 pruebas/310 aserciones y recorrido Chromium reportado).

### BUG10 — Código telefónico incompatible
- **Precondición:** Twilio Verify con código de seis dígitos.
- **Pasos:** recibir código telefónico e introducirlo en formulario de verificación o restablecimiento.
- **Esperado:** permitir seis dígitos para Verify y conservar los formatos de otros adaptadores.
- **Observado:** validación del formulario exigía ocho dígitos y bloqueaba el envío.
- **Resolución:** admitir seis u ocho dígitos según el canal/adaptador, conservar validación del servidor.
- **Evidencia:** frontend #14, backend #19; 15 pruebas Node y 39/472 PHPUnit reportadas entonces. Pruebas manuales locales de telefonía confirmadas; BUG04 sigue abierto para nube.

### BUG11 — Contraste de interfaz
- **Precondición:** vistas de catálogos, productos y modales.
- **Pasos:** abrir las vistas, revisar textos, botones y colores.
- **Esperado:** contraste y apariencia consistentes.
- **Observado:** problemas de contraste y paleta reportados en frontend #16.
- **Resolución:** ajustes de variables y hojas de estilo. No se afirma certificación WCAG sin medición específica.
- **Evidencia:** PR frontend #16; revisión visual posterior en #17 reportada a 360 px (Chrome, Edge y Firefox).

### BUG12 — Reactivar registros de catálogo
- **Precondición:** administrador, registro activo de categoría, unidad, proveedor o presentación.
- **Pasos:** desactivar registro; localizar botón Reactivar; cancelar y comprobar que sigue inactivo; repetir y confirmar; recargar.
- **Esperado:** mismo ID y datos, estado activo; una auditoría de modificación y rechazo a usuarios sin permiso.
- **Observado:** interfaz solo ofrecía editar/desactivar; reactivación no disponible.
- **Resolución:** botón Reactivar y PATCH activo=true, actualización de fila y pruebas de autorización/idempotencia.
- **Evidencia:** frontend #19 (31 pruebas, lint y build verificados localmente sobre árbol integrado), backend #29 (77 pruebas/868 aserciones reportadas por el autor; pipeline aprobado). Despliegue comprobado con revisiones dbb02d9 y 66ce237; repetir recorrido manual en nube para evidencia final.

### BUG13 — Incompatibilidad del runner E2E
- **Precondición:** workflow browser-e2e con Playwright 1.56.1 y ubuntu-latest.
- **Pasos:** ejecutar CI y revisar instalación de navegador.
- **Esperado:** Chromium instalado y pruebas ejecutadas.
- **Observado:** Playwright no soportaba Chromium en Ubuntu 26.04 x64; job falló antes de ejecutar pruebas.
- **Resolución:** fijar runner ubuntu-24.04, compatible con esa versión.
- **Evidencia:** [ejecución fallida](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/actions/runs/47279082775), commit 15578a1; instalación pasó en el siguiente pipeline.

### BUG14 — Selector del campo Producto en E2E
- **Precondición:** navegador instalado y servidores React/Laravel levantados con SQLite descartable.
- **Pasos:** iniciar sesión, abrir movimientos, localizar Producto.
- **Esperado:** seleccionar producto de prueba y comprobar entradas/salidas, persistencia, protección y logout.
- **Observado:** timeout de 30 s buscando getByLabel('Producto', exact:true).
- **Resolución:** localizar label y select por texto y opción estable, usar controles específicos; conservar comprobaciones y capturar errores.
- **Evidencia:** [ejecución fallida](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/actions/runs/47279305724), commit 0f08dc2, [ejecución exitosa](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/actions/runs/47280497218). PHPUnit 72/816; reporte Clover/JUnit y captura browser-e2e. El E2E usa SQLite y no certifica MySQL real.

### BUG15 — Alerta crítica de npm
- **Precondición:** instalación de dependencias de frontend en release.
- **Pasos:** ejecutar npm ci y npm audit en una copia aislada del repositorio con lockfile vigente.
- **Esperado:** identificar dependencia, rango afectado y aplicar una corrección compatible; cero alertas críticas verificadas o excepción documentada.
- **Observado:** despliegues del 4/12 mostraron «1 critical severity vulnerability»; Vite compiló. No se obtuvo el detalle del advisory, paquete ni exploitabilidad.
- **Resolución pendiente:** obtener npm audit --json, identificar dependencia directa/transitiva y si es de desarrollo o producción, corregir lockfile en PR, ejecutar lint/build/tests y auditoría nuevamente. No ejecutar npm audit fix --force en producción sin revisar impactos.
- **Evidencia:** salida real de despliegue de revisiones 4c676bf/f8123cd y dbb02d9/66ce237. No afirmar vulnerabilidad explotada.

### BUG16 — Inconsistencias del manual
- **Precondición:** manual PDF v2 de 32 páginas y aplicación actual.
- **Pasos:** comparar instrucciones de páginas 8–12, 14, 17, 20 y 30–32 con código y versión desplegada.
- **Esperado:** campos, botones, permisos y evidencias vigentes.
- **Observado:** SKU descrito opcional, stock inicial inexistente, factores de conversión en formularios incorrectos, botón de catálogo Activar en vez de Reactivar, referencia confundida con motivo obligatorio, QR inexistente, ajustes atribuidos a inventario, documentación QA anterior a CI actual y un correo personal visible.
- **Resolución pendiente:** corregir contenido, anonimizar datos, actualizar evidencias y paginación. El archivo fue integrado sin cambios por instrucción expresa; ello no certifica su exactitud.
- **Evidencia:** docs/Manual_de_Usuario_MADU_Inventario_v2.pdf, PR #30; frontend RegistroModal, MfaSettings y Catalogs; backend StoreMovimientoRequest.

### BUG17 — Recuperación por llamada: prueba real pendiente
- **Precondición:** cuenta de prueba con teléfono verificado, proveedor Verify y worker activos.
- **Pasos:** solicitar llamada desde recuperación, recibir código, confirmar nueva contraseña e intentar acceso anterior.
- **Esperado:** llamada y cambio correctos, contraseña previa rechazada y tokens revocados.
- **Observado:** recuperación por llamada reportada exitosa en entorno local/Trial; no consta revalidación de recuperación por llamada en DigitalOcean después de la incidencia del proveedor.
- **Resolución pendiente:** repetir el flujo real autorizado y documentar resultado sin divulgar datos privados. No registrar como fallo de llamada confirmado en nube ni como prueba aprobada.
- **Evidencia:** backend #19, frontend #14, PasswordRecoveryTest y reporte manual histórico.

## 4. Evidencias consolidadas

| Evidencia | Resultado y alcance |
|---|---|
| [Backend QA #4](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/actions/runs/47280497218) | 72 pruebas/816 aserciones y E2E Chromium aprobados, reportes y captura descargables. |
| [Backend QA reactivación](https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT/actions/runs/47282505952) | Pipeline aprobado en PR #29; autor reportó 77/868 en SQLite. |
| [Frontend QA inicial](https://github.com/JuanVenado/FRONTED_MADU-MANAGEMENT/actions/runs/47278598179) | Pipeline aprobado; 30 pruebas y cobertura de módulos JS cargados 92.49% líneas. |
| [Frontend PR #19](https://github.com/JuanVenado/FRONTED_MADU-MANAGEMENT/pull/19) | Revisión independiente de integración: 31 pruebas, lint y build aprobados. |
| Despliegue APP-MADU 4/12/2026 | Backend dbb02d9, frontend 66ce237, release activo, sin migraciones pendientes. HTTP 200 y TLS validado reportados en despliegue anterior. |
| [Plan y matriz QA](QA.md) | Casos de prueba, alcance, responsables propuestos, criterios de entrada/salida. |

## 5. Seguimiento y cierre

- **Integrados:** BUG01, BUG02, BUG03, BUG05, BUG06, BUG08, BUG10, BUG11, BUG12, BUG13, BUG14 (11).
- **Resuelto en ambiente de prueba:** BUG09 (1).
- **Pendientes:** BUG07, BUG15, BUG16 (3).
- **Validación real pendiente:** BUG04 y BUG17 (2).

Responsables propuestos: backend/seguridad — Carlos y Diego; frontend — Edgar, Ángel y Diego según PR; operación — Carlos; documentación — equipo. Ratificar en Jira. No se modifican asignaciones ni estados de Jira mediante este documento.

Cada corrección futura requiere referencia a PR o ticket, ejecución reproducible, resultado observado, versión probada y revisión por otro integrante. Registrar fecha, ambiente y evidencia; no cerrar por el solo hecho de escribir código. La restauración de respaldo MySQL y los ensayos de rendimiento siguen pendientes como actividades de QA (no defectos confirmados). No se afirma ausencia de defectos críticos hasta diagnosticar BUG15.

Este documento se actualiza cuando una incidencia se reproduce, se corrige o se valida; conserva los resultados históricos sin sustituirlos por afirmaciones no comprobadas.
