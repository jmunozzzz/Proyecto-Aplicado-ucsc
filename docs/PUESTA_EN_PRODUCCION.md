# Puesta en producción de App NM

Guía para instalar App NM (Laravel 12) en un servidor. Todo lo que no depende del hosting ya está preparado
en el repositorio. Cuando exista el servidor, sigue estos pasos en orden.

## 1. Requisitos del servidor

- **PHP 8.2 o superior** con las extensiones `mbstring`, `pdo_mysql`, `bcmath`, `openssl`, `ctype`,
  `fileinfo`, `tokenizer`, `xml`, `curl` y `zip`.
- **Composer 2.**
- **MariaDB 10.4 o superior**, o **MySQL 8.0.16 o superior** (los CHECK de la base lo exigen), con los
  clientes `mysql` y `mysqldump` instalados. Sirven para cargar el esquema y para los respaldos.
- **Servidor web** (Nginx o Apache) con **HTTPS** y la raíz del sitio en la carpeta `public/`, nunca en la
  carpeta del proyecto.
- **Cron** y un gestor de procesos (supervisor o systemd) para las tareas y la cola.
- **No hace falta Node.** El panel usa Tailwind desde su CDN (ver «Pendientes» al final).

## 2. Instalación

```bash
git clone https://github.com/jmunozzzz/Proyecto-Aplicado-ucsc.git app-nm
cd app-nm
git checkout main
composer install --no-dev --optimize-autoloader

cp .env.production.example .env     # completar TODOS los valores (ver sección 3)
php artisan key:generate             # guardar una copia segura de APP_KEY
```

Crea la base y un usuario propio de la app, que no sea root:

```sql
CREATE DATABASE neuromanagement CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
CREATE USER 'app_nm'@'localhost' IDENTIFIED BY '<contraseña larga>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES,
      CREATE VIEW, SHOW VIEW, TRIGGER, LOCK TABLES, EVENT ON neuromanagement.* TO 'app_nm'@'localhost';
```

Después carga las tablas y crea la cuenta administradora:

```bash
php artisan migrate --force                          # carga database/schema/mysql-schema.sql y las migraciones nuevas
php artisan db:seed --class=AdminUserSeeder --force  # usa ADMIN_EMAIL y ADMIN_PASSWORD del .env
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

- **Por qué hay un archivo de esquema:** las migraciones solas no crean el esquema base (persona,
  empresa, programa…). Ese esquema vino de un script SQL externo. `database/schema/mysql-schema.sql` tiene
  la estructura completa (tablas, vistas, triggers y CHECK, sin datos), y `migrate` lo carga cuando la base
  está vacía.
- **Permisos de carpetas:** el usuario del servidor web debe poder escribir en `storage/` y `bootstrap/cache/`.
- **Seeder del administrador:** en producción se niega a correr sin `ADMIN_PASSWORD`, porque la contraseña
  por defecto está en el repositorio. Después de crear la cuenta puedes borrar `ADMIN_PASSWORD` del `.env`.

## 3. Configuración (.env)

`.env.production.example` trae todas las variables con comentarios. Las imprescindibles son:

| Variable | Para qué |
|---|---|
| `APP_URL` | Dirección pública con https. Los enlaces de los correos (invitaciones, cuestionarios, contraseñas) se arman con ella. |
| `APP_DEBUG=false` | Con `true` los errores muestran detalles internos. Configuración lo marca como error. |
| `DB_*` | Base y usuario propio de la app. |
| `MAIL_*` | SMTP real. Con `log` nadie recibe correos. |
| `PRIVACIDAD_RESPONSABLE_*` | Nombre, RUT, domicilio y correo para derechos. Aparecen en los avisos de privacidad (Ley 21.719). |
| `SYSTEME_*`, `CALENDLY_*`, `EC_*` | Integraciones. En producción usar `SYSTEME_WEBHOOK_VALIDAR_IP=true`. |
| `SESSION_SECURE_COOKIE=true` | La sesión solo viaja por https. |

Cuando termines, entra como administrador a **Configuración**. Ahí ves en un solo lugar si falta algo:
correo, tareas, cola, integraciones y responsable de los datos.

## 4. Tareas programadas y cola

**Cron, cada minuto.** Corre las tareas del sistema: la cola hacia Systeme.io, los reportes, los
recordatorios, la sincronización de Evaluaciones EC y el respaldo diario.

```cron
* * * * * cd /ruta/app-nm && php artisan schedule:run >> /dev/null 2>&1
```

**Cola, siempre encendida.** Ejemplo con supervisor:

```ini
[program:app-nm-cola]
command=php /ruta/app-nm/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
```

Después de cada actualización ejecuta `php artisan queue:restart`, para que la cola use el código nuevo.

## 5. Respaldos

- **Respaldo automático:** `php artisan respaldo:base` corre todos los días a las 03:00 de Chile. Deja un
  `.sql.gz` en `storage/app/private/respaldos` y borra los de más de `RESPALDO_DIAS` (14 por defecto).
- **Copia fuera del servidor:** los respaldos contienen datos personales y pagos. Cópialos también a otro
  lugar, como un disco o un almacenamiento externo cifrado, para que una falla del servidor no se lleve la
  base y sus respaldos juntos.
- **Restaurar:**

  ```bash
  gunzip -c storage/app/private/respaldos/neuromanagement-AAAA-MM-DD_HHMMSS.sql.gz | mysql -u app_nm -p neuromanagement
  ```

- **Probado el 16-dic-2026:** el respaldo se restauró en una base aparte y quedó idéntico (78 tablas,
  10 triggers, los mismos datos y horas).

## 6. Webhooks (cuando haya dirección pública)

Con `APP_URL` definida, registra los webhooks desde el servidor:

```bash
php artisan systeme:registrar-webhook
php artisan calendly:registrar-webhook
```

Luego revisa en Configuración que aparezca «Último aviso recibido».

## 7. Actualizar a una versión nueva

```bash
php artisan down
git pull origin main
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
php artisan up
```

## 8. Antes de abrir a usuarios reales

- [ ] Las **pruebas de GitHub Actions** pasan en `main`.
- [ ] **Configuración** sin errores: correo, entorno, responsable de los datos y tareas corriendo.
- [ ] Llegó un **correo de prueba** (botón en Configuración).
- [ ] Hay un **respaldo** en `storage/app/private/respaldos` y una copia fuera del servidor.
- [ ] Están borrados los **datos DEMO** (`php artisan demo:limpiar-ec` muestra qué queda;
      `--confirmar` lo borra).
- [ ] Las **2 operaciones antiguas hacia Systeme.io** quedaron revisadas: enviadas o canceladas.

## Para desarrolladores

- **Después de crear una migración nueva**, corre `php artisan esquema:actualizar` y sube el
  `database/schema/mysql-schema.sql` regenerado. Así una instalación nueva sigue partiendo completa.
- **Pruebas:** `php artisan test` usa SQLite en memoria y no toca la base local. GitHub Actions las corre
  en cada push a `dev` y `main` (`.github/workflows/pruebas.yml`).

## Pendientes conocidos

- **Tailwind desde su CDN:** `https://cdn.tailwindcss.com` es la versión «Play», pensada para desarrollo.
  En producción conviene compilar el CSS con Vite (`npm run build`), por velocidad y para no depender de
  un servidor externo.
- **Sin dominio ni hosting definidos todavía:** faltan los pasos 1 al 6 en el servidor real.
