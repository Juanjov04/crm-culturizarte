# Manual técnico — CRM Culturizarte

Guía para instalar, configurar, mantener y extender el sistema.

## 1. Arquitectura

Arquitectura cliente-servidor con una API centralizada y una app móvil *offline-first* (modelo C4, nivel 2):

```
 App móvil (.NET MAUI)                 Portal web (Blade + Alpine.js)
 SQLite local + cola offline           Gerente · Administrador · Asesor
          │  HTTPS + token Sanctum              │  HTTPS + sesión
          └──────────────┐          ┌───────────┘
                         ▼          ▼
               Backend Laravel 12 (API REST /api/v1 + portal)
                         │
                         ▼
               PostgreSQL (Supabase)
```

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.2+, Laravel 12, Laravel Sanctum 4 (tokens con expiración), spatie/laravel-permission 6 (roles) |
| Portal web | Blade, Tailwind CSS 3, Alpine.js 3, Chart.js 4, Vite 7 |
| Base central | PostgreSQL (Supabase) mediante el *Session pooler* |
| App móvil | .NET 8 MAUI (Android), sqlite-net-pcl 1.9 |
| CI | GitHub Actions (`.github/workflows/ci-cd.yml`) |

### 1.1 Organización del código (MVC)

| Carpeta | Contenido |
|---|---|
| `app/Models` | Modelos Eloquent: `Institucion`, `Docente`, `Visita`, `Producto`, `InventarioAsesor`, `AsignacionStock`, `MuestraEntregada`, `User`. |
| `app/Http/Controllers/Web` | Controladores del portal. |
| `app/Http/Controllers/Api` | Controladores de la API de la app móvil. |
| `app/Http/Requests` | Validaciones. `VisitaRequest::reglas()` se comparte entre el portal, la API y la sincronización. |
| `app/Actions` | Lógica de negocio reutilizable: `RegistrarVisita` (ciclo de la cita y la visita, muestras, idempotencia) y `AsignarStock`. |
| `app/Support` | `Indicadores` (KPI y churn), `SeguimientoVisitas` (planificado frente a concretado), `Ecuador` (provincias y cantones), `KardexLibros`. |
| `app/Http/Middleware/ExigirHttps.php` | HTTPS obligatorio en producción (RNF-04). |
| `app/Console/Commands` | `catalogo:importar` (kardex) y `crm:prueba-carga` (rendimiento y concurrencia). |
| `resources/views` | Vistas Blade del portal. |
| `mobile/CulturizarteCRM.Mobile` | App MAUI: `Views/` (pantallas), `Services/` (`ApiClient`, `SincronizacionService`, `BaseLocal`), `Models/`. |

### 1.2 Modelo de datos (resumen)

- `institucions` (código AMIE único) **1—N** `docentes`.
- `visitas`:
  - Pertenecen a un asesor (`user_id`), a una institución y a un docente.
  - `estado`: programada, realizada o cancelada.
  - `uuid_offline` único: garantiza la idempotencia de la sincronización.
  - Fechas: `fecha_programada` y `realizada_en`.
- `muestras_entregadas`: texto y cantidad entregados en una visita.
- `productos`: catálogo y stock de bodega. `inventario_asesores`: stock de cada asesor. `asignaciones_stock`: historial de asignaciones de bodega a asesor.
- Roles (spatie): `Gerente`, `Administrador`, `Asesor`.

## 2. Instalación del portal y la API

Requisitos: PHP 8.2+ con `pdo_pgsql` (o `pdo_sqlite` para trabajar en local), Composer 2 y Node.js 20+.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed      # roles, usuarios y datos de demostración
npm install && npm run build
php artisan serve               # http://127.0.0.1:8000
```

Usuarios de demostración (contraseña `password`): `admin@culturizarte.test`, `gerente@culturizarte.test` y `asesor@culturizarte.test`. **Cambiar o borrar estas cuentas antes de producción.**

### 2.1 Variables de entorno principales

| Variable | Uso |
|---|---|
| `APP_ENV`, `APP_DEBUG`, `APP_URL` | En producción: `production`, `false` y la URL `https://`. |
| `APP_FORCE_HTTPS` | Exige HTTPS en el portal y la API. Por defecto está activo solo cuando `APP_ENV=production`. |
| `TRUSTED_PROXIES` | IPs o rangos del proxy o balanceador del hosting, separados por comas (`*` solo si el hosting no publica sus IPs). Vacío: no se confía en ningún proxy, para que nadie falsifique su IP o la dirección del sitio con cabeceras `X-Forwarded-*`. |
| `APP_DEBUG` | Detalle de errores. Con `APP_ENV=production` queda siempre desactivado, aunque diga `true`. |
| `DB_CONNECTION=pgsql`, `DB_URL` | Cadena del *Session pooler* de Supabase. No se versiona. |
| `DB_PERSISTENT=true` | Reutiliza la conexión con la base remota. |
| `DB_DISABLE_PREPARES=true` | Una sola ida y vuelta por consulta; recomendado con Supabase. |
| `SANCTUM_EXPIRATION` | Minutos de validez del token de la app. Por defecto 480 (8 horas). |
| `SESSION_DRIVER`, `CACHE_STORE` | `file` en local; `database` o `redis` con varios servidores. |

`.env`, `.env.backup-*` y `.env.testing` están en `.gitignore`: **nunca** se suben credenciales.

**API pública de Supabase cerrada:** la migración `2026_12_16_100000_cerrar_api_publica_de_supabase` activa RLS en todas las tablas de `public` y quita los permisos a los roles `anon` y `authenticated` (también para tablas futuras). El CRM no usa esa API: Laravel se conecta como `postgres`, que no se ve afectado. Si se agrega una tabla nueva, volver a revisar el *Security Advisor* de Supabase.

### 2.2 Puesta en producción (checklist)

1. Configurar `APP_ENV=production`, `APP_DEBUG=false` y `APP_URL=https://…`. El sitio debe servirse con un certificado TLS 1.2 o superior.
   Si el sitio queda detrás de un proxy o balanceador, poner sus IPs en `TRUSTED_PROXIES`.
2. Ejecutar:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan migrate --force
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
3. Asegurarse de que `storage/`, `bootstrap/cache/` y `public/portadas/` tengan permisos de escritura. `public/portadas/` guarda las fotos de las portadas (no se sube a Git): incluirla en las copias de seguridad.
4. Crear los usuarios reales y borrar o convertir las cuentas de demostración (sección 2.3).
5. Importar el kardex real (sección 4).
6. Programar `php artisan schedule:run` cada minuto (cron del servidor o servicio *cron* del hosting): borra a diario los accesos de la app vencidos y los enlaces de recuperación caducados.
7. Revisar las librerías con `composer audit` y `npm audit`; actualizar con `composer update` si hay avisos.
8. Compilar la app móvil apuntando a la URL `https://` del servidor (sección 3).

### 2.3 Cuentas de usuario

No hay registro público. El Gerente gestiona las cuentas desde el portal, en **Usuarios** (`UsuarioController`). También se pueden gestionar desde la terminal del servidor, por ejemplo para crear el primer gerente. Las contraseñas se escriben ocultas y nunca se muestran.

```bash
php artisan crm:usuario listar                 # cuentas, rol y visitas (marca las de demostración)
php artisan crm:usuario crear                  # crea una cuenta, o la actualiza si el correo ya existe
php artisan crm:usuario clave correo@dominio   # cambia la contraseña y cierra las sesiones de la app
php artisan crm:usuario correo actual@dominio nuevo@dominio   # cambia el correo de acceso
php artisan crm:usuario eliminar correo@dominio
```

- Las contraseñas deben tener al menos 8 caracteres, con letras y números.
- Una cuenta con visitas no se borra, para no perder el historial.
- Para convertir una cuenta de demostración con visitas en una real, se le cambia la contraseña con `clave`.

## 3. App móvil

Requisitos: .NET 8 SDK con la carga de trabajo `maui-android` y el Android SDK.

```bash
cd mobile/CulturizarteCRM.Mobile
dotnet build -f net8.0-android -t:Run     # con un emulador o un teléfono conectado
```

- **URL del servidor:** se define en `Services/ApiClient.cs` (`UrlBase`). Para desarrollo usa `http://10.0.2.2:8000/api/v1/`, que en el emulador apunta al `localhost` de la PC. Para la versión de producción, cambiar esa URL por la `https://` del servidor antes de compilar.
- **Datos locales:** SQLite en el almacenamiento privado de la app, con la cola de visitas pendientes, las citas y el inventario en caché.
- **Sincronización:**
  - Al volver la conexión, `SincronizacionService` envía la cola a `POST /api/v1/sincronizacion`.
  - Cada visita se borra de la cola solo cuando el servidor la confirma; las rechazadas se conservan con el motivo.

## 4. Inventario real (kardex)

Las cantidades reales son de la empresa y **no se suben a Git** (el repositorio es público).

1. Exportar el kardex desde Excel como CSV con las columnas `CODIGO`, `NOMBRE`, `OBSERVACIONES` y `CANT`.
2. Guardarlo en `storage/app/private/inventario/kardex.csv`.
3. Ejecutar `php artisan catalogo:importar --simular` para revisar y `php artisan catalogo:importar --desactivar-otros` para importar.

## 5. API REST v1

Base: `/api/v1`. Respuestas JSON con la forma `{ success, message, data }`. Todas las rutas, excepto el login, exigen la cabecera `Authorization: Bearer <token>`.

| Método | Ruta | Descripción |
|---|---|---|
| POST | `/auth/login` | `email`, `password` → token y expiración. Límite de 10 intentos por minuto. |
| GET | `/auth/me` | Usuario actual. |
| POST | `/auth/logout` | Revoca el token. |
| GET | `/instituciones` | Instituciones activas con docentes. |
| GET | `/instituciones/{id}` | Detalle de una institución. |
| GET | `/instituciones/{id}/docentes` | Docentes de la institución. |
| GET | `/visitas?estado=&por_pagina=` | Visitas del asesor, paginadas (máximo 100 por página). |
| POST | `/visitas` | Agenda (`estado=programada`), registra (`realizada`) o cancela (`cancelada`) una visita. Responde 201 si es nueva y 200 si es un reenvío. |
| GET | `/visitas/{id}` | Detalle de una visita. |
| GET | `/inventario` | Stock de muestras del asesor. |
| POST | `/sincronizacion` | `{ visitas: [...] }`: lote offline. Responde el resultado de cada `uuid_offline` (sincronizado o rechazado, con errores). |

Reglas clave:

- Una visita realizada no puede tener fecha futura.
- Una cita no puede programarse en el pasado (margen de 15 minutos) ni a más de 365 días.
- Las visitas offline se aceptan hasta 7 días después.
- Las muestras solo son físicas, del área del docente y con stock del asesor.

## 6. Calidad, pruebas y CI

```bash
php artisan test                 # 132 pruebas, sobre SQLite en memoria (.env.testing)
./vendor/bin/pint --test         # PSR-12 (RNF-05); sin --test corrige el formato
php artisan crm:prueba-carga --url=http://127.0.0.1:8000   # rendimiento y concurrencia
```

- **`.env.testing`** debe apuntar a `sqlite` con `:memory:` para que las pruebas nunca toquen Supabase.
- **`crm:prueba-carga`** crea sus propios datos y los borra al terminar. Se niega a correr en producción o contra Supabase salvo con `--forzar`.
- **El pipeline** se ejecuta en cada *push* a `main`:
  1. Instala las dependencias.
  2. Verifica PSR-12.
  3. Migra sobre PostgreSQL 15.
  4. Compila los assets.
  5. Ejecuta las pruebas.
  6. Lanza `crm:prueba-carga` contra un servidor con 8 procesos para verificar RNF-01 y la concurrencia.

El detalle de los casos y resultados está en el [informe de pruebas](informe-pruebas.md).

## 7. Mantenimiento

- **Nueva funcionalidad:**
  1. Crear la migración y el modelo.
  2. Crear el `FormRequest` de validación.
  3. Poner la lógica en el controlador o, si se comparte, en una `Action`.
  4. Crear la vista o la ruta de la API.
  5. Escribir la prueba en `tests/Feature/Crm`.
- **Roles:** proteger las rutas con el middleware `role:` (ver `routes/web.php`).
- **Respaldo:** Supabase hace respaldos diarios en el plan de pago. En el plan gratuito, exportar periódicamente con `pg_dump` usando la cadena de conexión.
- **Plan gratuito de Supabase:** el proyecto se pausa tras una semana sin uso y se reanuda desde el dashboard de Supabase.
