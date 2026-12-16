# App NM · NeuroManagement Chile

Plataforma de administración de NeuroManagement Chile (Laravel 12). Incluye:

- la landing pública;
- el panel interno: personas, empresas, programas, cohortes, inscripciones, accesos, Evaluaciones EC,
  ventas, pagos, equipo, reglas, privacidad, historial de actividad y configuración;
- el Portal de RRHH para las empresas cliente.

Se integra con Systeme.io (cursos, ventas y etiquetas), Calendly (reuniones) y Google Forms con Apps Script
(Evaluaciones de Evolución Consciente).

## Desarrollo local (Windows con XAMPP)

```bash
composer install
cp .env.example .env              # ajustar DB_* a MySQL/MariaDB y RESPALDO_MYSQLDUMP
php artisan key:generate
php artisan migrate               # en una base vacía carga database/schema/mysql-schema.sql
php artisan db:seed --class=AdminUserSeeder
php artisan serve
```

- **Pruebas:** `php artisan test`. Usan SQLite en memoria y no tocan la base local.
- **Hora:** la base y la app guardan en UTC, y el panel muestra la hora de Chile (`APP_ZONA_VISIBLE`).
- **Después de cada migración nueva:** `php artisan esquema:actualizar` regenera el esquema completo.

## Comandos útiles

| Comando | Qué hace |
|---|---|
| `php artisan respaldo:base` | Respaldo `.sql.gz` de la base. Corre todos los días a las 03:00. |
| `php artisan esquema:actualizar` | Regenera `database/schema/mysql-schema.sql`. |
| `php artisan demo:limpiar-ec` | Muestra los datos DEMO de Evolución Consciente. Con `--confirmar` los borra. |
| `php artisan demo:pagos` | Datos de prueba del módulo Pagos, solo en local. Con `--borrar` los quita. |

## Producción

Ver [docs/PUESTA_EN_PRODUCCION.md](docs/PUESTA_EN_PRODUCCION.md).
