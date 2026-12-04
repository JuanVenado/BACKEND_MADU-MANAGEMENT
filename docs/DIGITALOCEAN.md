# Despliegue de MADU en DigitalOcean

Usa dos Droplets Ubuntu 26.04 LTS en la misma región y VPC. El de aplicación tiene Nginx, React, PHP-FPM y el worker de Laravel. El de datos tiene MySQL. La plantilla de Nginx sirve React y Laravel en el mismo dominio y dirige `/api` y `/up` a PHP-FPM.

## Red y DNS

- Crea los Droplets con autenticación por llave SSH. Permite SSH desde la IP administrativa. En el de aplicación abre TCP 80 y 443. En el de datos permite TCP 3306 solo desde la IP privada del Droplet de aplicación.
- Crea un registro DNS A para el dominio público de MADU hacia la IP pública del Droplet de aplicación. Configura el dominio remitente y sus registros DNS por separado desde Resend.
- Conserva la IP privada de ambos Droplets para configurar MySQL. En ningún firewall se debe abrir 3306 a internet.

## Droplet de datos

Instala MySQL con `sudo apt update && sudo apt install mysql-server`. En `/etc/mysql/mysql.conf.d/mysqld.cnf` configura `bind-address` con la IP privada de este Droplet y reinicia MySQL. Desde `sudo mysql`, crea la base y la cuenta para la IP privada de la aplicación, sustituyendo los valores de ejemplo.

```sql
CREATE DATABASE madu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'madu_app'@'IP_PRIVADA_APP' IDENTIFIED BY 'REEMPLAZAR_CON_CLAVE_UNICA';
GRANT ALL PRIVILEGES ON madu.* TO 'madu_app'@'IP_PRIVADA_APP';
```

Comprueba la conexión desde el Droplet de aplicación con `mysql -h IP_PRIVADA_DB -u madu_app -p madu`. Guarda la contraseña en el entorno de la aplicación. Haz respaldos de MySQL fuera del Droplet y prueba que se puedan restaurar.

## Droplet de aplicación

Instala las dependencias. Usa Node.js 22.13 o posterior con npm para el usuario `madu` y comprueba las versiones con `node -v`, `npm -v` y `php -v`.

```bash
sudo apt update
sudo apt install nginx php8.5-cli php8.5-fpm php8.5-mysql php8.5-mbstring php8.5-xml php8.5-curl php8.5-zip composer git unzip certbot mysql-client nodejs npm
sudo adduser --disabled-password --gecos "" madu
sudo install -d -o madu -g madu -m 0755 /var/www/madu /var/www/madu/releases
sudo install -d -o madu -g madu -m 0700 /var/www/madu/repos /var/www/madu/shared/storage
sudo install -d -o root -g root -m 0755 /var/www/acme
```

Como usuario `madu`, clona los repositorios. Si GitHub solicita autenticación, usa llaves de despliegue de solo lectura (una por repositorio) y las URLs SSH de sus alias. Los repositorios Git quedan fuera de la raíz pública de Nginx.

```bash
git clone https://github.com/JuanVenado/BACKEND_MADU-MANAGEMENT.git /var/www/madu/repos/backend
git clone https://github.com/JuanVenado/FRONTED_MADU-MANAGEMENT.git /var/www/madu/repos/frontend
```

Copia `deploy/digitalocean/app.env.example` del backend a `/var/www/madu/shared/.env` con modo 0600. Rellena el dominio, la IP privada de MySQL, su contraseña y los secretos de los proveedores en el servidor. Para una instalación nueva, puedes generar la clave con `php -r 'echo "base64:".base64_encode(random_bytes(32)), PHP_EOL;'`. Conserva esa misma clave en despliegues posteriores. Si migras una base con MFA cifrado, conserva también su clave de origen o prepara la migración de esos secretos.

- `RECOVERY_MAILER=resend` envía por HTTPS con `RESEND_API_KEY` y `MAIL_FROM_ADDRESS`. Usa un remitente de un dominio verificado para enviar al equipo. El remitente de prueba de Resend está restringido al correo de la cuenta.
- Las variables de Twilio Verify requieren desplegar también las ramas que lo integran o las versiones de `main` una vez fusionadas. En Trial, usa destinatarios de pruebas verificados en Twilio.
- La plantilla mantiene sesiones, caché y colas en MySQL y deja Laravel con depuración desactivada.

## Primera publicación y actualizaciones

Ejecuta el script como usuario `madu`. Por defecto utiliza `origin/main` de cada repo. También puedes pasar dos referencias o SHA ya disponibles en los clones para fijar las versiones. El script construye React, instala Laravel, aplica migraciones y cambia el enlace `current` al terminar. En actualizaciones, toma un respaldo de la base antes de aplicar migraciones y comprueba que sean compatibles con la versión que sigue atendiendo peticiones.

```bash
/var/www/madu/repos/backend/deploy/digitalocean/deploy.sh
```

Como administrador del sistema, instala las plantillas de PHP-FPM y del worker desde la copia del backend.

```bash
archivos=/var/www/madu/repos/backend/deploy/digitalocean
sudo install -m 0644 "$archivos/madu.fpm.conf" /etc/php/8.5/fpm/pool.d/madu.conf
sudo install -m 0644 "$archivos/madu-worker.service" /etc/systemd/system/madu-worker.service
sudo systemctl daemon-reload
sudo systemctl enable --now php8.5-fpm madu-worker
sudo systemctl reload php8.5-fpm
```

Con DNS propagado y el puerto 80 abierto, obtén el certificado inicial. Aquí se usa el modo standalone con Nginx detenido. Sustituye el dominio de ejemplo.

```bash
dominio=madu.example.com
sudo systemctl stop nginx
sudo certbot certonly --standalone -d "$dominio"
sed "s/__MADU_DOMAIN__/$dominio/g" "$archivos/madu.nginx.conf" | sudo tee /etc/nginx/sites-available/madu >/dev/null
sudo ln -sfn /etc/nginx/sites-available/madu /etc/nginx/sites-enabled/madu
sudo nginx -t
sudo systemctl enable --now nginx
sudo certbot reconfigure --cert-name "$dominio" --webroot -w /var/www/acme
```

Añade un hook de renovación en `/etc/letsencrypt/renewal-hooks/deploy/` que ejecute `systemctl reload nginx`, con permisos de ejecución. Confirma la renovación con `sudo certbot renew --dry-run`.

Tras cada actualización, reinicia `madu-worker` para que use la versión activa y recarga PHP-FPM. Si debes volver al release anterior, cambia `current` al directorio de esa versión y reinicia ambos servicios. Revertir el enlace no revierte migraciones de base de datos.

## Primera cuenta y verificación

Crea la primera cuenta desde el servidor con Tinker como usuario `madu`. En una instalación nueva, usa un nombre y correo reales de prueba y una contraseña temporal única. El siguiente ejemplo genera la contraseña sin incluirla en el historial de comandos.

```bash
cd /var/www/madu/current/backend
php artisan tinker
```

```php
$roles = ['administrador', 'inventario'];
foreach ($roles as $nombre) { \App\Models\Rol::firstOrCreate(['nombre' => $nombre]); }
$admin = \App\Models\Rol::where('nombre', 'administrador')->firstOrFail();
$temporal = \Illuminate\Support\Str::password(24);
\App\Models\Usuario::registrar(['nombre' => 'Administrador MADU', 'correo_institucional' => 'admin@example.com', 'cargo' => 'Administración', 'rol_id' => $admin->id, 'password' => $temporal], true)->getKey();
echo $temporal;
exit
```

Entrega la contraseña temporal a la persona autorizada. Mantén fuera de producción los datos ficticios locales; el seeder de administración inicial se documenta abajo.

Comprueba HTTPS en `/`, una ruta directa de React como `/login` y la salud de Laravel en `/up`. Una vez que cambies la contraseña temporal, valida inicio de sesión, una operación de inventario y la recepción de un código de recuperación real. Comprueba el worker con `systemctl status madu-worker` y consulta los eventos con `journalctl -u madu-worker`.

### Administrador reutilizable para la nube de pruebas

En el archivo compartido `/var/www/madu/shared/.env`, configura
`MADU_ADMIN_EMAIL=admin-nube@madu.example` y `MADU_ADMIN_PASSWORD` con una
contraseña aleatoria de al menos 16 caracteres, conservada en un gestor seguro.
No subas la contraseña al repositorio. Después:

```bash
cd /var/www/madu/current/backend
sudo -u madu -H php artisan config:cache
sudo -u madu -H php artisan db:seed --force
```

En producción, DatabaseSeeder crea los roles y el administrador inicial, sin
insertar inventario ficticio. Si la cuenta ya existe, conserva contraseña,
MFA y sesiones; no eleva privilegios de una cuenta existente. Si se recrea
la base completa, el administrador vuelve a crearse con los valores
configurados. `migrate:fresh --seed --force` elimina todas las tablas y sus
datos, no solo usuarios: úsalo exclusivamente en una base descartable,
con respaldo si es necesario. El administrador recién creado deberá
configurar MFA y recuperación nuevamente.
