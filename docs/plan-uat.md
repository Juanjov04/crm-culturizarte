# Plan de pruebas de aceptación de usuario (UAT) — CRM Culturizarte

**Objetivo:** que usuarios representativos de Editorial Culturizarte validen que el prototipo cumple los requerimientos RF-01 a RF-05 y RNF-03 en su trabajo real. Corresponde al objetivo específico de Pruebas y Validación (ISO/IEC 25010: adecuación funcional y usabilidad).

## 1. Organización

| Campo | Detalle |
|---|---|
| Participantes | Al menos 1 Coordinador(a) de Ventas (perfil Gerente), 1 Administrador Comercial (perfil Administrador) y 2 asesores comerciales (perfil Asesor). |
| Duración | 60 a 90 minutos por participante. |
| Entorno | Portal web en el navegador y app en un teléfono Android (o emulador), con datos de prueba (no los reales). |
| Conducción | El equipo (Juan José Villalba y Sebastián Vallejo) lee cada escenario, **no ayuda** salvo bloqueo y anota tiempo, errores y comentarios. |
| Criterio de aceptación | ≥ 90 % de los escenarios aprobados, ningún escenario crítico (★) fallido y promedio ≥ 4 de 5 en la encuesta. |

**Antes de la sesión:**

1. Crear las cuentas de los participantes con su rol.
2. Cargar algunos colegios y docentes de prueba.
3. Asignar stock de muestras a los asesores.
4. Instalar la app en el teléfono.

## 2. Escenarios

Para cada escenario marque **Resultado**: ✔ Aprobado · ✖ Fallido · ◐ Con dificultad. Registre también el tiempo y las observaciones.

### Coordinador(a) de Ventas (Gerente), portal web

| # | Escenario (lo que se le pide al usuario) | Resultado esperado | RF | Resultado | Tiempo | Observaciones |
|---|---|---|---|---|---|---|
| A1 ★ | Ingrese al portal con su correo y contraseña. | Entra al Dashboard. | — | | | |
| A2 ★ | Registre un colegio nuevo con todos sus datos. | Se guarda. Si repite el código AMIE, el sistema lo impide. | RF-05 | | | |
| A3 ★ | Registre un docente en ese colegio y agéndele la primera cita con un asesor para mañana. | El docente queda vinculado y la cita aparece como *Programada* en la agenda del asesor. | RF-05 | | | |
| A4 | Marque como inactivo un colegio que tenga docentes. | El sistema alerta sobre los docentes afectados. | RF-05 | | | |
| A5 ★ | Asigne 10 muestras de un texto a un asesor. | El stock de bodega baja y el inventario del asesor sube. No deja asignar más de lo que hay. | RF-03 | | | |
| A6 | Busque las citas vencidas y las visitas de un asesor en *Auditoría de visitas*. | El filtro muestra solo lo pedido. | RF-01 | | | |

### Asesor comercial, app móvil

| # | Escenario | Resultado esperado | RF/RNF | Resultado | Tiempo | Observaciones |
|---|---|---|---|---|---|---|
| M1 ★ | Inicie sesión en la app. | Ve el inicio con sus citas para hoy. | — | | | |
| M2 ★ | Abra la agenda y registre la visita de la cita que le asignaron, entregando 2 muestras. | La cita pasa a *Realizada* y su inventario baja en 2. | RF-01, RF-03 | | | |
| M3 | Intente entregar un texto que no es del área del docente o del que no tiene stock. | La app no lo permite y explica el motivo. | RF-03 | | | |
| M4 | Programe una cita para la próxima semana. Intente también ponerla en una hora pasada. | La cita futura se guarda; la pasada no. | RF-01 | | | |
| M5 ★ | **Active el modo avión** y registre una visita sin cita. | Se guarda en el teléfono con la marca amarilla *pendiente de sincronizar*. | RF-01, RNF-03 | | | |
| M6 ★ | Cierre la app por completo, ábrala de nuevo (aún sin señal) y busque la visita. | La visita sigue ahí, pendiente. | RNF-02 | | | |
| M7 ★ | Desactive el modo avión y sincronice. | La visita se envía, desaparece la marca amarilla y aparece en el portal. No se duplica. | RF-02 | | | |
| M8 | Cancele una cita indicando el motivo. | La cita queda *Cancelada* con el motivo visible en el portal. | RF-01 | | | |

### Administrador Comercial, portal web

| # | Escenario | Resultado esperado | RF | Resultado | Tiempo | Observaciones |
|---|---|---|---|---|---|---|
| G1 ★ | Revise en el Dashboard cuántas citas se planificaron y cuántas se concretaron este mes, y qué asesor tiene menor cumplimiento. | Ve los KPI, el gráfico planificado/concretado y la tabla por asesor. | RF-04 | | | |
| G2 ★ | En *Indicadores (BI)*, filtre por una provincia y un asesor e interprete el churn rate. | Los indicadores y gráficos cambian con los filtros. | RF-04 | | | |
| G3 | Exporte el CSV de visitas y ábralo en Excel (o impórtelo en Power BI). | El archivo abre con columnas y acentos correctos. | RF-04 | | | |
| G4 | Intente entrar a *Instituciones* o registrar una visita. | El sistema no se lo permite: el perfil Administrador es solo de consulta. | — | | | |

## 3. Encuesta de satisfacción (al terminar)

Escala: 1 = Muy en desacuerdo … 5 = Muy de acuerdo.

| # | Afirmación | 1 | 2 | 3 | 4 | 5 |
|---|---|---|---|---|---|---|
| E1 | El sistema es fácil de usar sin capacitación extensa. | | | | | |
| E2 | Registrar una visita en la app es más rápido que el método actual (cuaderno, chat o Excel). | | | | | |
| E3 | Entiendo claramente qué visitas ya se enviaron y cuáles siguen en el teléfono. | | | | | |
| E4 | Confío en que no perderé información si me quedo sin señal. | | | | | |
| E5 | Los mensajes de error me dicen qué corregir. | | | | | |
| E6 | Los indicadores me ayudan a tomar decisiones comerciales. *(Administrador y Coordinación)* | | | | | |
| E7 | Usaría el sistema en mi trabajo diario. | | | | | |

**Preguntas abiertas:**

1. ¿Qué fue lo más útil?
2. ¿Qué le resultó confuso o difícil?
3. ¿Qué le falta al sistema para usarlo a diario?

## 4. Acta de aceptación

| Participante | Cargo | Escenarios aprobados | Promedio encuesta | ¿Acepta? (Sí / Con observaciones / No) | Firma |
|---|---|---|---|---|---|
| | | / | | | |
| | | / | | | |
| | | / | | | |
| | | / | | | |

**Observaciones a corregir:**

| # | Observación | Escenario | Prioridad | Responsable | Estado |
|---|---|---|---|---|---|
| 1 | | | | | |

Fecha: ____ / ____ / 2026  Lugar: ______________________
