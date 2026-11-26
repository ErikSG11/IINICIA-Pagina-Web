# Ecosistema Digital Universitario IINICIA (Web & Android)

Bienvenido a la documentación integral del sistema **IINICIA**, una plataforma de aprendizaje y gestión escolar de última generación que unifica la potencia de **Moodle Core**, una **API RESTful de alto rendimiento** y una **Aplicación Móvil Android Nativa**.

---

## 📚 Índice de Documentación Oficial

Para una lectura profunda y detallada del proyecto, consulta los siguientes manuales organizados por nivel de abstracción:

1. 📖 **[01. Programación Literaria del Sistema IINICIA](docs/01_PROGRAMACION_LITERARIA_SISTEMA_IINICIA.md)**  
   *La narrativa completa del sistema explicada para seres humanos.* Describe la filosofía de diseño, la metáfora de la universidad digital, el ciclo de vida de los datos y cómo viaja una tarea y un examen paso a paso sin tecnicismos innecesarios.

2. ⚙️ **[02. Arquitectura Técnica y Especificación de la API REST](docs/02_ARQUITECTURA_TECNICA_Y_API_REST.md)**  
   *La referencia de ingeniería.* Diagramas de arquitectura, tablas de base de datos (`mdl_iinicia_*`), endpoints HTTP, autenticación con Bearer Tokens HMAC-SHA256, resolución dinámica de hosts para redes Wi-Fi y suite de pruebas automatizadas.

3. 👥 **[03. Guía de Roles y Casos de Uso](docs/03_GUIA_DE_ROLES_Y_CASOS_DE_USO.md)**  
   *Manual paso a paso para usuarios.* Cómo opera el Aspirante, el Alumno, el Maestro y el Administrador en la Web y en la App Móvil.

4. 🛡️ **[Reporte de Auditoría de Seguridad](file:///C:/Users/erigo/.gemini/antigravity/brain/d052878f-ca98-4dec-91b4-2b97d03beb14/reporte_vulnerabilidades_iinicia.md)**  
   *Evaluación de ciberseguridad.* Postura de seguridad (84/100, Grado B+), análisis de inyecciones SQL/XSS, control de acceso RBAC, 2FA TOTP y vectores de prueba.

---

## 🚀 Cuentas de Acceso Rápido para Demostración

| Rol | Usuario / Correo | Contraseña | Nombre |
| :--- | :--- | :--- | :--- |
| 🛡️ **Administrador** | `admin` o `admin@iinicia.org` | `admin123` | Administrador General |
| 👔 **Coordinador** | `coordinador` o `coordinador@iinicia.org` | `coordinador123` | Ing. Laura Morales |
| 👨‍🏫 **Docente** | `profesor` o `profesor@iinicia.org` | `profesor123` | Dr. Roberto Méndez |
| 🎓 **Estudiante** | `estudiante` o `estudiante@iinicia.org` | `12345678` | Erik Sánchez Mendoza |

---

## 🌐 Conexión en Red LAN (Android y Web)

* **URL Web en la PC:** `http://localhost:8080`
* **URL Base de la API REST para Android:** `http://192.168.82.230:8080/api/`
* **Streaming de Imágenes de Cursos:** `http://192.168.82.230:8080/api/image.php?courseid={id}`
