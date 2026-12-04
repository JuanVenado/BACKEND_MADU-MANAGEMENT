# Manual de usuario — MADU Inventario

## Acceso y seguridad
Abre la aplicación HTTPS proporcionada por el administrador. Solicita una cuenta de demostración por un canal privado. Entra con correo institucional o identificador y contraseña; si se exige cambio temporal, define una nueva. Si MFA está activo, introduce el código actual de tu app autenticadora. Nunca compartas contraseñas ni códigos.

## Panel principal
El panel muestra productos activos, existencias bajas y movimientos. Las alertas aparecen cuando el saldo es igual o menor al mínimo. Usa la navegación lateral para cambiar de módulo.

## Administrador: usuarios y permisos
En Usuarios y permisos, registra una cuenta con nombre, cargo, correo y rol. Si corresponde, registra teléfono en formato internacional. Entrega la contraseña temporal de forma privada. El rol inventario puede registrar entradas/salidas y consultar; los ajustes y administración de catálogos requieren administrador.

## Catálogos y productos
1. En Catálogos, crea categorías, unidades y presentaciones.
2. En Productos, registra nombre, código único, categoría, unidad base y stock mínimo.
3. Asigna las presentaciones y factores de conversión; por ejemplo una caja equivale a 12 piezas.
4. En Proveedores, registra los datos solicitados y vincula proveedores con productos desde la opción de asociación.
5. Desactiva registros que ya no operen; no elimines historial.

## Movimientos
1. Abre Registro de movimientos y selecciona Entrada, Salida o Ajuste.
2. Elige producto y presentación, cantidad y referencia; para ajuste indica motivo.
3. Revisa el saldo mostrado y confirma. Una entrada suma; una salida resta y se rechaza si supera existencias. Ajustes requieren permiso.
4. Verifica el saldo posterior en el historial o ficha. Ejemplo: entrada de 2 cajas de 12 piezas suma 24 piezas; salida de 5 piezas deja 19.

## Reportes y auditoría
En Reportes selecciona periodo, aplica filtros y consulta totales y existencias. No sumes cantidades de unidades incompatibles. En Auditoría (administrador), consulta actor, fecha, operación y registro afectado; los filtros disponibles se aplican a la página cargada.

## Configuración de cuenta
- Verificación en dos pasos: introduce contraseña actual, agrega la clave al autenticador y confirma el código.
- Recuperación: verifica correo o teléfono mediante código y configura respuesta secreta. El teléfono lo registra un administrador.
- Sesiones: consulta dispositivos y cierra una sesión remota o todas las demás. Cierra sesión al terminar en equipos compartidos.

## Olvidé mi contraseña
Desde el acceso, selecciona recuperación, introduce el correo asociado y elige un medio configurado. Para correo, SMS o llamada, usa el código recibido; para pregunta secreta responde correctamente. Establece y confirma la nueva contraseña e inicia sesión. La entrega de SMS/llamada depende del proveedor; si falla, usa otro método verificado o contacta al administrador. No compartas códigos.

## Solución de problemas
Credenciales incorrectas: verifica identificador y contraseña. Sesión vencida: vuelve a iniciar. Acceso denegado: verifica rol. Saldo insuficiente: corrige la cantidad; no intentes saltar el control. Sin código: revisa el medio registrado y espera el intervalo de reintento. Si persiste, registra el incidente con pasos y hora sin incluir secretos.

## Demostración
En un entorno de prueba autorizado el administrador puede aprovisionar una cuenta de demo mediante el seeder documentado en DIGITALOCEAN.md. No se publican credenciales de producción. Este manual textual acompaña la aplicación; las capturas de la versión final deben obtenerse durante la aceptación.
