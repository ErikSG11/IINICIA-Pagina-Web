# Guía de Roles, Flujos de Trabajo y Casos de Uso del Sistema IINICIA
**Propósito:** Describir con lenguaje claro y visual las acciones que cada tipo de usuario puede realizar dentro del sistema, tanto en la plataforma Web como en la Aplicación Móvil Android.

---

## 1. El Aspirante (Nuevo Ingreso)

### Objetivo
Permitir que cualquier estudiante o docente solicite una cuenta institucional adjuntando comprobante de identidad oficial.

### Flujo de Uso
```
[ Pantalla de Login ] 
       |
       +--> Clic en "Crear Cuenta"
       |
       +--> Llenar formulario:
       |     * Nombre Completo
       |     * Correo Electrónico
       |     * Contraseña (mínimo 6 caracteres)
       |     * Tipo de Registro (Aspirante / Maestro / Coordinador)
       |     * Adjuntar Documento (Foto o PDF de INE / Credencial)
       |
       +--> Clic en "Enviar Solicitud de Registro"
       |
       v
[ Estado de Espera ]
"Tu cuenta aún está en proceso de validación por el Administrador."
```

---

## 2. El Estudiante / Alumno (Erik Sánchez)

### Objetivo
Llevar el control de sus materias, no perder entregas de tareas, resolver exámenes en línea y consultar sus calificaciones y estadísticas de aprendizaje.

### Pantalla Principal (Dashboard del Alumno)
Al iniciar sesión, el alumno ve:
1. **Banner de Bienvenida:** Con su nombre y saludo personalizado.
2. **Tarjetas de Mis Cursos:**
   - Solo aparecen las materias donde está formalmente matriculado (ej. *Seguridad Informática*, *Bases de Datos Distribuidas*).
   - Cada tarjeta muestra la portada oficial, el nombre del profesor y las métricas de tareas pendientes.
3. **Tarjeta de Agenda y Próximos Vencimientos:**
   - Muestra las 3 tareas más urgentes que vencen en los próximos días.
4. **Botón "Ver Todo mi Calendario":**
   - Abre una ventana emergente (*Modal*) con la lista completa de todas las tareas del semestre, permitiendo filtrar por *"Pendientes"*, *"Entregadas"* o *"Calificadas"*.
5. **Botón "Mi Progreso Académico" (Analíticas):**
   - Abre un panel con un velocímetro circular (Gauge Donut) que muestra su porcentaje de cumplimiento global (ej. 85%), tarjetas de tareas entregadas vs pendientes y un gráfico comparativo de avance materia por materia.

### Cómo Entrega una Tarea
1. Entra al aula de la materia.
2. Hace clic en la pestaña **"Tareas"**.
3. Selecciona la tarea asignada por el profesor.
4. Escribe su texto explicativo o presiona *"Adjuntar Archivo"* para subir su documento.
5. Presiona *"Entregar Tarea"*. La tarea pasa inmediatamente al estado de *"Entregado"* en espera de calificación.

### Cómo Presenta un Examen
1. En el aula, entra a la pestaña **"Exámenes"**.
2. Presiona *"Comenzar Examen"*.
3. Contesta los reactivos de opción múltiple marcando las casillas circulares.
4. Si hay preguntas abiertas, redacta su respuesta en el cuadro de texto.
5. Al hacer clic en *"Finalizar Examen"*, el sistema calcula de inmediato el puntaje de la parte de opción múltiple y le notifica que sus respuestas han quedado registradas de forma segura.

---

## 3. El Docente / Maestro (Dr. Roberto Méndez)

### Objetivo
Gestionar sus clases asignadas, publicar actividades, diseñar exámenes y calificar a sus alumnos con retroalimentación personalizada.

### Pantalla Principal (Dashboard Docente)
1. **4 Indicadores Superiores (KPIs):**
   - Materias Asignadas (ej. 3 materias activas).
   - Alumnos Inscritos en todos sus grupos.
   - Exámenes Creados.
   - Tareas Publicadas.
2. **Catálogo de Mis Clases:** Tarjetas directas para ingresar a administrar cada aula virtual.
3. **Accesos Directos:** Botones rápidos para *"Crear Examen"*, *"Asignar Nueva Tarea"* y *"Libro de Calificaciones"*.

### Cómo Asigna una Nueva Tarea
1. En la pantalla principal o dentro de su materia, hace clic en **"Asignar Nueva Tarea"**.
2. Llena los campos:
   - **Título de la Tarea:** Ej. *"Parcial 3: Ensayo de Arquitectura de Software"*.
   - **Instrucciones:** Criterios de evaluación y temas a cubrir.
   - **Fecha y Hora de Cierre:** Calendario interactivo.
   - **Puntos Máximos:** Ponderación (ej. 100 pts).
   - **Adjunto:** Opcionalmente sube una rúbrica en PDF.
3. Hace clic en *"Crear y Asignar Tarea"*. En ese instante, todos los alumnos del curso reciben la asignación en sus teléfonos y computadoras.

### Cómo Diseña un Examen
1. Hace clic en **"Crear Examen / Evaluación"**.
2. Escribe el título, instrucciones y fecha límite.
3. Diseña las preguntas de forma dinámica:
   - Presiona **"+ Opción Múltiple"**: Escribe la pregunta, agrega 3 o 4 opciones de respuesta y marca con el círculo azul cuál es la correcta para que el sistema la califique solo. Asigna el puntaje a ese reactivo (ej. 50 pts).
   - Presiona **"+ Pregunta Abierta"**: Escribe la pregunta reflexiva para calificarla manualmente después.
4. Presiona *"Publicar Examen"*.

### Cómo Califica a los Alumnos
1. Dentro del aula, abre la pestaña de la tarea o examen.
2. Ve la lista de alumnos que ya enviaron su trabajo.
3. Descarga el archivo entregado o lee el texto.
4. Asigna la nota numérica y escribe una retroalimentación. Al guardar, el alumno recibe su nota en tiempo real.

---

## 4. El Administrador General (Control Escolar / Dirección)

### Objetivo
Garantizar la integridad de la institución, gestionar materias, plantilla docente y validar las solicitudes de registro de nuevos usuarios.

### Pantalla Principal (Command Center)
1. **Banner con Estado en Vivo:** Indicador de sistema operativo al 100%.
2. **Métricas Clave:**
   - Total de Materias Activas en el campus.
   - Alumnos Registrados.
   - Plantilla Docente Activa.
   - Solicitudes Nuevas en Bandeja de Espera.
3. **Mesa de Validación de Solicitudes (Aspirantes):**
   - Tarjeta destacada con alerta naranja si hay aspirantes esperando.
   - Al hacer clic en *"Revisar Solicitudes"*, el administrador ve el nombre, correo, fecha y el botón para ver la **foto o PDF de la identificación oficial (INE)**.
   - Con un solo clic en *"Aprobar"*, el sistema convierte al aspirante en un Alumno con acceso completo a la plataforma. Si el documento es falso o ilegible, pulsa *"Rechazar"*.
4. **Gestión de Materias:**
   - Catálogo general donde puede crear nuevas materias, asignar qué profesor es el titular y cambiar portadas o descripciones.
