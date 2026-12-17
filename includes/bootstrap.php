<?php
/**
 * Núcleo de la aplicación: sesión, configuración, helpers y autenticación.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

// ---------- Sesión segura ----------
if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    $basePath = '';
    if (!empty($_SERVER['DOCUMENT_ROOT']) && !empty($_SERVER['SCRIPT_NAME'])) {
        // Se calcula más abajo; aquí usamos raíz para la cookie.
        $basePath = '';
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('EVALDESEMPENO');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ---------- URL base (funciona en subcarpetas) ----------
if (!defined('BASE_URL')) {
    $base = '';
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['DOCUMENT_ROOT'])) {
        $root    = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
        $docroot = str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT']));
        if ($docroot !== '' && str_starts_with($root, $docroot)) {
            $base = rtrim(substr($root, strlen($docroot)), '/');
        }
    }
    define('BASE_URL', $base);
}

// ---------- Helpers de salida / URL ----------
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return BASE_URL . '/assets/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function current_page(): string
{
    return basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
}

function post_str(string $key, string $default = ''): string
{
    return trim((string) ($_POST[$key] ?? $default));
}

function get_str(string $key, string $default = ''): string
{
    return trim((string) ($_GET[$key] ?? $default));
}

function int_val($value, int $default = 0): int
{
    return is_numeric($value) ? (int) $value : $default;
}

/** Convierte un valor escalar o un arreglo de valores en una lista única de enteros positivos. */
function id_list($value): array
{
    $values = is_array($value) ? $value : [$value];
    $ids = [];
    foreach ($values as $item) {
        $id = int_val($item);
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    return array_values($ids);
}

/** Marcadores SQL para una cláusula IN. */
function sql_placeholders(array $values): string
{
    return implode(',', array_fill(0, count($values), '?'));
}

function selected($a, $b): string
{
    return (string) $a === (string) $b ? ' selected' : '';
}

function checked($cond): string
{
    return $cond ? ' checked' : '';
}

// ---------- CSRF ----------
function csrf_token(): string
{
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = (string) ($_POST['_csrf'] ?? '');
    if ($token === '' || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Sesión expirada</title><link rel="stylesheet" href="' . asset('vendor/bootstrap.min.css') . '"></head>'
            . '<body class="bg-light"><div class="container py-5"><div class="alert alert-warning">'
            . '<h4 class="alert-heading">Sesión expirada</h4>'
            . '<p>El formulario expiró o la solicitud no es válida. Recarga la página e inténtalo de nuevo.</p>'
            . '<a class="btn btn-primary" href="' . url('index.php') . '">Volver al inicio</a>'
            . '</div></div></body></html>';
        exit;
    }
}

// Verificación global de CSRF en cualquier POST.
if (is_post()) {
    verify_csrf();
}

// ---------- Mensajes flash ----------
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

// ---------- Autenticación ----------
function auth_user(): ?array
{
    static $cached = false;

    if ($cached !== false) {
        return $cached;
    }

    $userId = int_val($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return $cached = null;
    }

    $user = fetch_one(
        "SELECT u.*, a.nombre AS area_nombre, a.jefe_inmediato_id, a.jefe_area_id
         FROM users u
         LEFT JOIN areas a ON a.id = u.area_id
         WHERE u.id = ? AND u.activo = 1",
        [$userId]
    );

    if (!$user) {
        unset($_SESSION['user_id']);
        return $cached = null;
    }

    return $cached = $user;
}

function auth_refresh(): void
{
    // Reinicia la caché estática recargando la página actual.
    $url = $_SERVER['REQUEST_URI'] ?? url('index.php');
    header('Location: ' . $url);
    exit;
}

function is_logged_in(): bool
{
    return auth_user() !== null;
}

function user_role(): string
{
    return (string) (auth_user()['rol'] ?? '');
}

function is_admin(): bool
{
    return user_role() === 'admin';
}

function is_jefe_inmediato(): bool
{
    return user_role() === 'jefe_inmediato';
}

function is_jefe_area(): bool
{
    return user_role() === 'jefe_area';
}

function is_evaluator(): bool
{
    return in_array(user_role(), ['admin', 'jefe_inmediato', 'jefe_area'], true);
}

function require_login(): void
{
    if (!is_logged_in()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? url('index.php');
        flash('warning', 'Debes iniciar sesión para continuar.');
        redirect('login.php');
    }
}

function require_role(string ...$roles): void
{
    require_login();
    if (!in_array(user_role(), $roles, true)) {
        http_response_code(403);
        flash('danger', 'No tienes permisos para acceder a esa sección.');
        redirect('index.php');
    }
}

function require_admin(): void
{
    require_role('admin');
}

/** Inicia sesión con documento o correo. */
function attempt_login(string $identifier, string $password): bool
{
    $identifier = trim($identifier);

    $user = fetch_one(
        "SELECT * FROM users WHERE (documento = ? OR email = ?) LIMIT 1",
        [$identifier, $identifier]
    );

    if (!$user || !$user['activo'] || !password_verify($password, $user['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    db_exec("UPDATE users SET last_login = NOW() WHERE id = ?", [(int) $user['id']]);
    log_action('login', 'Inicio de sesión', (int) $user['id']);

    return true;
}

function logout_user(): void
{
    $userId = int_val($_SESSION['user_id'] ?? 0);
    if ($userId > 0) {
        log_action('logout', 'Cierre de sesión', $userId);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function log_action(string $accion, ?string $detalle = null, ?int $userId = null): void
{
    try {
        $userId = $userId ?? int_val(auth_user()['id'] ?? 0);
        if ($userId <= 0) {
            return;
        }
        db_exec(
            "INSERT INTO audit_log (user_id, accion, detalle, ip, created_at) VALUES (?, ?, ?, ?, NOW())",
            [$userId, $accion, $detalle, $_SERVER['REMOTE_ADDR'] ?? null]
        );
    } catch (Throwable $e) {
        // El log nunca debe romper la operación principal.
    }
}

// ---------- Roles / etiquetas ----------
function role_label(string $rol): string
{
    return match ($rol) {
        'admin'          => 'Administrador',
        'jefe_inmediato' => 'Jefe Inmediato',
        'jefe_area'      => 'Jefe de Área',
        'usuario'        => 'Usuario Básico',
        default          => ucfirst($rol),
    };
}

function role_badge(string $rol): string
{
    $map = [
        'admin'          => 'bg-dark',
        'jefe_inmediato' => 'bg-primary',
        'jefe_area'      => 'bg-info text-dark',
        'usuario'        => 'bg-secondary',
    ];
    $class = $map[$rol] ?? 'bg-secondary';
    return '<span class="badge ' . $class . '">' . e(role_label($rol)) . '</span>';
}

// ---------- Formato ----------
function fecha(?string $date): string
{
    if (!$date || $date === '0000-00-00') {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('d/m/Y', $ts) : '—';
}

function fecha_hora(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('d/m/Y H:i', $ts) : '—';
}

function pct(?float $value): string
{
    return $value === null ? '—' : number_format($value, 1) . '%';
}

/** Grados de valoración sobre la escala 0-100 (fuente única para etiquetas, colores y leyenda). */
function score_grades(): array
{
    return [
        'muy_deficiente' => ['label' => 'Muy Deficiente', 'min' => 0, 'max' => 59, 'desc' => 'No cumple ningún nivel mínimo', 'color' => 'danger'],
        'deficiente' => ['label' => 'Deficiente', 'min' => 60, 'max' => 69, 'desc' => 'No cumple los niveles mínimos', 'color' => 'warning'],
        'aceptable' => ['label' => 'Aceptable', 'min' => 70, 'max' => 79, 'desc' => 'Cumple, pero debe mejorar', 'color' => 'info'],
        'satisfactorio' => ['label' => 'Satisfactorio', 'min' => 80, 'max' => 89, 'desc' => 'Cumple los niveles esperados', 'color' => 'primary'],
        'excelente' => ['label' => 'Excelente', 'min' => 90, 'max' => 100, 'desc' => 'Excede los niveles esperados', 'color' => 'success'],
    ];
}

/** Devuelve la clave del grado que corresponde a una calificación 0-100. */
function grade_for_score($score): ?string
{
    if ($score === null || $score === '' || !is_numeric($score)) {
        return null;
    }
    $value = (float) $score;
    if ($value < 0) {
        return null;
    }
    $grades = score_grades();
    $found = 'excelente';
    foreach ($grades as $key => $grade) {
        if ($value <= $grade['max']) {
            $found = $key;
            break;
        }
    }
    return $found;
}

function score_color(?float $value): string
{
    if ($value === null) {
        return 'secondary';
    }
    $key = grade_for_score($value);
    $grades = score_grades();
    return $key !== null && isset($grades[$key]) ? $grades[$key]['color'] : 'danger';
}

function score_label(?float $value): string
{
    if ($value === null) {
        return 'Sin calificar';
    }
    $key = grade_for_score($value);
    $grades = score_grades();
    return $key !== null && isset($grades[$key]) ? $grades[$key]['label'] : 'Muy Deficiente';
}

/** Grados de valoración mostrados al inicio de cada evaluación. */
function grading_scale_legend(): string
{
    $items = [];
    foreach (score_grades() as $grade) {
        $items[] = [
            'label' => $grade['label'],
            'rango' => $grade['min'] . ' – ' . $grade['max'],
            'desc' => $grade['desc'],
            'color' => $grade['color'],
        ];
    }
    $items[] = ['label' => 'N.A.', 'rango' => 'No aplica', 'desc' => 'No aplica en el cargo o desconoce su comportamiento', 'color' => 'secondary'];

    $html = '<div class="grading-legend" role="note" aria-label="Grados de valoración">';
    $html .= '<div class="grading-legend-title"><i class="bi bi-rulers me-1"></i>GRADOS DE VALORACIÓN: 0 a 100 puntos (0: mínimo / 100: máximo)</div>';
    $html .= '<div class="grading-legend-grid">';
    foreach ($items as $item) {
        $html .= '<div class="grading-legend-item">'
            . '<div class="grading-legend-head">'
            . '<span class="badge badge-soft bg-' . $item['color'] . '">' . e($item['label']) . '</span>'
            . '<span class="grading-legend-range">' . e($item['rango']) . '</span>'
            . '</div>'
            . '<div class="grading-legend-desc">' . e($item['desc']) . '</div>'
            . '</div>';
    }
    $html .= '</div></div>';
    return $html;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $letters = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $letters .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $letters !== '' ? $letters : '?';
}

function avatar_color(string $name): string
{
    $colors = ['#4f46e5', '#0ea5e9', '#059669', '#d97706', '#dc2626', '#7c3aed', '#0891b2', '#be185d'];
    return $colors[abs(crc32($name)) % count($colors)];
}

function question_scale_options(int $max, bool $withEmpty = true, $selected = null): string
{
    $html = $withEmpty
        ? '<option value=""' . ($selected === null || $selected === '' ? ' selected' : '') . '>— Seleccione —</option>'
        : '';
    $names = [1 => 'Muy Deficiente', 2 => 'Deficiente', 3 => 'Aceptable', 4 => 'Satisfactorio', 5 => 'Excelente'];
    for ($i = 1; $i <= $max; $i++) {
        $label = $names[$i] ?? (string) $i;
        $sel = ($selected !== null && $selected !== '' && is_numeric($selected) && (float) $selected === (float) $i)
            ? ' selected'
            : '';
        $html .= '<option value="' . $i . '"' . $sel . '>' . $i . ' · ' . $label . '</option>';
    }
    return $html;
}

/** Convierte una calificación a porcentaje sobre su escala máxima. */
function score_percent($score, int $max): ?float
{
    if ($score === null || $score === '') {
        return null;
    }
    return ((float) $score / max(1, $max)) * 100.0;
}

/**
 * Campo de calificación para escalas 0-100: selector de grado de valoración
 * junto a un campo numérico siempre visible; ambos se sincronizan (al elegir
 * grado el número se limita a su rango y al escribir el número se marca el grado).
 * Para escalas cortas conserva el selector clásico.
 */
function score_input_html(string $name, int $max, $selected, string $ariaLabel): string
{
    $max = max(1, $max);
    if ($max === 100) {
        $hasValue = ($selected !== null && $selected !== '' && is_numeric($selected));
        $grades = score_grades();
        $gradeKey = $hasValue ? grade_for_score($selected) : null;
        $grade = ($gradeKey !== null && isset($grades[$gradeKey])) ? $grades[$gradeKey] : null;

        $html = '<div class="score-grade-input" data-score-grade>';
        $html .= '<select class="form-select form-select-sm js-grade" aria-label="' . e($ariaLabel) . ' · grado de valoración">';
        $html .= '<option value="">— Seleccione grado —</option>';
        foreach ($grades as $key => $item) {
            $html .= '<option value="' . e($key) . '"'
                . ' data-min="' . (int) $item['min'] . '" data-max="' . (int) $item['max'] . '"'
                . ($gradeKey === $key ? ' selected' : '') . '>'
                . e($item['label']) . ' (' . (int) $item['min'] . ' – ' . (int) $item['max'] . ')'
                . '</option>';
        }
        $html .= '</select>';

        $html .= '<input type="number" step="1" inputmode="numeric"'
            . ' class="form-control form-control-sm js-score"'
            . ' name="' . e($name) . '"'
            . ' min="' . ($grade ? (int) $grade['min'] : 0) . '" max="' . ($grade ? (int) $grade['max'] : 100) . '"'
            . ' value="' . e($hasValue ? (string) (int) $selected : '') . '"'
            . ' placeholder="' . ($grade ? (int) $grade['min'] . ' – ' . (int) $grade['max'] : '0 – 100') . '"'
            . ' aria-label="' . e($ariaLabel) . '">';
        $html .= '</div>';
        return $html;
    }
    if ($max > 10) {
        $value = ($selected !== null && $selected !== '' && is_numeric($selected)) ? (string) (int) $selected : '';
        return '<input type="number" min="0" max="' . $max . '" step="1" inputmode="numeric"'
            . ' class="form-control form-control-sm js-score" name="' . e($name) . '"'
            . ' value="' . e($value) . '" placeholder="0 – ' . $max . '"'
            . ' aria-label="' . e($ariaLabel) . '">';
    }
    return '<select name="' . e($name) . '" class="form-select form-select-sm js-score" aria-label="' . e($ariaLabel) . '">'
        . question_scale_options($max, true, $selected)
        . '</select>';
}

require_once __DIR__ . '/evaluations.php';

// Crea las tablas nuevas en instalaciones existentes sin necesidad de reinstalar.
ensure_schema_extensions();

// Migra cuestionarios antiguos (escala 1-5 con pesos) al modelo 1-100 sin pesos.
migrate_scores_to_100();
