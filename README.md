# Consultorio

Sistema para un consultorio médico: agenda, expedientes, consultas, recetas y cobros.

**Stack:** Laravel 12 (API + Sanctum) · Vue 3 · Vuetify 3 · Pinia · Chart.js · SQL Server

## Funcionalidades

| Módulo | Qué hace |
|---|---|
| **Hoy** | Citas del día con su flujo (programada → llegó → en consulta → atendida), sala de espera, cobrado hoy y en el mes, saldos por cobrar, revisiones pendientes de agendar, próximas citas y cumpleaños |
| **Agenda** | Vista semanal y diaria. Muestra el horario de atención, la hora actual y las citas por estado. Clic en un espacio vacío para agendar. **Arrastra** una cita (programada o confirmada) para cambiarla de hora o de día y jala su borde inferior para cambiar la duración: vista previa (en rojo si choca), **Deshacer** y **Avisar por WhatsApp** al paciente |
| **Lista de espera** | Pacientes que piden "si se libera algo, avísenme": fechas, días de la semana, mañana/tarde, servicio y médico. Al **cancelar una cita** el sistema sugiere a quién le sirve el horario (por orden de llegada) para ofrecérselo por WhatsApp, agendarlo o **adelantar** la cita que ya tenía. Los horarios liberados (también los que cancela el paciente en línea) aparecen en "Hoy" |
| **Citas** | Horarios disponibles según horario, bloqueos y citas existentes. Avisa si se enciman o caen fuera de horario (se puede forzar un sobrecupo). Recordatorio por WhatsApp |
| **Pacientes** | Búsqueda sin acentos, expediente con datos generales y antecedentes clínicos, historial de consultas, signos vitales (último valor con cambio y clasificación, gráficas con franja de rango normal y peso saludable según la talla, tabla), citas y pagos. Se archivan, no se borran |
| **Consulta** | Motivo, padecimiento actual, signos vitales (IMC y alertas automáticas), exploración, diagnóstico, plan y receta. Avisa si un medicamento choca con las alergias del paciente |
| **Varios médicos** | Turnos por médico (pestaña por médico y resumen visual), bloqueos de un médico o de todo el consultorio, citas asignadas a un médico (o al primero libre), citas simultáneas con médicos distintos, agenda con color y filtro por médico, "Mis citas" en Hoy, ingresos por médico. El expediente es compartido |
| **Agenda en línea** | Página pública `/agendar` para que el paciente reserve desde su celular: servicio, día y hora libres, sus datos y listo. La cita se **confirma sola**, llega marcada "En línea" con aviso en "Hoy", y el paciente recibe un enlace `/cita/{token}` para cambiarla o cancelarla. Reglas configurables (anticipación, días adelante, límite para cambios, citas por paciente) y servicios elegibles |
| **Estudios** | Laboratorios, radiografías, ultrasonidos, ECG, reportes y fotos clínicas en el expediente. Arrastrar y soltar, varios a la vez, foto desde el celular, tipo sugerido por el nombre del archivo, miniaturas, visor de PDF e imágenes, interpretación por estudio y vínculo con la consulta |
| **Receta** | Media carta o carta, con nombre y cédula del médico, signos vitales, alergias, Rp., indicaciones y próxima cita. Se imprime o se envía en **PDF por WhatsApp o correo** (con o sin diagnóstico) |
| **Cobros** | Por periodo y forma de pago; liga el pago a la cita para saber qué falta por cobrar. **Recibo** con folio y cantidad con letra: ver, imprimir, descargar o enviar por WhatsApp o correo (se ofrece al registrar el cobro) |
| **Configuración** | Servicios (precio y duración), horario semanal con turnos, días sin atención, usuarios y datos del consultorio |

### Roles
- **Varios médicos:** cada médico es un usuario con rol *Médico*, su color y su cédula. Asígnale turnos en *Horario*. Todos los médicos ven el expediente completo del paciente; cada consulta y receta queda a nombre de quien atendió.
- **Médico:** todo, incluidos expedientes clínicos, consultas, recetas y configuración.
- **Recepción:** agenda, pacientes (sin antecedentes clínicos) y cobros. La API también lo restringe, no solo el menú.

## Instalación

Requisitos: PHP 8.2+ con `sqlsrv`/`pdo_sqlsrv`, Composer, Node 20+, SQL Server.

```bash
composer install
npm install
php artisan key:generate          # si .env es nuevo
```

Crea la base `consultorio` en SQL Server y en `.env`:

```env
DB_CONNECTION=sqlsrv
DB_HOST=localhost
DB_PORT=1433
DB_DATABASE=consultorio
DB_USERNAME=          # vacío = autenticación de Windows
DB_PASSWORD=
DB_TRUST_SERVER_CERTIFICATE=true
APP_TIMEZONE=America/Mexico_City
```

```bash
php artisan migrate --seed
npm run build
php artisan serve --port=8020
```

Abre http://127.0.0.1:8020

| Usuario | Correo | Contraseña |
|---|---|---|
| Médico | medico@consultorio.test | consultorio123 |
| Recepción | recepcion@consultorio.test | consultorio123 |

**Cambia los nombres, correos y contraseñas** en *Mi perfil* y *Usuarios* antes de usarlo con pacientes reales, y registra tu cédula profesional (sale en la receta).

## Notas

- **Datos sensibles.** Los expedientes son datos personales sensibles de salud: usa contraseñas seguras, ten tu aviso de privacidad y respalda la base de datos con frecuencia.
- **Agenda en línea.** Para que los pacientes la usen desde su casa, el sistema debe estar publicado en internet (hosting con dominio y **HTTPS**); en `127.0.0.1` solo funciona en esta computadora. La página pública solo expone horarios libres, nunca datos de otros pacientes. Protecciones: límite de 5 reservas por minuto y 30 al día por IP, bloqueo en la base para que dos personas no tomen el mismo horario, máximo de citas por paciente y un campo trampa contra bots. Si el teléfono y el nombre coinciden con un paciente se usa su expediente; si solo coincide el teléfono (p. ej. un familiar) se crea uno nuevo.
- **Estudios.** Se guardan en `storage/app/private/patients/{id}/` con nombre aleatorio; no hay URL pública: solo se descargan por la API con sesión de médico. Máximo 30 MB por archivo (PDF, imágenes, HEIC, Word, Excel, DICOM). Los DICOM y HEIC se descargan, no se previsualizan.
- **Receta y recibo por WhatsApp.** WhatsApp no permite adjuntar archivos desde un enlace, así que se manda un **enlace firmado que vence en 7 días** (`/api/public/documents/...`); si alguien lo altera, deja de funcionar. Para que el paciente lo abra desde su celular el sistema debe estar en internet. En el celular también está "Compartir archivo", que manda el PDF directo.
- **Correo.** Con `MAIL_MAILER=log` (desarrollo) los correos no salen: se escriben en `storage/logs/laravel.log` y la pantalla lo avisa. Para enviarlos de verdad configura SMTP en `.env`, por ejemplo con Gmail (requiere "contraseña de aplicación"):
  ```env
  MAIL_MAILER=smtp
  MAIL_HOST=smtp.gmail.com
  MAIL_PORT=587
  MAIL_USERNAME=tu-correo@gmail.com
  MAIL_PASSWORD=contraseña-de-aplicacion
  MAIL_FROM_ADDRESS=tu-correo@gmail.com
  ```
  Las respuestas del paciente llegan al correo configurado en *Configuración*.
- **PDF.** Se generan con dompdf (`barryvdh/laravel-dompdf`); las plantillas están en `resources/views/pdf/`.
- **Respaldos.** Respalda **la base de datos y la carpeta `storage/app/private`**: sin esa carpeta se pierden los estudios.
- **Expedientes.** Los pacientes se archivan (soft delete) porque la NOM-004-SSA3 pide conservar el expediente al menos 5 años.
- **SQL Server.** Solo las partidas de receta borran en cascada; el resto de llaves foráneas son `NO ACTION` (SQL Server no permite varias rutas de cascada).
- **Búsquedas.** Usan `COLLATE Latin1_General_CI_AI` para que "lopez" encuentre "López".
- **Fechas y horas.** Se guardan en hora local (`APP_TIMEZONE`).
