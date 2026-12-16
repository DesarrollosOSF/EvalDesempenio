<?php
/**
 * Instalador de EvalDesempeño.
 * Crea la base de datos, las tablas y los datos iniciales.
 */
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/database/seed.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
}

function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function run_schema(PDO $pdo, string $file): void
{
    $sql = (string) file_get_contents($file);
    $sql = preg_replace('/^\s*(--|#).*$/m', '', $sql);
    $statements = array_filter(array_map('trim', explode(';', $sql)), fn ($s) => $s !== '');
    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }
}

$lockFile = __DIR__ . '/config/installed.lock';
$force = isset($_GET['force']);
$installed = file_exists($lockFile) && !$force;

$errors = [];
$success = null;
$form = [
    'admin_nombre' => 'Administrador',
    'admin_documento' => '1000000000',
    'admin_email' => '',
    'admin_password' => 'Admin123*',
    'demo' => '1',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$installed) {
    if (empty($_SESSION['install_csrf']) || !hash_equals($_SESSION['install_csrf'], (string) ($_POST['_token'] ?? ''))) {
        $errors[] = 'La sesión del instalador expiró. Recarga la página e inténtalo de nuevo.';
    }

    foreach ($form as $key => $value) {
        if (isset($_POST[$key])) {
            $form[$key] = is_string($_POST[$key]) ? trim($_POST[$key]) : $value;
        }
    }
    $form['demo'] = isset($_POST['demo']) ? '1' : '0';

    if (!extension_loaded('pdo_mysql')) {
        $errors[] = 'La extensión PDO MySQL no está habilitada en PHP.';
    }
    if ($form['admin_nombre'] === '') {
        $errors[] = 'El nombre del administrador es obligatorio.';
    }
    if ($form['admin_documento'] === '') {
        $errors[] = 'El número de documento del administrador es obligatorio.';
    }
    if (mb_strlen($form['admin_password']) < 8) {
        $errors[] = 'La contraseña del administrador debe tener al menos 8 caracteres.';
    }
    if (!preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) {
        $errors[] = 'El nombre de la base de datos solo puede contener letras, números y guion bajo.';
    }

    if (!$errors) {
        try {
            $serverDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
            $server = new PDO($serverDsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $server->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);

            run_schema($pdo, __DIR__ . '/database/schema.sql');

            $adminId = seed_admin($pdo, $form['admin_nombre'], $form['admin_documento'], $form['admin_password'], $form['admin_email'] ?: null);
            $questionCount = seed_questionnaire($pdo);
            $demo = ['creado' => false, 'areas' => 0, 'usuarios' => 0, 'evaluaciones' => 0];
            if ($form['demo'] === '1') {
                $demo = seed_demo($pdo, $adminId);
            }

            @file_put_contents($lockFile, json_encode([
                'installed_at' => date('c'),
                'app' => APP_NAME,
                'db' => DB_NAME,
            ], JSON_PRETTY_PRINT));

            $success = [
                'admin_documento' => $form['admin_documento'],
                'admin_password' => $form['admin_password'],
                'demo' => $demo,
                'questions' => $questionCount,
            ];
        } catch (Throwable $e) {
            $errors[] = 'Error durante la instalación: ' . $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instalación · <?= h(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="login-body">
<div class="login-wrap">
    <div class="login-hero">
        <div class="login-brand">
            <span class="brand-mark"><i class="bi bi-check2-circle"></i></span>
            <span>Eval<strong>Desempeño</strong></span>
        </div>
        <div>
            <h1>Pon en marcha tu sistema de evaluación de desempeño.</h1>
            <p>El instalador crea la base de datos, las tablas, el cuestionario base y tu usuario administrador. Todo listo para empezar.</p>
            <div class="login-features">
                <div class="login-feature"><i class="bi bi-database-check"></i><span>Compatible con MySQL 8 y MariaDB en Laragon.</span></div>
                <div class="login-feature"><i class="bi bi-shield-check"></i><span>Contraseñas cifradas, permisos por rol y protección CSRF.</span></div>
                <div class="login-feature"><i class="bi bi-people"></i><span>Roles de administrador, jefe inmediato, jefe de área y usuario básico.</span></div>
                <div class="login-feature"><i class="bi bi-phone"></i><span>Interfaz moderna y adaptada a teléfonos y tablets.</span></div>
            </div>
        </div>
        <div class="login-footer"><?= h(APP_NAME) ?> · Instalador v1.0</div>
    </div>

    <div class="login-panel">
        <div class="login-card">
            <div class="card-body">
                <?php if ($success): ?>
                    <div class="text-center mb-3">
                        <div class="empty-icon mx-auto" style="background:#d1fae5;color:#059669"><i class="bi bi-check-lg"></i></div>
                        <h2 class="mt-3 mb-1">¡Instalación completada!</h2>
                        <p class="login-sub">La aplicación está lista para usarse.</p>
                    </div>

                    <div class="alert alert-success small">
                        <strong>Usuario administrador</strong><br>
                        Documento: <code><?= h($success['admin_documento']) ?></code><br>
                        Contraseña: <code><?= h($success['admin_password']) ?></code>
                    </div>

                    <?php if ($success['demo']['creado']): ?>
                        <div class="alert alert-info small">
                            <strong>Datos de demostración cargados</strong><br>
                            <?= (int) $success['demo']['areas'] ?> áreas, <?= (int) $success['demo']['usuarios'] ?> usuarios y
                            <?= (int) $success['demo']['evaluaciones'] ?> evaluaciones.<br>
                            Todos los usuarios demo usan la contraseña <code>Demo123*</code>
                            (por ejemplo <code>2001</code> Laura Gómez, <code>4001</code> Pedro Salazar).
                        </div>
                    <?php endif; ?>

                    <?php if ($success['questions'] > 0): ?>
                        <p class="small text-muted">Se crearon <?= (int) $success['questions'] ?> preguntas en el cuestionario base.</p>
                    <?php endif; ?>

                    <div class="d-grid gap-2 mt-3">
                        <a href="login.php" class="btn btn-primary btn-login">Iniciar sesión</a>
                    </div>

                    <div class="alert alert-warning small mt-3 mb-0">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        Por seguridad, elimina el archivo <code>install.php</code> del servidor.
                    </div>
                <?php elseif ($installed): ?>
                    <div class="text-center mb-3">
                        <div class="empty-icon mx-auto"><i class="bi bi-shield-lock"></i></div>
                        <h2 class="mt-3 mb-1">Aplicación ya instalada</h2>
                        <p class="login-sub">Se detectó el archivo <code>config/installed.lock</code>.</p>
                    </div>
                    <div class="alert alert-info small">
                        Para reinstalar o reparar la base de datos, elimina <code>config/installed.lock</code> e ingresa nuevamente.
                    </div>
                    <div class="d-grid gap-2">
                        <a href="login.php" class="btn btn-primary btn-login">Ir al inicio de sesión</a>
                        <a href="install.php?force=1" class="btn btn-outline-secondary">Reinstalar / reparar</a>
                    </div>
                <?php else: ?>
                    <h2 class="mb-1">Configuración inicial</h2>
                    <p class="login-sub mb-4">Conexión: <code><?= h(DB_USER) ?>@<?= h(DB_HOST) ?></code> · Base de datos: <code><?= h(DB_NAME) ?></code></p>

                    <?php if ($errors): ?>
                        <div class="alert alert-danger small">
                            <strong>No se pudo completar la instalación:</strong>
                            <ul class="mb-0 mt-1 ps-3">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= h($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <p class="small text-muted">
                            Verifica que MySQL esté iniciado en Laragon y que los datos de conexión en
                            <code>config/config.php</code> sean correctos (por defecto: usuario <code>root</code>, sin contraseña).
                        </p>
                    <?php endif; ?>

                    <form method="post" autocomplete="off">
                        <input type="hidden" name="_token" value="<?= h($_SESSION['install_csrf']) ?>">

                        <h6 class="text-uppercase text-muted fs-8 fw-bold mb-2">Administrador</h6>
                        <div class="mb-3">
                            <label class="form-label required">Nombre completo</label>
                            <input type="text" name="admin_nombre" class="form-control" value="<?= h($form['admin_nombre']) ?>" required>
                        </div>
                        <div class="row g-2">
                            <div class="col-6 mb-3">
                                <label class="form-label required">Documento</label>
                                <input type="text" name="admin_documento" class="form-control" value="<?= h($form['admin_documento']) ?>" required>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">Correo (opcional)</label>
                                <input type="email" name="admin_email" class="form-control" value="<?= h($form['admin_email']) ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label required">Contraseña</label>
                            <div class="input-group">
                                <input type="password" name="admin_password" id="installPassword" class="form-control" value="<?= h($form['admin_password']) ?>" minlength="8" required>
                                <button class="btn btn-light border" type="button" data-toggle-password="#installPassword" tabindex="-1"><i class="bi bi-eye"></i></button>
                            </div>
                            <div class="form-text">Mínimo 8 caracteres.</div>
                        </div>

                        <div class="form-check mb-4">
                            <input class="form-check-input" type="checkbox" name="demo" id="demo" value="1" <?= $form['demo'] === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="demo">
                                Cargar datos de demostración (áreas, usuarios, ciclo y evaluaciones de ejemplo)
                            </label>
                        </div>

                        <button type="submit" class="btn btn-primary btn-login w-100">
                            <i class="bi bi-rocket-takeoff me-2"></i>Instalar aplicación
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<script src="assets/vendor/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
