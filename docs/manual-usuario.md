# Manual de usuario — CRM Culturizarte

Este manual explica el uso del CRM a cada perfil de la editorial:

| Perfil | Dónde trabaja | Qué hace |
|---|---|---|
| **Administrador** (Coordinación de Ventas) | Portal web | Directorio de colegios y contactos, catálogo de textos, asignación de muestras, agenda de citas, auditoría de visitas e indicadores. |
| **Gerente** (Gerencia Comercial) | Portal web | Panel de indicadores y auditoría de visitas (solo consulta). |
| **Asesor comercial** | App móvil (y portal web) | Agenda, registro de visitas y entrega de muestras, aunque no tenga internet. |

Las cuentas las crea el Administrador desde el menú **Administración → Usuarios**; no hay registro público. Un usuario sin perfil asignado no puede entrar.

---

## 1. Portal web

### 1.1 Iniciar sesión

1. Abrir la dirección del portal en el navegador.
2. Escribir el **correo** y la **contraseña** y pulsar **Ingresar al Portal CRM**.
3. Para salir, usar el botón de cierre de sesión de la barra superior.

Si se olvidó la contraseña, usar **¿Olvidaste tu contraseña?** en la pantalla de acceso.

### 1.2 Dashboard

- **Administrador y Gerente** ven el *dashboard de decisión*:
  - Citas planificadas, visitas concretadas, porcentaje de cumplimiento, citas vencidas y pendientes.
  - Gráfico de planificadas frente a concretadas de los últimos meses.
  - Tabla de cumplimiento por asesor (primero los de menor cumplimiento).
  - Últimas visitas realizadas.
- **Asesor**: ve su agenda de citas y sus últimas visitas.

### 1.3 Instituciones (Administrador)

Menú **Directorio B2B → Instituciones**.

- **Nueva institución:** llenar todos los campos:
  - Nombre.
  - Código AMIE: único; solo letras mayúsculas y números.
  - Tipo.
  - Provincia y ciudad: se eligen de la lista oficial de las 24 provincias y 223 cantones.
  - Dirección.
  - Teléfono: 9 o 10 dígitos.
  - Correo de contacto.
- **Editar:** desde el listado. Si una institución con contactos se marca como **inactiva**, el sistema muestra una alerta con los contactos afectados.
- **Eliminar:** solo se puede si la institución no tiene visitas registradas; así se conserva el historial.

### 1.4 Contactos (Administrador)

Menú **Directorio B2B → Contactos**. Un contacto es la persona del colegio a la que visita el asesor (por ejemplo, un docente).

- **Nuevo contacto:**
  - Elegir la institución (solo aparecen las activas) e ingresar nombres, apellidos, área o asignatura, teléfono y correo.
  - La **cédula es opcional**. Si se ingresa, se valida como cédula ecuatoriana y solo acepta números.
  - En **Primera cita**, elegir el asesor que visitará al contacto y la fecha y hora. Al guardar, la cita aparece en la agenda de ese asesor.
- **Filtrar:** el listado se puede filtrar por institución.

### 1.5 Catálogo de textos e inventario de muestras (Administrador)

- **Catálogo de textos:**
  - Alta y edición de los textos de la editorial: código, título, serie, área, nivel y stock de bodega.
  - **Foto de la portada:** al crear o editar un texto, pulsar **Seleccionar archivo** y elegir la foto (JPG, PNG o WebP, hasta 5 MB). Se reduce sola para que cargue rápido. Para borrarla, marcar **Quitar la foto actual**.
  - Las cantidades reales se cargan desde el kardex; ver el [manual técnico](manual-tecnico.md#inventario-real-kardex).
- **Inventario de muestras → Asignar:**
  - Elegir el asesor, el texto y la cantidad. Se descuenta de bodega y se suma al inventario del asesor.
  - No se puede asignar más de lo que hay en bodega.
- El asesor ve solo **Mi inventario**.
- **Galería de libros:** enlace **Ver galería** en *Catálogo de textos*. Muestra las portadas de los textos activos, con búsqueda por título, área o grado y filtro por serie. Cada libro tiene **Agregar foto** o **Cambiar foto**. Al pulsar una portada (aquí o en la tabla del catálogo) se abre en grande.

### 1.6 Agenda y visitas

Menú **Auditoría de visitas** (Administrador y Gerente) o **Mis visitas** (Asesor).

- **Filtros:** estado (Programada, Realizada, Cancelada o Vencida), asesor y fechas. Las citas programadas aparecen primero.
- **Estados de una visita:**
  - **Programada:** cita agendada a futuro.
  - **Vencida:** cita programada cuya fecha ya pasó sin registrarse; se muestra en rojo.
  - **Realizada:** la visita ocurrió y se registró lo conversado.
  - **Cancelada:** cita anulada, siempre con un motivo.
- **Agendar cita** (Administrador y Asesor): elegir colegio, contacto y fecha futura. El administrador además elige el asesor.
- **Registrar visita desde una cita:** abrir la cita y pulsar **Registrar visita**. El colegio y el contacto ya vienen llenos y la fecha es la hora actual.
  - Completar nivel de interés, estado de adopción, acuerdos, observaciones y muestras entregadas. Todos los campos son obligatorios.
- **Muestras:** solo físicas. Solo se pueden entregar textos del área del contacto y con stock en el inventario del asesor.
- **Cancelar cita:** desde el detalle de la cita, indicando el motivo.

### 1.7 Usuarios (Administrador)

Menú **Administración → Usuarios**.

- **Nueva cuenta:** nombre completo, correo, rol (Administrador, Gerente o Asesor) y contraseña, escrita dos veces. La contraseña debe tener al menos 8 caracteres, con letras y números. La persona puede ingresar de inmediato al portal y a la app con ese correo y esa contraseña.
- **Editar:** cambiar el nombre, el correo, el rol o la contraseña. Si la contraseña se deja vacía, se conserva la actual. Al cambiar el correo o la contraseña, se cierra la sesión de esa persona en la app.
- **Eliminar:** solo se pueden eliminar cuentas sin visitas, citas ni muestras registradas, para no perder el historial. Para quitarle el acceso a alguien con historial, cámbiale la contraseña.
- Un administrador no puede quitarse su propio rol ni eliminar su propia cuenta.

### 1.8 Indicadores (Administrador y Gerente)

Menú **Gestión comercial → Indicadores (BI)**.

- **Filtros:** fechas, provincia, asesor y serie.
- **Indicadores:**
  - Visitas realizadas.
  - Tasa de adopción.
  - **Churn rate:** colegios que adoptaron y luego desertaron.
  - Muestras por serie.
  - Comparativa anual.
- **Exportar:**
  - **PDF**, desde la vista de impresión.
  - **CSV** de visitas, estado por colegio y muestras. Se abre en Excel o se importa en Power BI con *Obtener datos → Texto/CSV*; el separador es `;`.

---

## 2. App móvil del asesor

### 2.1 Iniciar sesión

Abrir **CRM Culturizarte**, escribir el correo y la contraseña y pulsar **Ingresar al Portal CRM**. La sesión dura 8 horas; después la app pide ingresar de nuevo.

### 2.2 Inicio

- **Online / Sin conexión:** indicador en la parte superior.
- **Citas para hoy**, con el botón **Ver mi agenda**.
- **Visitas pendientes de sincronizar:** cuántas visitas están guardadas solo en el teléfono, con el botón **Sincronizar ahora**. Este bloque aparece cuando hay pendientes o no hay conexión.
- Accesos a **Programar cita** y **Registrar visita sin cita**.

### 2.3 Agenda

- Lista las citas programadas; las vencidas se marcan en rojo.
- Al tocar una cita hay dos opciones:
  - **Registrar la visita:** abre el formulario con el colegio y el contacto de la cita.
  - **Cancelar la cita:** pide el motivo.

### 2.4 Programar cita

Elegir colegio, contacto, fecha (desde hoy) y hora (futura) y pulsar **Agendar cita**.

### 2.5 Registrar visita

1. Elegir colegio y contacto. Si viene de una cita, ya están elegidos.
2. La fecha y hora son la actual y no se pueden cambiar.
3. Completar nivel de interés, estado de adopción, acuerdos y observaciones.
4. **Muestras:** añadir los textos entregados y la cantidad. Solo aparecen los textos del área del contacto.
5. Pulsar **Registrar visita**. Si falta algún campo, la app avisa y no guarda.

### 2.6 Trabajo sin conexión

- Sin internet, la visita **se guarda en el teléfono** y aparece en **Visitas** con la marca amarilla **"Guardada en el teléfono · pendiente de sincronizar"**.
- Al volver la conexión, la app envía las visitas pendientes automáticamente; también se puede pulsar **Sincronizar ahora**.
  - Si una visita se envía dos veces (por ejemplo, porque la señal se cortó a mitad del envío), el servidor la guarda **una sola vez** y no descuenta dos veces el stock.
- Si el servidor rechaza una visita (por ejemplo, porque ya no hay stock), aparece en rojo **"Rechazada"** con el motivo. Al tocarla se puede **Descartar** para registrarla de nuevo con los datos corregidos.
- Las visitas sin conexión deben sincronizarse dentro de los **7 días** siguientes.
- **No desinstale la app ni borre sus datos** mientras haya visitas pendientes: se perderían.

### 2.7 Visitas e inventario

- **Visitas:** historial de visitas del asesor, con las pendientes y rechazadas primero.
- **Inventario:** textos con la foto de su portada y las cantidades de muestras disponibles. Se actualiza al sincronizar.

---

## 3. Preguntas frecuentes

| Problema | Solución |
|---|---|
| "Tu usuario no tiene un rol asignado en el CRM." | Pedir al administrador que asigne el perfil. |
| La app pide ingresar de nuevo | La sesión expiró (8 horas). Volver a ingresar; las visitas pendientes se conservan. |
| No aparece un texto al registrar muestras | No es del área del contacto o no hay stock en *Mi inventario*. |
| No aparece un colegio | Está inactivo o no tiene contactos registrados. |
| "Page Expired" en el portal | El formulario quedó abierto mucho tiempo. Recargar la página (F5) y repetir. |
