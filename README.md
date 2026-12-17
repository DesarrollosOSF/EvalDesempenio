# EvalDesempeño

Aplicación web en **PHP + MySQL** para gestionar evaluaciones de desempeño por áreas, con autoevaluación, evaluación del jefe, roles y permisos, panel de resultados y exportación a Excel.

Diseñada para funcionar en **Laragon** durante el desarrollo y en un servidor de producción con Apache/Nginx + PHP 8.1+ y MySQL 8 / MariaDB 10.4+.

---

## 1. Requisitos

- PHP **8.1 o superior** con extensiones `pdo_mysql`, `mbstring` y `openssl`.
- MySQL **8.0+** o MariaDB **10.4+**.
- Apache con `mod_rewrite` (opcional) o Nginx.
- Laragon (recomendado en Windows) o cualquier entorno LAMP.

---

## 2. Instalación rápida en Laragon

1. Copia la carpeta del proyecto dentro de `C:\laragon\www\` (por ejemplo `C:\laragon\www\EvaluacionDesempeno`).
2. Inicia **Apache** y **MySQL** desde Laragon.
3. Verifica los datos de conexión en `config/config.php`:
   ```php
   DB_HOST = 127.0.0.1
   DB_PORT = 3306
   DB_NAME = evaluacion_desempeno
   DB_USER = root
   DB_PASS = ''        // En Laragon por defecto está vacía
   ```
4. Abre en el navegador:
   ```
   http://localhost/EvaluacionDesempeno/install.php
   ```
   o usa la URL que Laragon asigne automáticamente.
5. Completa el formulario del instalador:
   - Nombre, documento y contraseña del administrador.
   - Marca **“Cargar datos de demostración”** si quieres probar la aplicación con áreas, usuarios y un ciclo ya diligenciado.
6. Al finalizar, **elimina `install.php`** del servidor.

> También puedes abrir la carpeta directamente con el servidor integrado de PHP:
> ```bash
> cd C:\laragon\www\EvaluacionDesempeno
> C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe -S localhost:8080
> ```
> y visitar `http://localhost:8080/install.php`.

### Credenciales de demostración

Si cargaste los datos de ejemplo:

| Rol | Documento | Contraseña |
|-----|-----------|------------|
| Administrador | `1000000000` | `Admin123*` |
| Jefe Inmediato | `2001` | `Demo123*` |
| Jefe de Área | `3001` | `Demo123*` |
| Usuario Básico | `4001` | `Demo123*` |

El instalador muestra las credenciales exactas al finalizar.

---

## 3. Roles y permisos

| Rol | Puede hacer |
|-----|-------------|
| **Administrador** | Gestiona usuarios, áreas, ciclos, categorías y preguntas. Ve y exporta **todos** los resultados. Puede evaluar a cualquier colaborador, reabrir evaluaciones y **asignar a otro administrador como evaluador** de un administrador. También puede diligenciar su propia autoevaluación. |
| **Jefe Inmediato** | Evalúa a los **jefes de área** de las áreas a su cargo. Un mismo jefe inmediato puede tener **varias áreas** (por ejemplo, cartera, compras, contabilidad y tesorería). Ve los resultados de los jefes de área y de los colaboradores de esas áreas. Puede apoyar la evaluación de colaboradores de su área. |
| **Jefe de Área** | Evalúa a los **colaboradores de su área**. Ve sus resultados. |
| **Usuario Básico** | Diligencia su **autoevaluación** y consulta únicamente **sus propios resultados**. |

La asignación del evaluador se puede definir manualmente en cada usuario (*Administración → Usuarios → Evaluador asignado*) o dejar en automático:

- Jefe inmediato → evaluado por el **administrador**.
- Jefe de área → evaluado por el **jefe inmediato** del área.
- Usuario básico → evaluado por el **jefe de área**.
- Administrador → evaluado por **otro administrador activo** (o el que se seleccione manualmente en *Evaluador asignado*).

> Un jefe (inmediato o de área) puede quedar a cargo de varias áreas desde **Administración → Usuarios → Áreas a cargo**. Al guardar, el sistema puede actualizar automáticamente el evaluador de los colaboradores/jefes de área de esas áreas (las evaluaciones completadas no se modifican).

---

## 4. Flujo de evaluación

1. **Administración → Áreas**: crear áreas y asignar jefe inmediato y jefe de área.
2. **Administración → Usuarios**: registrar personas con nombre, documento, cargo, área, rol y evaluador. Si la persona es jefe, marca todas las **áreas a cargo**.
3. **Administración → Categorías / Preguntas**: construir el cuestionario (cada pregunta puede restringirse a ciertas áreas).
4. **Administración → Ciclos**: crear el ciclo, generar las evaluaciones y activarlo.
5. **Usuario**: ingresa a *Mi evaluación*, diligencia y envía su autoevaluación. Al enviarla se abre el modal **Acciones para mejorar el desempeño**, donde registra una o varias acciones con su fecha de seguimiento o cumplimiento (puede editarlas mientras la evaluación no esté completada).
6. **Jefe / Evaluador**: ingresa a *Evaluaciones*, revisa la autoevaluación y las acciones propuestas por la persona, asigna su calificación y observaciones, completa la tabla **Criterio V: Indicadores por área** (`Criterio`, `Meta`, `Evaluación`, `Observación`) y registra sus propias **Acciones para mejorar el desempeño** con sus fechas.
7. **Resultados**: consulta por ciclo, por **varias áreas** y por **varias personas** a la vez; descarga el resumen o el detalle individual en Excel respetando la selección.

### Grados de valoración

Al inicio de la evaluación y en el informe se muestra la escala:

| Nivel | Rango | Descripción |
|-------|-------|-------------|
| Muy Deficiente | 0 – 59 | No cumple ningún nivel mínimo |
| Deficiente | 60 – 69 | No cumple los niveles mínimos |
| Aceptable | 70 – 79 | Cumple, pero debe mejorar |
| Satisfactorio | 80 – 89 | Cumple los niveles esperados |
| Excelente | 90 – 100 | Excede los niveles esperados |
| N.A. | No aplica | No aplica en el cargo o desconoce su comportamiento |

### Cálculo del resultado

- Cada pregunta se califica de **1 a 100 puntos** y todas valen lo mismo (sin ponderación por peso).
- En los formularios de evaluación cada pregunta muestra un **desplegable de grado de valoración** (Muy Deficiente, Deficiente, Aceptable, Satisfactorio o Excelente) y, al lado, un **campo numérico** para escribir la calificación. Los campos están sincronizados: al elegir un grado el número se limita a su rango (0–59, 60–69, 70–79, 80–89 y 90–100) y al escribir un número se selecciona automáticamente el grado que le corresponde.
- El valor ingresado en cada pregunta es directamente su porcentaje; se excluyen las preguntas marcadas como **“No aplica”**.
- El resultado final es el **promedio simple** de las preguntas aplicables calificadas por el jefe.
- **Resultado final = 100 % evaluación del jefe / evaluador.** La autoevaluación se muestra únicamente como referencia y no se mezcla con la nota final. Las constantes `SELF_WEIGHT` (0.0) y `BOSS_WEIGHT` (1.0) se conservan en `config/config.php` por compatibilidad.
- Las instalaciones anteriores con escala 1-5 y pesos se convierten automáticamente al modelo 1-100 (`migrate_scores_to_100()`): las notas históricas se escalan proporcionalmente y todos los pesos quedan en 1.

### Informe individual, acciones e indicadores

- El informe individual (`resultado.php`) y la exportación de detalle incluyen la tabla **Criterio V: Indicadores por área**, las **acciones para mejorar el desempeño** (del evaluado y del evaluador, con sus fechas) y los bloques de **firma** de la persona evaluada y del evaluador.
- El botón **Imprimir / Guardar PDF** genera un documento A4 que contiene únicamente: datos del usuario, resultado final de la evaluación, indicadores por área, acciones de mejora del evaluado y del evaluador, y los campos de firma.
- En la exportación de detalle a Excel, la calificación de cada pregunta se muestra como **porcentaje** (`Auto (%)` y `Jefe (%)`) para evitar que Excel interprete valores como `4 / 5` como fechas.
- Las acciones de mejora del evaluado se editan en un modal independiente cuando la autoevaluación ya fue enviada (`estado = autoevaluado`) y el ciclo no está cerrado; las del evaluador se editan en un modal independiente cuando la evaluación ya fue finalizada (`estado = completado`) y el ciclo no está cerrado. Mientras el formulario está en edición la sección de acciones permanece oculta para no mezclar datos con la evaluación.
- En instalaciones existentes, las tablas `improvement_actions` y `evaluation_indicators` se crean automáticamente al primer acceso (`ensure_schema_extensions()`) o al ejecutar `database/schema.sql`.

---

## 5. Estructura del proyecto

```
config/                 Configuración y conexión PDO
database/               Esquema SQL y datos iniciales
includes/               Núcleo, permisos, cálculo y layout compartido
admin/                  Usuarios, áreas, ciclos, categorías y preguntas
assets/                 CSS, JS y librerías locales (Bootstrap, Chart.js, iconos)
install.php             Instalador web (eliminar tras instalar)
index.php               Panel principal
mi-evaluacion.php       Autoevaluación del colaborador
evaluaciones.php        Listado de evaluaciones a cargo
evaluar.php             Formulario de evaluación del jefe
resultados.php          Panel de resultados con filtros
resultado.php           Informe individual por categoría y pregunta, indicadores, acciones de mejora, firmas e impresión/PDF
exportar.php            Exportación a Excel (resumen y detalle)
perfil.php              Datos del usuario y cambio de contraseña
login.php / logout.php  Autenticación
```

---

## 6. Seguridad

- Contraseñas con `password_hash()` (bcrypt) y verificación con `password_verify()`.
- Consultas **preparadas** con PDO (sin concatenar datos del usuario).
- **CSRF** en todos los formularios POST.
- Sesiones con cookie `HttpOnly`, `SameSite=Lax` y `secure` automático bajo HTTPS.
- Escapado de salida con `htmlspecialchars()`.
- Control de permisos por rol y por área en cada consulta.
- La carpeta `config/` y `database/` están protegidas con `.htaccess` en Apache.

### Recomendaciones para producción

1. Elimina `install.php` cuando termines la instalación.
2. Sirve la aplicación por **HTTPS**.
3. Cambia la contraseña del administrador y crea usuarios reales (desactiva los de demostración).
4. Define credenciales de MySQL con permisos mínimos y variables de entorno:
   ```bash
   DB_HOST=127.0.0.1
   DB_NAME=evaluacion_desempeno
   DB_USER=eval_user
   DB_PASS=clave_segura
   APP_ENV=production
   ```
   (En Windows/Laragon puedes editar directamente `config/config.php`).
5. Realiza copias de seguridad periódicas de la base de datos.
6. En Nginx, bloquea el acceso directo a `/config` y `/database`.

---

## 7. Preguntas frecuentes

**¿Dónde se cambian los colores o el logo?**
En `assets/css/app.css` (variables `--brand-*`) y en `includes/layout/header.php` / `login.php`.

**¿Cómo agrego más preguntas?**
En *Administración → Preguntas*. Si restringes una pregunta a ciertas áreas, el resto de áreas la verá como “No aplica” por defecto.

**¿Qué pasa si elimino una categoría o pregunta?**
Solo se permite eliminarla si no tiene respuestas registradas. De lo contrario, desactívala para conservar el histórico.

**¿Se puede evaluar a una persona en varios ciclos?**
Sí. Cada ciclo genera una evaluación independiente por persona.

**¿Cómo exporto solo a una persona o a un grupo?**

En *Resultados* abre los selectores **Áreas** y **Personas**, marca las casillas que necesites y pulsa **Exportar detalle**. El botón muestra cuántos registros se exportarán. **Exportar resumen** genera una sola hoja con todos los registros filtrados. El botón **Todas** quita la selección y equivale a no filtrar.

**¿Cómo asigno varias áreas a un mismo jefe?**

En *Administración → Usuarios* edita al jefe, marca las casillas en **Áreas a cargo** y guarda. También puedes asignar el jefe por área desde *Administración → Áreas*.

**¿Un administrador puede ser evaluado?**

Sí. Al crear un segundo administrador activo, las evaluaciones de administradores se generan y se asignan automáticamente a otro administrador (o puedes fijar el evaluador manualmente en *Administración → Usuarios → Evaluador asignado*). El administrador evaluado diligencia su autoevaluación en *Mi evaluación* y el otro administrador lo califica desde *Evaluaciones* o *Resultados*.

**¿Por qué el resultado final no coincide con mi autoevaluación?**

Porque el resultado final corresponde únicamente a la calificación del jefe / evaluador. La autoevaluación se conserva y se muestra en el informe como referencia.

---

© 2026 EvalDesempeño
