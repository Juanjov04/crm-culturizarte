# Informe de pruebas — Sprint 8 (Release 4: Cierre y Calidad)

**Proyecto:** CRM analítico web-móvil, Editorial Culturizarte · **Equipo:** Juan José Villalba, Sebastián Vallejo
**Norma de referencia:** ISO/IEC 25010 · **Fecha:** diciembre de 2026 · **Versión probada:** rama `main`

## 1. Alcance y estrategia

| Tipo de prueba | Cómo se ejecuta | Qué cubre |
|---|---|---|
| **Caja negra automatizada** | 132 pruebas de PHPUnit (`php artisan test`): peticiones HTTP al portal y a la API, verificando solo entradas y salidas | RF-01 a RF-05, RNF-01, RNF-02 y RNF-04 |
| **Rendimiento y concurrencia** | `php artisan crm:prueba-carga`: peticiones simultáneas reales contra un servidor de 8 procesos sobre PostgreSQL 15 | RNF-01 y concurrencia (stock, duplicados, citas) |
| **Análisis estático** | Laravel Pint con el preset PSR-12 | RNF-05 |
| **Manual / UAT** | Escenarios guiados con usuarios de la editorial ([plan-uat.md](plan-uat.md)) | RF de punta a punta en la app móvil, RNF-03 (usabilidad) |

Todo lo automatizado se ejecuta en cada *push* a `main` en GitHub Actions. Si falla cualquier paso, el pipeline queda en rojo.

**Entorno de pruebas:**

- **Pruebas automáticas:** SQLite en memoria (`.env.testing`), aisladas de los datos reales.
- **Migraciones, carga y concurrencia:** PostgreSQL 15, el mismo motor que Supabase.
- **App:** Android 14 (emulador Pixel 5, API 34).

## 2. Resumen de resultados

| Indicador | Resultado |
|---|---|
| Pruebas automatizadas | **132 aprobadas / 0 fallidas** (680 verificaciones) |
| Requerimientos funcionales cubiertos | RF-01, RF-02, RF-03, RF-04, RF-05 (100 %) |
| Requerimientos no funcionales verificados | RNF-01, RNF-02, RNF-04 y RNF-05 automáticamente; RNF-03 y la parte móvil de RNF-02, en la UAT |
| Cumplimiento PSR-12 | 100 % de los archivos PHP (`pint --test` sin observaciones) |
| Defectos encontrados y corregidos en el sprint | 4 (sección 6) |

## 3. Pruebas funcionales de caja negra (RF)

| Requerimiento | Archivo de pruebas | N.º | Casos representativos |
|---|---|---|---|
| **RF-01** Registro de visitas | `VisitaWebTest`, `ApiTest`, `CitasTest`, `ObservacionesJuradoTest` | 4 + 9 + 10 (+ jurado) | Registro web y móvil. Agendar una cita futura (no en el pasado). Realizar una cita desde la agenda. Cancelar con motivo obligatorio. Una visita realizada no admite fecha futura. Todos los campos obligatorios. El asesor solo ve sus visitas. |
| **RF-02** Sincronización offline | `SincronizacionTest` | 9 | Paquete offline sincronizado. Reenvío sin duplicar visitas ni stock. Un rechazo no bloquea al resto. Ventana de 7 días. No se puede tomar el uuid de otro asesor. Token obligatorio. |
| **RF-03** Muestras y stock | `MuestrasTest`, `ImportarCatalogoTest` | 17 + 6 | Asignación desde bodega sin exceder el stock. Entrega descuenta el stock del asesor. Sin stock no hay entrega. Compatibilidad por área (sin importar mayúsculas ni tildes). Solo muestras físicas. Importación del kardex. |
| **RF-04** Dashboard e indicadores | `IndicadoresTest`, `CitasTest` | 10 + 2 | Tasa de adopción y churn rate. Filtros por provincia y asesor. Datos de gráficos. Planificadas frente a concretadas y cumplimiento. Acceso solo para Gerente y Administrador. Exportación CSV y PDF. |
| **RF-05** Colegios y docentes | `InstitucionWebTest`, `DocenteWebTest`, `ObservacionesJuradoTest` | 8 + 4 (+ jurado) | Código AMIE único. Alerta al inactivar un colegio con docentes. No se asignan docentes a colegios inactivos. 24 provincias y 223 cantones. Validación de cédula ecuatoriana (opcional). |
| *(jurado)* | `ObservacionesJuradoTest` | 17 | Observaciones de TITA1 y TITA2 repartidas entre RF-01 y RF-05: fecha de la visita, cédula, provincias y cantones, campos obligatorios, pantalla de acceso. |
| Autenticación y roles | `Auth/*`, `ProfileTest`, `ApiTest` | 16 + 5 + 3 | Inicio y cierre de sesión. Recuperación de contraseña. Rechazo de credenciales incorrectas y de usuarios sin rol. |

## 4. Pruebas de requerimientos no funcionales

Casos del archivo `tests/Feature/Crm/CalidadTest.php`. El código del caso aparece en el comentario de cada prueba.

| Caso | RNF (ISO/IEC 25010) | Procedimiento | Resultado esperado | Resultado |
|---|---|---|---|---|
| CP-RNF01-01 | RNF-01 Eficiencia de desempeño | 100 peticiones GET y POST a la API con 60 colegios y 150 visitas cargadas | p95 ≤ 2500 ms | ✔ Aprobado |
| CP-RNF01-02 | RNF-01 | `crm:prueba-carga`: 200 peticiones, 10 simultáneas, sobre PostgreSQL | p95 ≤ 2500 ms, sin errores | ✔ Aprobado (ver 4.1) |
| CP-RNF02-01 | RNF-02 Fiabilidad | Visita con dos muestras; la segunda sin stock | No queda la visita a medias ni se descuenta stock (transacción revertida) | ✔ Aprobado |
| CP-RNF02-02 | RNF-02 | Se pierde la respuesta del servidor y la app reenvía el mismo paquete dos veces | Ninguna visita perdida ni duplicada; stock descontado una sola vez | ✔ Aprobado |
| CP-RNF02-03 | RNF-02 | Paquete con una visita válida y una inválida | La respuesta identifica cada uuid; la rechazada se conserva en el teléfono | ✔ Aprobado |
| CP-RNF02-04 | RNF-02 (manual, app) | Modo avión, registrar visita, cerrar y reabrir la app, reconectar | La visita persiste en SQLite y se sincroniza al volver la red | Por ejecutar en UAT (M5–M7) |
| CP-RNF03-01 | RNF-03 Usabilidad (manual, app) | Registrar visitas sin conexión | 100 % de las pendientes muestran la marca amarilla *"pendiente de sincronizar"* hasta recibir 200/201; las rechazadas, en rojo | Por ejecutar en UAT (M5) |
| CP-RNF04-01 | RNF-04 Seguridad | Recorre **todas** las rutas `api/*` salvo el login | Todas exigen `auth:sanctum` y responden 401 sin token | ✔ Aprobado |
| CP-RNF04-02 | RNF-04 | Recorre todas las páginas del portal | Todas, salvo las de acceso, exigen sesión | ✔ Aprobado |
| CP-RNF04-03 | RNF-04 | Login y luego se avanza el reloj 481 minutos | El token expira (401); la expiración se informa al iniciar sesión | ✔ Aprobado |
| CP-RNF04-04 | RNF-04 | Cerrar sesión en la app | El token queda revocado | ✔ Aprobado |
| CP-RNF04-05 | RNF-04 | Con HTTPS exigido (producción), petición por HTTP | La API responde 403 y el portal redirige a `https://` | ✔ Aprobado |
| CP-RNF04-06 | RNF-04 | Revisión de contraseñas en la base y en las respuestas | Guardadas con hash bcrypt; nunca se devuelven | ✔ Aprobado |
| CP-RNF04-07 | RNF-04 | Abrir `/register` e ingresar con un usuario sin rol | 404 y acceso denegado | ✔ Aprobado |
| CP-RNF04-08 | RNF-04 | 11 intentos de login fallidos en un minuto | Respuesta 429 (protección contra fuerza bruta) | ✔ Aprobado |
| CP-RNF05-01 | RNF-05 Mantenibilidad | `./vendor/bin/pint --test` (PSR-12) en el pipeline | 0 archivos con observaciones | ✔ Aprobado |
| CP-RNF05-02 | RNF-05 | Revisión de estructura | Modelos, controladores (Web/API), `FormRequest`, `Actions` y vistas separados (MVC) | ✔ Aprobado |

### 4.1 Rendimiento y concurrencia sobre PostgreSQL (pipeline)

`crm:prueba-carga` se ejecuta en cada *push* contra `php artisan serve` con 8 procesos y PostgreSQL 15. Los resultados quedan como anotaciones de la ejecución en GitHub Actions; las cifras corresponden a la ejecución 47970915236:

| Prueba | Procedimiento | Criterio | Resultado |
|---|---|---|---|
| CP-RNF01-02 Tiempo de respuesta | 200 peticiones mixtas (GET instituciones, docentes, visitas e inventario; POST visitas), 10 simultáneas | p95 ≤ 2500 ms, 0 errores | ✔ p95 **447 ms**, media 244 ms, máx. 460 ms; 0 errores de 200 |
| CP-CON-01 Stock concurrente | 20 entregas simultáneas de 1 muestra con stock de 5 | 5 aceptadas, 15 rechazadas, stock final 0 (nunca negativo) | ✔ 5 aceptadas, 15 rechazadas, 5 entregadas, stock final 0 |
| CP-CON-02 Visita duplicada | 10 envíos simultáneos con el mismo `uuid_offline` | 1 sola visita guardada, 0 errores | ✔ 1 visita guardada, 0 errores |
| CP-CON-03 Cita realizada a la vez | 10 envíos simultáneos que realizan la misma cita con 1 muestra | Cita realizada y stock descontado una sola vez | ✔ Cita realizada, stock 9 de 10, 0 errores |

Pruebas lógicas complementarias en `CalidadTest`:

- Realizar dos veces la misma cita descuenta una sola vez.
- El stock de cada asesor es independiente.
- El comando de carga se niega a ejecutarse contra producción.

> **Nota sobre el entorno:** en una PC de desarrollo con Windows, contra la base local y con un servidor de un solo proceso, la misma prueba dio p95 = 1312 ms con 50 peticiones. El tiempo frente a Supabase depende de la ubicación del servidor: desde Ecuador, la región `us-east-1` respondió en unos 98 ms por consulta.

## 5. Matriz de trazabilidad (requerimiento → evidencia)

| Requerimiento | Prueba automatizada | Prueba de carga | UAT |
|---|---|---|---|
| RF-01 | ApiTest, VisitaWebTest, CitasTest, ObservacionesJuradoTest | CP-RNF01-02 | A3, A6, M2, M4, M5, M8 |
| RF-02 | SincronizacionTest, CP-RNF02-02/03 | CP-CON-02 | M7 |
| RF-03 | MuestrasTest, ImportarCatalogoTest | CP-CON-01, CP-CON-03 | A5, M2, M3 |
| RF-04 | IndicadoresTest, CitasTest | — | G1, G2, G3 |
| RF-05 | InstitucionWebTest, DocenteWebTest | — | A2, A3, A4 |
| RNF-01 | CP-RNF01-01 | CP-RNF01-02 | — |
| RNF-02 | CP-RNF02-01/02/03 | CP-CON-01..03 | M6 |
| RNF-03 | — (interfaz móvil) | — | M5, encuesta E3 y E4 |
| RNF-04 | CP-RNF04-01..08 | — | G4 |
| RNF-05 | CP-RNF05-01 (pipeline) | — | — |

## 6. Defectos encontrados y corregidos en el Sprint 8

| # | Defecto | Severidad | Corrección |
|---|---|---|---|
| D-01 | Dos envíos **simultáneos** de la misma visita (doble toque o reintento) hacían que el segundo fallara con error 500 por el índice único del `uuid_offline`. | Alta | `RegistrarVisita` captura la violación de unicidad y trata el segundo envío como reenvío (responde 200). |
| D-02 | Dos envíos simultáneos que realizaban la **misma cita** podían descontar el stock dos veces. | Alta | La cita se bloquea con `SELECT … FOR UPDATE` dentro de la transacción antes de realizarla o cancelarla. |
| D-03 | Seguía activa la página pública `/register` de la plantilla: cualquiera podía crearse una cuenta, y un usuario sin rol podía entrar al portal. | Alta | Se eliminó el registro público y el portal rechaza a usuarios sin rol, igual que la API. |
| D-04 | 11 archivos no cumplían PSR-12 y no existía HTTPS obligatorio. | Media | Formato corregido con Pint (verificado en el pipeline) y middleware `ExigirHttps` activo en producción. |

## 7. Conclusión

El prototipo cumple los requerimientos funcionales RF-01 a RF-05 y los no funcionales verificables automáticamente: RNF-01, RNF-02, RNF-04 y RNF-05. RNF-03 y la persistencia offline en el teléfono (CP-RNF02-04) se verifican manualmente en la app durante la UAT.

Queda pendiente la **validación con usuarios representativos (UAT)** según [plan-uat.md](plan-uat.md). Sus resultados y el acta firmada completan la fase de Pruebas y Validación.

Recomendaciones para producción:

- Desplegar el backend con HTTPS en una región cercana a Supabase (`us-east-1`).
- Compilar la app con la URL `https://` del servidor.
- Retirar las cuentas de demostración.
