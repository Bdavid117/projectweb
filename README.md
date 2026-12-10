# Trayectoria Estudiantil

Sistema de seguimiento de trayectorias estudiantiles para un área de coordinación académica. Construido con **Laravel 10** (PHP 8.2 o superior) y **Tailwind CSS v4**, con el sistema de diseño «El hilo» (tema claro y oscuro, tablet y móvil) diseñado en Pencil.

> **Estado actual del proyecto (29/11/2026):** los 40 requisitos funcionales del documento de análisis (RF-01 a RF-40) están implementados y los no funcionales (RNF-01 a RNF-20) cubiertos, salvo dos verificaciones manuales que ninguna prueba automática reemplaza: RNF-17 (instalar siguiendo solo este README en otro equipo) y RNF-18 (probar el flujo principal en Chrome, Firefox, Edge y Safari). Ver la [cobertura de requisitos](#cobertura-de-requisitos). Todas las pantallas leen de PostgreSQL (26 tablas, modelos y seeders) con login real, recuperación de contraseña y 3 roles (estudiante, profesor y coordinación; el profesor también ejerce de tutor desde el grupo «Tutoría» de su menú). Coordinación administra usuarios y roles, catálogos, cargas masivas desde Excel, sincronizaciones con la API institucional y la bitácora de cambios. Pruebas: **888 en verde** (PHPUnit), Pint sin errores y una auditoría de accesibilidad con axe (WCAG 2.1 A/AA, tema claro y oscuro) en Playwright. **Decisiones que conviene conocer:** (1) la API institucional se consume con un contrato configurable (ver [Configuración](#configuración)) porque el sistema real no está definido; (2) las notificaciones de la campana son una bandeja de trabajo pendiente derivada del estado, así que no tienen «leído/no leído»; (3) Laravel 10 ya no recibe parches de seguridad: ver [Seguridad de las dependencias](#seguridad-de-las-dependencias). El detalle está en las [issues](https://github.com/Bdavid117/projectweb/issues).

## Índice

- [Vista previa](#vista-previa)
- [Pantallas](#pantallas)
- [Cobertura de requisitos](#cobertura-de-requisitos)
- [Stack técnico](#stack-técnico)
- [Requisitos](#requisitos)
- [Instalación](#instalación)
- [Configuración](#configuración)
- [Comandos](#comandos)
- [Arquitectura](#arquitectura)
- [Seguridad de las dependencias](#seguridad-de-las-dependencias)
- [Convención de commits](#convención-de-commits)
- [Documentación adicional](#documentación-adicional)

## Vista previa

Capturas de la aplicación real con **datos de demostración inventados** (nombres y documentos ficticios), en tema claro y oscuro: GitHub muestra a cada lector la versión de su propio tema.

### Coordinación y profesores: dónde está cada cohorte

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/capturas/panel-coordinacion-oscuro.png">
  <img alt="Panel de Coordinación: una frase con las cifras del periodo («109 estudiantes activos, 6 con situaciones por atender»), el mapa de cohortes con un punto por estudiante según su avance del plan y la raya del avance típico de cada cohorte, filtros por tipo de estudiante (entre ellos «Por debajo de su cohorte») y la lista «Piden atención»." src="docs/capturas/panel-coordinacion.png">
</picture>

Cada punto es un estudiante, ubicado por el avance de su plan y agrupado por año de ingreso; el anillo rojo marca una alerta abierta, el punto hueco «sin tutoría reciente» y la diana quien llegó a la cima este periodo. La raya punteada de cada fila es lo **típico de esa cohorte** (la mediana de quienes siguen activos): la aplicación no supone cuántos semestres dura el plan —10 es lo recomendado, pero muchos tardan bastantes más—, así que cada cohorte se compara consigo misma y «Por debajo de su cohorte» señala solo a quien va 15 puntos o más por debajo de lo típico (sin referencia, con menos de 5 activos, no hay raya ni señal). **«Reproducir los periodos»** muestra cómo avanzó el programa, periodo por periodo (el deslizador también se maneja con el teclado y, con «reducir movimiento», no hay reproducción automática). Mientras se ve un periodo pasado no se dibujan las marcas que solo valen para hoy.

<img alt="Animación del mapa de cohortes: los puntos se desplazan desde 2020-1 hasta el periodo de hoy mientras el deslizador avanza y la frase indica el avance medio de cada periodo." src="docs/capturas/recorrido-periodos.gif" width="600">

### Estudiantes: «Mi panel» y la montaña del recorrido

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/capturas/panel-estudiante-oscuro.png">
  <img alt="Mi panel del estudiante: una frase con su avance del plan, su PAPA y su matrícula; una montaña con el sol saliendo entre las nubes, el sendero recorrido, dos campamentos (práctica y trabajo de grado), banderines de logros y la figura a su altura actual; el hilo de su trayectoria y la lista «Lo que sigue»." src="docs/capturas/panel-estudiante.png">
</picture>

El avance del plan es una montaña que se sube periodo por periodo, cada uno a su ritmo (a pulso, firme, rápido, gran salto, sin avance o retroceso). Ese ritmo se mide contra el **propio paso habitual de la persona** y no contra un número de semestres: hay quien completa el plan en diez periodos y quien tarda bastantes más, y ninguno va «atrasado» por eso. El cielo se aclara y se entibia con el avance y el sol sube con la figura, hasta llegar a la cima a plena luz. La práctica y el trabajo de grado son campamentos a la altura en que se empezaron; los logros (primer cuarto, mitad y tres cuartos del plan, PAPA al alza, constancia, primera experiencia validada) son banderines junto al sendero, con la forma de su corriente (círculo azul, rombo ámbar), y al llegar al 100 % la figura celebra con birrete y diploma. «Lo que sigue» resume lo que tiene por delante (trámites abiertos, fin de la práctica, trabajo de grado, lo que espera validación y cuánto del plan le falta), sin calendarios ni estimaciones de cuándo terminaría. Sin JavaScript, con «reducir movimiento» o impresa, se ve ya el estado final.

<img alt="Animación de la montaña: el sol sale entre las nubes y sube mientras la figura asciende por el sendero en zigzag, la niebla se despeja detrás de ella y se van destapando los campamentos de la práctica y del trabajo de grado y los banderines de logros." src="docs/capturas/montana.gif" width="560">

## Pantallas

| Pantalla | Ruta | Roles |
|---|---|---|
| Login | `GET/POST /login` | todos |
| Panel del programa | `GET /panel` | profesor, coordinación (el estudiante tiene su propio panel) |
| Listado de estudiantes | `GET /estudiantes` | coordinación (todos); profesor (solo quienes aceptaron su solicitud de tutoría) |
| Ficha del estudiante | `GET /estudiantes/{id}` | ídem |
| Solicitudes (listado) | `GET /solicitudes` | todos (el estudiante ve las suyas y el profesor las de sus tutorados) |
| Nueva solicitud | `GET /solicitudes/nueva`, `POST /solicitudes` | estudiante, coordinación |
| Detalle y decisión | `GET /solicitudes/{id}`, `POST …/revision`, `POST …/decision` | ver: todos; decidir: coordinación |
| Mis asesorías | `GET /mis-asesorias` | profesor (grupo «Tutoría» del menú) |
| Solicitar tutoría | `GET/POST /tutoria/solicitudes`, `DELETE /tutoria/solicitudes/{id}` | profesor |
| Mi tutor | `GET /mi-tutor`, `POST …/solicitudes/{id}/aceptar`, `POST …/rechazar`, `DELETE …/vinculo` | estudiante |
| Registrar / editar tutoría | `GET /estudiantes/{id}/tutorias/crear`, `GET /tutorias/{id}/editar` | profesor con vínculo vigente, coordinación |
| Indicadores del programa | `GET /indicadores` | coordinación |
| Experiencias formativas | `GET /experiencias` y formularios | estudiante registra; coordinación valida; el profesor lee las de sus tutorados |
| Mi perfil (datos personales y perfil de ingreso), Mi historia académica, Mi trabajo de grado, Mi práctica | `GET /perfil`, `PUT /perfil/ingreso`, `/historia-academica`, `/trabajo-de-grado`, `/practica` | estudiante |
| Recuperar contraseña | `GET/POST /olvide-mi-contrasena`, `GET /restablecer-contrasena/{token}`, `POST /restablecer-contrasena` | sin sesión |
| Perfil de ingreso de un estudiante | `GET/PUT /estudiantes/{id}/perfil-ingreso` | coordinación |
| Perfil psicosocial y de salud | `GET/PUT /estudiantes/{id}/perfil-salud` | solo coordinación; cada lectura queda auditada |
| Usuarios y roles | `GET /admin/usuarios`, `…/crear`, `…/{id}/editar` | coordinación |
| Cargas desde Excel (estudiantes y Saber Pro) | `GET/POST /admin/cargas`, `GET /admin/cargas/{id}`, `GET /admin/cargas/plantilla/{tipo}` | coordinación |
| Sincronizaciones con la API institucional | `GET/POST /admin/sincronizaciones`, `POST …/{id}/reintentar` | coordinación |
| Catálogos (periodos, tipos de solicitud y de experiencia, colegios, empresas) | `GET /admin/catalogos`, `…/{catalogo}/crear`, `…/{catalogo}/{id}/editar` | coordinación |
| Bitácora de cambios (con el historial de un registro) | `GET /admin/bitacora?tipo=…&registro=…` | coordinación |

## Cobertura de requisitos

Prioridad MoSCoW del documento de análisis: **M** imprescindible, **S** deseable, **C** opcional. Todos están implementados.

| Requisitos | Dónde |
|---|---|
| RF-01 a RF-03 (M) acceso, roles y 403 | `LoginController`, `EnsureRole`, `EnsureUserIsActive` (una cuenta desactivada pierde la sesión en su siguiente petición), políticas en `App\Policies` |
| RF-02 (M) asignar y cambiar el rol | `/admin/usuarios` (`UserAdminController`): alta, cambio de rol y activar o desactivar; nadie se cambia a sí mismo el rol ni se desactiva |
| RF-04 (S) recuperar contraseña | `/olvide-mi-contrasena`: enlace de un solo uso que caduca a los 60 minutos, respuesta genérica, límite de intentos y bitácora |
| RF-05 (M) y RF-12 (S) cargas desde Excel | `/admin/cargas`: reporta filas insertadas, actualizadas y rechazadas con el motivo de cada rechazo; plantillas descargables |
| RF-06, RF-07, RF-08 (M) datos propios, listado y ficha | `/perfil`, `/estudiantes`, `/estudiantes/{id}` |
| RF-09 (M) y RF-11 (C) perfil de ingreso y hobby | `/perfil` (estudiante) y `/estudiantes/{id}/perfil-ingreso` (coordinación); Saber 11 de 0 a 500 y admisión de 0 a 100 |
| RF-10 (S) perfil psicosocial y de salud | `/estudiantes/{id}/perfil-salud`: solo Coordinación; la bitácora guarda quién lo leyó o cambió, nunca su contenido; se sirve con `no-store` y no entra en las exportaciones |
| RF-13 (M) y RF-17 (C) sincronización con la API | `php artisan academico:sincronizar` (diario a las 03:00 si hay API) y `/admin/sincronizaciones` con su registro y reintento |
| RF-14 a RF-16 (M/S) historia académica y gráficas | `/historia-academica` y la ficha |
| RF-18 a RF-24 trabajo de grado y práctica | `/trabajos-de-grado/{id}`, `/practicas/{id}` y sus pantallas del estudiante |
| RF-25 a RF-29 solicitudes | `/solicitudes` (RF-29: avisa al elegir un tipo ya radicado en el periodo y al radicarlo) |
| RF-30 a RF-33 experiencias | `/experiencias` |
| RF-34 a RF-37 tutorías, intervenciones y alertas | `/estudiantes/{id}/tutorias`, `…/intervenciones`, `php artisan alertas:evaluar` |
| RF-38, RF-39 panel y exportación | `/panel`, `/indicadores`, `/estudiantes/exportar` (Excel y PDF). Los textos de las exportaciones a Excel nunca se vuelven fórmulas; el PDF del listado admite hasta 600 estudiantes (se arma entero en memoria: con más avisa y ofrece Excel, que no tiene tope) |
| RF-40 y RNF-07 bitácora de un registro | `/admin/bitacora`: qué cambió, quién y cuándo, con valor anterior y nuevo, filtrable por registro, autor y fechas |

No funcionales: bcrypt y CSRF (RNF-01, RNF-03); HTTPS obligatorio en producción (RNF-02); autorización validada en el servidor en cada petición, con políticas y el middleware `role` (RNF-04), y además cabeceras de seguridad con CSP; privacidad del perfil de salud (RNF-05); bitácora de cada alta, cambio y baja con valor anterior y nuevo (RNF-07); historial por periodo que no se sobrescribe (RNF-08); formularios que validan en servidor y conservan lo escrito (RNF-10); accesibilidad verificada con axe en WCAG 2.1 A/AA, tema claro y oscuro (RNF-11; la navegación solo con teclado, RNF-12, no tiene prueba automática); sin desplazamiento horizontal a 360, 768 y 1280 px, probado con datos extremos en las pantallas de administración, perfil de ingreso y perfil de salud (RNF-13); listados paginados y sin consultas N+1, con 500 estudiantes la pantalla más lenta responde en 44 ms (RNF-14, RNF-15); Pint sin errores (RNF-16); borrado lógico del historial del estudiante (RNF-19); interfaz en español con fechas dd/mm/aaaa (RNF-20); los soportes de las solicitudes no se abren sin sesión (redirige al inicio de sesión) ni por una dirección pública, y con sesión pero sin permiso dan 403 (RNF-06, `RequestIndexShowTest`); toda función principal queda a tres clics o menos del panel (RNF-09: medido recorriendo todos los enlaces de cada rol, el estudiante y el profesor sin tutorados llegan a todo en 2 clics y el tutor en 3; solo las páginas 2 en adelante de la bitácora están más lejos, porque es paginación).

**Quién ve la información de un estudiante.** Coordinación ve a todos y cada estudiante ve la suya. Un profesor solo ve a quienes aceptaron su solicitud de tutoría: la envía desde «Solicitar tutoría», el estudiante la acepta o rechaza en «Mi tutor» y puede dejar de compartir cuando quiera. Sin vínculo, el profesor no abre la ficha, ni las solicitudes, experiencias o tutorías del estudiante, ni puede registrar tutorías; al revocarlo pierde el acceso de inmediato, también a las tutorías que él mismo escribió. El vínculo es del periodo vigente (al cambiar de periodo hay que solicitarlo de nuevo) y cada paso queda en `audit_logs`.

## Stack técnico

- **Backend:** Laravel 10, PHP 8.2 o superior
- **Frontend:** Blade + Tailwind CSS v4 (vía `@tailwindcss/vite`) + Alpine.js; tipografías autoalojadas con Fontsource (Bricolage Grotesque e IBM Plex Sans); iconos con [`mallardduck/blade-lucide-icons`](https://github.com/mallardduck/blade-lucide-icons) y su versión animada (`lucide-wc`)
- **Base de datos:** PostgreSQL (`pdo_pgsql`)
- **Build tool:** Vite
- **Tests:** PHPUnit (Feature + Unit)

## Requisitos

- PHP ^8.2 con Composer y la extensión `pdo_pgsql` (8.2 es lo que exigen las dependencias del `composer.lock`; con 8.1 `composer install` falla)
- PostgreSQL en ejecución (por ejemplo `brew install postgresql`)
- `upload_max_filesize` ≥ 5M y `post_max_size` ≥ 26M en `php.ini` (los soportes de solicitudes admiten hasta 5 archivos de 5 MB y las cargas de Excel hasta 5 MB; con el valor por defecto de 2M el servidor rechaza los archivos grandes con un 413)
- Extensiones `gd` y `zip` (exportar a Excel y PDF y leer cargas de Excel)
- Node.js con npm
- Copia local de `mokup/trayectoria-estudiantil.pen` (el diseño «El hilo» en Pencil) si necesitas consultar el diseño original (la carpeta `mokup/` está en `.gitignore`, no forma parte del repositorio)

## Instalación

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate

# Bases de datos (la de pruebas es obligatoria: `php artisan test` falla sin ella)
createdb trayectoria_estudiantil
createdb trayectoria_estudiantil_test
# Ajusta DB_USERNAME (y DB_PASSWORD si aplica) en .env; en macOS con Homebrew suele ser tu usuario del sistema
php artisan migrate --seed     # en local trae la demostración; en producción NO (ver «Puesta en producción»)
```

Usuarios demo (contraseña `password`): `coordinacion@unal.edu.co`, `profesor@unal.edu.co` (sin tutorados: sirve para probar «Solicitar tutoría»), `profesor2@unal.edu.co` (Carlos Pineda, con 5 tutorados) y `estudiante@unal.edu.co`. El antiguo `tutor@unal.edu.co` pasó a ser `profesor2@`: tras actualizar, ejecute `php artisan migrate:fresh --seed`.

Levanta el servidor y, en otra terminal, el servidor de desarrollo de Vite:

```bash
php artisan serve
npm run dev
```

## Configuración

Variables de `.env` (valores de ejemplo en `.env.example`):

| Variable | Para qué |
|---|---|
| `MAIL_MAILER` | Por defecto `log`: el correo de recuperación de contraseña queda en `storage/logs/laravel.log`. Para enviarlo de verdad, configure SMTP. |
| `PASSWORD_RECOVERY_MIN_MS` | Opcional (800). Tiempo mínimo de la respuesta de «Olvidé mi contraseña», exista o no la cuenta: iguala el costo y no revela qué correos están registrados. |
| `INSTITUTIONAL_API_URL`, `INSTITUTIONAL_API_TOKEN` | API institucional de historia académica (RF-13): la URL es la dirección **completa** del servicio (con `{periodo}` al final para poder elegir el periodo) y el token es opcional. Sin URL, la sincronización queda registrada como error y no corre sola. Ajustes: `INSTITUTIONAL_API_TIMEOUT` (10 s) y `INSTITUTIONAL_API_RETRIES` (2 reintentos ante fallas de conexión o 5xx). |
| `FORCE_HTTPS`, `TRUSTED_PROXIES` | HTTPS obligatorio (RNF-02): se activa solo con `APP_ENV=production`. Si un proxy termina TLS, declárelo en `TRUSTED_PROXIES` (`*` o una lista de IP) para que se crea su cabecera `X-Forwarded-Proto`. |

**Contrato de la API institucional.** Una consulta `GET` a la dirección completa de `INSTITUTIONAL_API_URL` devuelve a **todos** los estudiantes de un periodo. El cuerpo no trae el periodo, pero **el servicio real lo lleva en la dirección y da datos distintos por periodo** (`…/historia_academica/2026_1`, `…/2026_2`; hoy `2026_2` responde `{"data":[]}` porque aún no hay datos). Por eso la dirección puede terminar en **`{periodo}`**, que se reemplaza por el periodo que se va a guardar (`2026-1` es `2026_1`): `INSTITUTIONAL_API_URL=https://gaia.manizales.unal.edu.co/api_web/api/historia_academica/{periodo}`. Sin `{periodo}` la dirección se usa tal cual (es la foto de hoy) y no se puede elegir periodo. Los números llegan como texto:

```
200 {"data": [{"NOMBRE_LEGAL": "…", "APELLIDO1_LEGAL": "…", "APELLIDO2_LEGAL": "…", "DOCUMENTO": "1088000001",
               "PAPA": "3.85", "PROMEDIO_ACTUAL": "4.10", "CUPO_CREDITOS": 18, "PORCENTAJE_AVANCE": "60.00", "CANTIDAD_MATRICULAS": "6"}]}
```

Cómo se usa: los estudiantes se cruzan **por documento** (sin espacios, puntos ni guiones) con los del programa; la foto se guarda en el periodo que cubre la fecha de hoy; los créditos cursados se derivan del porcentaje de avance y del total del plan (160). Los que solo están en la API **no se crean** (cárguelos antes con «Cargas desde Excel») y los nombres de la API nunca se guardan. Cada corrida deja en el registro un resumen: `API: N estudiantes · Programa: M · Coinciden: K · Solo en la API: … · Solo en el programa: …`. Si ningún documento coincide, la corrida queda como error.

**Primera carga de los estudiantes reales (paso a paso).** La API entrega el desempeño académico pero **no** el código, el correo ni la cohorte, así que primero se cargan los estudiantes y después la API los completa:

1. Entre como Coordinación a «Cargas desde Excel». Puede usar la plantilla de **Estudiantes** (la hoja «Instrucciones» explica cada columna) o subir **tal cual** el reporte institucional «Estudiantes activos» (ver la tabla de abajo).
2. Con la plantilla, llene una fila por estudiante. Son obligatorios `documento`, `codigo`, `nombre`, `correo` y `cohorte`; el documento debe ser **el mismo** que usa la API (se comparan sin espacios, puntos ni guiones).
3. Con la plantilla, **borre la fila 2** (es un ejemplo con datos inventados). Si se sube intacta, se rechaza y no crea nada.
4. Suba el archivo (`.xlsx`, hasta 5 MB y 2000 filas). El reporte dice cuántas filas se insertaron, actualizaron y rechazaron, y el motivo de cada rechazo. Corrija solo las rechazadas y vuelva a subir: cargar el mismo archivo dos veces no duplica a nadie (la llave es el documento).
5. Las cuentas nuevas no tienen contraseña conocida: cada persona entra con «¿Olvidó su contraseña?» usando su correo, así que **antes** configure el SMTP (`MAIL_*`).
6. Pulse «Sincronizar ahora» en «Sincronizaciones» (o espere a las 03:00). El resumen debe decir `Coinciden: N` con N igual al número de estudiantes cargados; si dice `Solo en el programa: …`, esos documentos no aparecen en la API.

**El reporte institucional «Estudiantes activos».** Es una hoja con un título combinado en la fila 1 y 37 encabezados en la fila 2. Se detecta la fila de encabezados (no hay que borrar el título ni reordenar nada) y cada columna va así:

| Columna del reporte | Qué se hace con ella |
|---|---|
| `DOCUMENTO` | Documento, la llave de la carga. Se compara sin puntos, espacios, guiones, «.0», ceros a la izquierda ni prefijo `CC`/`TI`/`CE` |
| `EXPEDIENTE` | Código del estudiante |
| `NOMBRE_LEGAL` + `APELLIDO1_LEGAL` + `APELLIDO2_LEGAL` | Nombre («Nombre Apellido1 Apellido2»; si viene en MAYÚSCULAS se normaliza) |
| `CORREO` | Correo de la cuenta (obligatorio; una fila sin correo se rechaza) |
| `CONVOCATORIA` (o `APERTURA`) | Cohorte; se lee «2022-1», «2022-1S», «20221», «2022-II»… |
| `PAPA`, `PROM_ACADEMICO_ACTUAL`, `AVANCE_CARRERA`, `MATRICULAS`, `PERIODO` | Registro académico del periodo `PERIODO` (sin esa columna, el periodo que cubre hoy), **si todavía no existe** (sin PAPA no se crea). Uno ya existente no se sobrescribe: lo actualiza la sincronización con la API. Es el mismo periodo donde la API guarda esa foto; `PERIODO_PAPA` se ignora, porque guardar el PAPA en el semestre anterior haría que la API repitiera los valores en el siguiente y las alertas leyeran «sin avance» |
| `MATRICULADO`, `CAUSA_BLOQUEO` | Estado: sin matrícula, con causa de bloqueo o con PAPA menor que 3,0, **en riesgo**; si no, activo. No cambia a quien está en intercambio o egresado |
| `COD_PLAN` | Solo para filtrar: con `PROGRAM_PLAN_CODES=3068` en el `.env` se rechazan los estudiantes de otros planes |
| El resto (`ESTRATO`, `PBM`, `ACCESO`, `EDAD`, `SEXO_LEGAL`, `TIPCOLEGIO`…) | Se ignoran: el programa no tiene dónde guardarlos y no se guardan |

Los rechazos citan la fila tal como se ve en Excel. Si el reporte trae a toda la facultad, defina `PROGRAM_PLAN_CODES` antes de subirlo. Si la carga creó historia académica, al terminar evalúa las alertas tempranas; el detalle del lote dice cuántos registros se crearon por periodo y cuántas alertas nuevas hubo. El panel y los indicadores muestran el periodo más reciente con historia académica, así que el reporte de un periodo nuevo los actualiza con la sola carga.

**API de pruebas.** `tools/mock-api/` imita ese mismo servicio con datos inventados, para desarrollar sin la real. Se arranca en una terminal aparte y **cada consulta que reciba se imprime ahí**: si sincroniza y no aparece nada, la información no está llegando. Lo más simple es `INSTITUTIONAL_API_URL=mock://historia_academica/{periodo}`: la misma API de pruebas corre **dentro de la aplicación** (solo con `APP_ENV=local`), sin abrir ningún servidor. Si prefiere verla imprimir cada consulta, arránquela aparte (abajo) y use `INSTITUTIONAL_API_URL=http://127.0.0.1:8002/historia_academica/{periodo}`; si esa no está arrancada, la sincronización falla con «No se pudo conectar» y la pantalla dice cómo arrancarla. Si la dirección termina en un periodo (`…/2026_1`) contesta ese periodo con valores distintos y solo con los estudiantes que ya habían ingresado (los documentos de la demostración llevan su año de ingreso).

```bash
php -S 127.0.0.1:8002 tools/mock-api/server.php          # MOCK_API_DOCUMENTS="doc1,doc2" cambia los documentos que devuelve

php artisan academico:sincronizar --simular     # consulta la API y muestra qué haría; no guarda nada
php artisan academico:sincronizar               # sincroniza de verdad (también: «Sincronizar ahora» en /admin/sincronizaciones)
php artisan academico:sincronizar --periodo=2026-1   # un periodo en particular (la dirección debe llevar {periodo})
php artisan academico:sincronizar --todos            # todos los periodos que ya empezaron, del más antiguo al de hoy   (termina con error si la API no tiene datos de ninguno)
```

**Elegir el periodo.** Con `{periodo}` en la dirección, «Sincronizar ahora» deja elegir el periodo de hoy (lo habitual y lo que corre cada noche), uno en particular o todos. Cada foto se guarda en el periodo al que pertenece; los periodos cerrados no se sobrescriben (sí se crean los registros que falten) y solo se esperan los estudiantes cuya cohorte no es posterior a ese periodo. En «todos», un periodo que la API no tiene no cuenta como error. «Reintentar» repite el periodo de la corrida que falló.

**Datos consumidos.** Lo que la API entrega **se muestra en el aplicativo**: cada corrida guarda una fila por cada fila que la API trajo (documento y los valores académicos tal como llegaron) con lo que se hizo con ella, y `/admin/sincronizaciones/{id}` («Ver datos» en el listado) las presenta con filtro por resultado y búsqueda por documento. Cada fila dice si se **creó** el registro del periodo, se **actualizó**, quedó **sin cambios**, no se tocó porque el periodo está **cerrado**, fue **rechazada** (con el motivo, p. ej. un PAPA fuera de rango), se **omitió** (egresado, o ingresó después de ese periodo) o **no está en el programa**. La sincronización sigue sin crear estudiantes: quien no está en el programa se ve en esa lista pero no se da de alta (para eso, «Cargas desde Excel»). El nombre que entrega la API **nunca se guarda**: de quien está en el programa se muestra el del programa. La tabla es `sync_log_rows`: tras actualizar, `php artisan migrate`. Las corridas anteriores a esta pantalla no tienen filas que mostrar. **Cuánto se conserva:** cada corrida guarda una fila por documento de la API (unas 220 por periodo con la API real), así que el detalle de las corridas de un periodo con más de 30 días (`program.sync_detail_days`, propuesta del desarrollo) se borra cuando se guarda una corrida nueva con datos de ese mismo periodo; el registro de cada corrida (fecha, estado y mensaje) se conserva siempre y quien abra el detalle de una corrida depurada ve que ya no hay filas que mostrar. Una simulación, una corrida con error o la de un solo estudiante nunca depuran.

Para ensayar errores, añada `?escenario=` a la URL: `vacio` (sin estudiantes), `invalido` (valores fuera de rango y una fila sin documento), `formato` (sin la clave `data`), `500`, `401` o `lento` (tarda 3 s). Atención: la sincronización real **sobrescribe el periodo en curso** de los estudiantes que coincidan; en la base de desarrollo úsela con `--simular` o hágalo en una base de pruebas. Si la API real cambia de contrato, ajuste `InstitutionalApiClient` y `AcademicSync`.

Cada estudiante y periodo tiene **un** registro y la sincronización es idempotente: un periodo cerrado nunca se sobrescribe y el periodo en curso se refresca. La foto va al periodo que cubre hoy; en las vacaciones entre dos periodos, al último que ya empezó (si ya terminó, no se toca lo que ya tiene registro y solo un estudiante que no tenía uno recibe el suyo). Si no existe ningún periodo que haya empezado, la corrida queda como error, y si el último ya terminó y no hay otro por venir queda como «parcial» con un aviso: en ambos casos cree el siguiente en «Catálogos».

## Puesta en producción

Lista de pasos y de verificaciones para un servidor real. Todo lo marcado como **por defecto** ya funciona solo con `APP_ENV=production`; se ensayó en una copia limpia (`composer install --no-dev`, base vacía, cachés de producción).

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build                 # public/build se sirve compilado
cp .env.example .env && php artisan key:generate     # luego edite el .env (tabla de abajo)
php artisan migrate --force
php artisan db:seed --force             # en producción siembra SOLO los catálogos reales (periodos, tipos); no crea cuentas
php artisan coordinacion:crear nombre@unal.edu.co --nombre="Nombre Apellido"   # la primera cuenta; pide la contraseña sin mostrarla
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
php artisan storage:link
```

`php artisan db:seed` **nunca** ejecuta la demostración en producción (`DemoSeeder` se niega y lo dice): sus cuentas tienen la contraseña `password`. Las demás cuentas se crean desde «Usuarios y roles» o con una carga de Excel. Tras cambiar el `.env`, vuelva a correr `config:cache`.

**Variables que debe fijar** (además de la base de datos):

| Variable | Valor en producción |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `production` y `false` (con `true` la página de error muestra rutas y variables) |
| `APP_URL` | La dirección pública con `https://`. Las redirecciones a HTTPS y el enlace del correo de recuperación de contraseña se arman con este valor, nunca con el host de la petición (que puede falsificarse): si está mal, el enlace del correo no abre. |
| `TRUSTED_PROXIES` | Si un proxy o balanceador termina TLS: `*` o la lista de sus IP. Sin esto, la aplicación no cree `X-Forwarded-Proto` y redirige en bucle. |
| `MAIL_MAILER` y `MAIL_*` | SMTP real. Con `log` el correo de recuperación de contraseña solo queda en el registro y nadie lo recibe. |
| `LOG_CHANNEL` | `daily` (rota archivos; con `single` el registro crece sin límite) |
| `INSTITUTIONAL_API_URL` (+ `TOKEN` si lo piden) | Opcional. Sin URL no hay sincronización automática. |

**Por defecto en producción** (no hace falta configurarlo): HTTPS obligatorio con HSTS (`FORCE_HTTPS`), cookie de sesión `Secure` (`SESSION_SECURE_COOKIE`), cabeceras de seguridad y CSP. Para apagar una a propósito use `false` explícito.

**Periodos académicos.** El sembrado crea los periodos 2019-1 a 2030-2 con fechas de referencia (1/feb–15/jun y 1/ago–15/dic); ajústelas o cree los siguientes en «Catálogos». Es importante mantenerlos al día: la sincronización diaria guarda la foto en el periodo que cubre **hoy** y, si el último ya terminó y no hay otro por venir, la corrida queda como «parcial» con un aviso que dice cuál crear (lo cerrado nunca se modifica). Para añadir periodos a una base ya instalada: `php artisan db:seed --class=CatalogSeeder --force` (no duplica nada).

**Tareas programadas.** Laravel necesita que el sistema lo despierte cada minuto; sin esta línea de `crontab` NO corren ni las alertas (06:00) ni la sincronización (03:00):

```
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

**Respaldos.** Respalde dos cosas: la base de datos (`pg_dump`) y `storage/app` (adjuntos de solicitudes y cargas). La bitácora (`audit_logs`) vive en la base. Pruebe una restauración antes de depender de ella.

**Antes de abrir a los usuarios**, compruebe: (1) `php artisan about` dice `Environment production` y `Debug Mode OFF`; (2) entrar por `http://` redirige a `https://`; (3) `php artisan schedule:list` muestra `alertas:evaluar` y, si hay API, `academico:sincronizar`; (4) `php artisan academico:sincronizar --simular` y `php artisan alertas:evaluar --simular` corren sin escribir nada; (5) la primera cuenta entra y las de demostración no existen.

## Comandos

```bash
# Dependencias PHP / tests
composer install
php artisan migrate:fresh --seed      # recrea la base con datos demo
php artisan test                       # suite completa (usa la base trayectoria_estudiantil_test)
php artisan test --filter=LoginTest    # una sola clase de test
php artisan test tests/Feature/StudentTest.php::test_student_show_renders_profile_regardless_of_id

# Estilo (RNF-16) y tareas del sistema
./vendor/bin/pint --test               # sin errores; sin --test aplica los arreglos
php artisan alertas:evaluar            # reglas de alertas tempranas (RF-37); --simular solo muestra
php artisan academico:sincronizar      # historia académica desde la API (RF-13); --estudiante=DOCUMENTO, --periodo=2026-1, --todos, --simular
php artisan coordinacion:crear CORREO  # primera cuenta de Coordinación en una instalación nueva (--nombre, --password o --generar)

# Frontend (Tailwind v4 vía @tailwindcss/vite)
npm install
npm run dev                            # servidor de Vite con recarga en caliente (crea public/hot)
npm run build                          # build de producción -> public/build
npm run test:e2e                       # auditoría de accesibilidad (axe) y pruebas de íconos en Playwright; ver tests/e2e

# Servidor local
php artisan serve
```

> Sin `npm run dev` en marcha, Laravel sirve lo compilado en `public/build`: si agrega una clase de Tailwind nueva y no se ve, falta `npm run build`.
>
> Los tests de feature llaman a `$this->withoutVite()` en `tests/TestCase.php::setUp()`, así que `php artisan test` funciona sin necesidad de correr `npm run build` antes.

## Arquitectura

- **Design tokens:** colores, radios, sombras y medidas viven como custom properties `--trz-*` al inicio de `resources/css/app.css`, con su versión para el tema oscuro (automático según el sistema, o forzado con el selector del menú de usuario, que se recuerda en el navegador). Las vistas los referencian con valores arbitrarios de Tailwind (`bg-[var(--trz-hilo)]`, `text-[var(--trz-texto-2)]`…); nunca hex hardcodeado. Una prueba comprueba que existan en claro y oscuro, que cada par de colores cumpla el contraste WCAG y que las vistas no usen colores literales.
- **Tres corrientes, tres formas:** lo académico se marca con un círculo azul, las experiencias con un rombo ámbar y el acompañamiento con un cuadrado violeta; las alertas, con un anillo rojo. Ningún estado depende solo del color: las etiquetas de estado llevan icono y texto.
- **Componentes compartidos** (`resources/views/components/`): `x-button`, `x-status-badge`, `x-form-field`, `x-page`, `x-page-header`, `x-section`, `x-frase`, `x-empty-state`, `x-thread`, `x-journey`, `x-cohort-map`, `x-dots`, `x-confirm` (diálogo nativo para lo irreversible), `x-theme-toggle`, `x-nav.*` y otros; réplica de los componentes reutilizables del diseño.
- **Layouts** como componentes Blade anónimos (no `@extends`/`@yield`): `<x-layouts.app>` (barra superior con menús, cajón en tablet, pestañas inferiores y hoja «Más» en móvil, enlace «Saltar al contenido»), `<x-layouts.guest>` para el login y `<x-layouts.error>` para las páginas de error.
- **Navegación** (`app/Support/Navigation.php`): helper estático que arma los grupos de navegación según el rol de la pantalla (coordinación, profesor con el grupo «Tutoría», estudiante), con el rol tomado de la sesión (`Navigation::forRole`).
- **Ruteo:** patrón una ruta → un método de controlador de propósito único → una vista Blade. Los controladores consultan Eloquent y arman los arrays que consumen las vistas; la lógica de solicitudes vive en `App\Services\RequestWorkflow` y la autorización en `App\Policies`. Las rutas están protegidas con los middleware `auth` y `role:`.

Una regla que no es obvia leyendo un solo archivo: cualquier clase de Tailwind que mapea una variante/tono/estado a estilos (`variant` de `x-button`, `tone` de `x-status-badge`, los mapas de `x-stream-mark` y `x-dots`) debe ser un string literal completo seleccionado desde un array/match de PHP — nunca construido concatenando una variable dentro del nombre de la clase, porque el build de Tailwind solo detecta clases que aparecen como strings literales en el código fuente.

El `style=` inline está prohibido salvo para valores por fila que el scanner estático de Tailwind no puede expresar como clase (alturas de barras de gráficos, anchos de barras de progreso y posiciones en % de los puntos del mapa de cohortes y de los nodos del recorrido).

## Seguridad de las dependencias

`composer audit` marca 5 avisos en `laravel/framework` 10.50.5 y `npm audit` 2 en `vite`/`esbuild`. **Laravel 10 ya no recibe parches de seguridad**, por eso esos avisos solo tienen arreglo en Laravel 12 o superior (que exige PHP ≥ 8.2). Ninguno afecta a esta aplicación tal como está construida:

- *CRLF en la regla `email`*: solo importaría al enviar correo a una dirección escrita por un atacante; aquí el único correo (recuperación de contraseña) va a la dirección ya registrada de una cuenta activa.
- *Página de depuración con XSS*: exige `APP_DEBUG=true`; por defecto es `false`.
- *URLs firmadas y `Concurrency`*: no se usan.
- *`vite`/`esbuild`*: afectan solo al servidor de desarrollo (`npm run dev`), no al sitio compilado.

El CI los informa sin bloquear los PR. **Recomendación:** planear la migración a Laravel 12 como un trabajo aparte (cambia la versión mínima de PHP y toca el esqueleto de la aplicación). Mientras tanto no exponga `npm run dev` fuera de su máquina.

## Convención de commits

Se usa [Conventional Commits](https://www.conventionalcommits.org/) con scope obligatorio:

```
type(scope): descripción breve en español, en minúsculas
```

**Tipos:** `feat` (nuevas pantallas/componentes), `fix` (corrección de bugs), `test` (tests), `docs` (`CLAUDE.md`, README), `chore` (tooling/config sin cambio de comportamiento).

**Scopes comunes:** `add`, `setup`, `login`, `plan`, `responsive`, `nav` — son ejemplos, no una lista cerrada; se elige el scope que nombre el área realmente afectada.

## Documentación adicional

- [`CLAUDE.md`](./CLAUDE.md) — guía de arquitectura y convenciones para trabajar en el repo
- `.github/workflows/ci.yml` — integración continua: Pint, build y pruebas en cada PR, y auditoría de dependencias informativa
