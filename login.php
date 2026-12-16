<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect('index.php');
}

$identifier = '';

if (is_post()) {
    $identifier = post_str('identifier');
    $password = (string) ($_POST['password'] ?? '');

    $now = time();
    $attempts = array_values(array_filter($_SESSION['login_attempts'] ?? [], fn ($t) => $t > $now - 300));
    $_SESSION['login_attempts'] = $attempts;

    if (count($attempts) >= 8) {
        flash('danger', 'Demasiados intentos fallidos. Espera unos minutos antes de volver a intentarlo.');
    } elseif ($identifier === '' || $password === '') {
        flash('warning', 'Ingresa tu documento (o correo) y tu contraseña.');
    } elseif (attempt_login($identifier, $password)) {
        unset($_SESSION['login_attempts']);
        $target = $_SESSION['redirect_after_login'] ?? null;
        unset($_SESSION['redirect_after_login']);
        if (is_string($target) && str_starts_with($target, '/')) {
            header('Location: ' . $target);
            exit;
        }
        redirect('index.php');
    } else {
        $_SESSION['login_attempts'][] = $now;
        flash('danger', 'Documento/correo o contraseña incorrectos. Verifica tus datos e inténtalo de nuevo.');
    }
}

$flashes = get_flashes();
$showDemoHint = APP_ENV === 'development';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0b1120">
    <title>Iniciar sesión · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <link rel="icon" href="data:image/svg+xml,<?= rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" rx="24" fill="#4f46e5"/><path d="M28 52l15 15 29-33" fill="none" stroke="#fff" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"/></svg>') ?>">
</head>
<body class="login-body">
<div class="login-wrap">
    <aside class="login-hero">
        <div class="login-brand">
            <span class="brand-mark"><i class="bi bi-check2-circle"></i></span>
            <span>Eval<strong>Desempeño</strong></span>
        </div>

        <div>
            <h1>Evalúa, acompaña y haz crecer a tu equipo.</h1>
            <p>Plataforma para gestionar evaluaciones de desempeño por áreas, con resultados listos para analizar.</p>
            <div class="login-features">
                <div class="login-feature"><i class="bi bi-clipboard-check"></i><span>Cuestionarios por categorías con autoevaluación y calificación del jefe.</span></div>
                <div class="login-feature"><i class="bi bi-diagram-3"></i><span>Jerarquía por áreas: jefe inmediato, jefe de área y colaboradores.</span></div>
                <div class="login-feature"><i class="bi bi-graph-up-arrow"></i><span>Resultados consolidados y exportación a Excel con filtros.</span></div>
                <div class="login-feature"><i class="bi bi-phone"></i><span>Diseño adaptado para computador, tablet y teléfono.</span></div>
            </div>
        </div>

        <div class="login-footer">© <?= date('Y') ?> <?= e(APP_COMPANY) ?> · <?= e(APP_NAME) ?></div>
    </aside>

    <main class="login-panel">
        <div class="login-card">
            <div class="card-body">
                <div class="d-lg-none mb-4 d-flex align-items-center gap-2">
                    <span class="brand-mark"><i class="bi bi-check2-circle"></i></span>
                    <span class="fw-semibold text-dark fs-5">Eval<strong>Desempeño</strong></span>
                </div>

                <h2 class="mb-1">Bienvenido</h2>
                <p class="login-sub mb-4">Ingresa con tu documento de identidad o correo electrónico.</p>

                <?php foreach ($flashes as $f): ?>
                    <?php
                    $map = [
                        'success' => ['alert-success', 'bi-check-circle-fill'],
                        'danger'  => ['alert-danger', 'bi-exclamation-octagon-fill'],
                        'warning' => ['alert-warning', 'bi-exclamation-triangle-fill'],
                        'info'    => ['alert-info', 'bi-info-circle-fill'],
                    ];
                    [$cls, $icon] = $map[$f['type']] ?? ['alert-secondary', 'bi-info-circle'];
                    ?>
                    <div class="alert <?= $cls ?> small alert-dismissible fade show" role="alert">
                        <i class="bi <?= $icon ?> me-1"></i><?= $f['message'] ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                    </div>
                <?php endforeach; ?>

                <form method="post" autocomplete="on">
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="identifier" class="form-label required">Documento o correo</label>
                        <div class="login-input">
                            <i class="bi bi-person"></i>
                            <input type="text" class="form-control" id="identifier" name="identifier"
                                   value="<?= e($identifier) ?>" placeholder="Ej. 1000000000" required autofocus
                                   autocomplete="username">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label required">Contraseña</label>
                        <div class="login-input">
                            <i class="bi bi-lock"></i>
                            <input type="password" class="form-control" id="password" name="password"
                                   placeholder="Tu contraseña" required autocomplete="current-password"
                                   style="padding-right: 44px;">
                            <button type="button" class="btn btn-icon position-absolute end-0 top-50 translate-middle-y"
                                    data-toggle-password="#password" aria-label="Mostrar contraseña" style="height:44px;">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-login w-100 mt-2">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Iniciar sesión
                    </button>
                </form>

                <p class="text-center text-muted small mt-4 mb-0">
                    <i class="bi bi-shield-lock me-1"></i>Acceso seguro · <?= e(APP_COMPANY) ?>
                </p>
            </div>
        </div>
    </main>
</div>

<script src="<?= asset('vendor/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
