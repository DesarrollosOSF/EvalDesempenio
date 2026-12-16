<?php
/**
 * Layout principal - cabecera, menú lateral y barra superior.
 * Variables esperadas (opcionales):
 *   $pageTitle, $pageSubtitle, $activeNav, $hideTopbar
 */
$u = auth_user();
if (!$u) {
    redirect('login.php');
}

$pageTitle    = $pageTitle ?? 'Panel';
$pageSubtitle = $pageSubtitle ?? '';
$activeNav    = $activeNav ?? '';
$currentCycle = active_cycle();

$navGroups = [];

$mainItems = [
    ['key' => 'dashboard', 'label' => 'Panel', 'icon' => 'bi-speedometer2', 'href' => 'index.php'],
];

$mainItems[] = ['key' => 'mi-evaluacion', 'label' => 'Mi evaluación', 'icon' => 'bi-clipboard-check', 'href' => 'mi-evaluacion.php'];

if (is_evaluator()) {
    $mainItems[] = ['key' => 'evaluaciones', 'label' => 'Evaluaciones', 'icon' => 'bi-people', 'href' => 'evaluaciones.php'];
}

$mainItems[] = ['key' => 'resultados', 'label' => 'Resultados', 'icon' => 'bi-bar-chart-line', 'href' => 'resultados.php'];

$navGroups[] = ['label' => 'Principal', 'items' => $mainItems];

if (is_admin()) {
    $navGroups[] = [
        'label' => 'Administración',
        'items' => [
            ['key' => 'usuarios', 'label' => 'Usuarios', 'icon' => 'bi-person-vcard', 'href' => 'admin/usuarios.php'],
            ['key' => 'areas', 'label' => 'Áreas', 'icon' => 'bi-diagram-3', 'href' => 'admin/areas.php'],
            ['key' => 'ciclos', 'label' => 'Ciclos', 'icon' => 'bi-calendar-range', 'href' => 'admin/ciclos.php'],
            ['key' => 'categorias', 'label' => 'Categorías', 'icon' => 'bi-tags', 'href' => 'admin/categorias.php'],
            ['key' => 'preguntas', 'label' => 'Preguntas', 'icon' => 'bi-list-check', 'href' => 'admin/preguntas.php'],
        ],
    ];
}

$accountItems = [
    ['key' => 'perfil', 'label' => 'Mi perfil', 'icon' => 'bi-person-gear', 'href' => 'perfil.php'],
];
$navGroups[] = ['label' => 'Cuenta', 'items' => $accountItems];

$flashes = get_flashes();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <link rel="icon" href="data:image/svg+xml,<?= rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" rx="24" fill="#4f46e5"/><path d="M28 52l15 15 29-33" fill="none" stroke="#fff" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"/></svg>') ?>">
</head>
<body class="app-body">
<div class="app-shell">

    <!-- Sidebar -->
    <aside class="sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="appSidebar" aria-labelledby="appSidebarLabel">
        <div class="offcanvas-header sidebar-mobile-head">
            <span class="sidebar-brand" id="appSidebarLabel">
                <span class="brand-mark"><i class="bi bi-check2-circle"></i></span>
                <span class="brand-text">Eval<strong>Desempeño</strong></span>
            </span>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar" aria-label="Cerrar"></button>
        </div>

        <div class="sidebar-inner">
            <a href="<?= url('index.php') ?>" class="sidebar-brand d-none d-lg-flex">
                <span class="brand-mark"><i class="bi bi-check2-circle"></i></span>
                <span class="brand-text">Eval<strong>Desempeño</strong></span>
            </a>

            <?php if ($currentCycle): ?>
                <div class="sidebar-cycle">
                    <div class="sidebar-cycle-label">Ciclo actual</div>
                    <div class="sidebar-cycle-name"><?= e($currentCycle['nombre']) ?></div>
                    <div class="sidebar-cycle-state"><?= cycle_status_badge($currentCycle['estado']) ?></div>
                </div>
            <?php endif; ?>

            <nav class="sidebar-nav">
                <?php foreach ($navGroups as $group): ?>
                    <div class="nav-group">
                        <div class="nav-group-label"><?= e($group['label']) ?></div>
                        <?php foreach ($group['items'] as $item): ?>
                            <a href="<?= url($item['href']) ?>"
                               class="nav-link-item<?= $activeNav === $item['key'] ? ' active' : '' ?>">
                                <i class="bi <?= e($item['icon']) ?>"></i>
                                <span><?= e($item['label']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-footer">
                <a href="<?= url('logout.php') ?>" class="nav-link-item logout-link">
                    <i class="bi bi-box-arrow-left"></i>
                    <span>Cerrar sesión</span>
                </a>
                <div class="sidebar-version"><?= e(APP_NAME) ?> · v1.0</div>
            </div>
        </div>
    </aside>

    <!-- Contenido -->
    <div class="app-main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="btn btn-icon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#appSidebar" aria-controls="appSidebar" aria-label="Abrir menú">
                    <i class="bi bi-list fs-4"></i>
                </button>
                <div class="topbar-titles">
                    <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle): ?>
                        <p class="topbar-subtitle d-none d-sm-block"><?= e($pageSubtitle) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="topbar-right">
                <?php if ($currentCycle && !is_admin()): ?>
                    <span class="cycle-pill d-none d-md-inline-flex">
                        <i class="bi bi-calendar3"></i>
                        <?= e($currentCycle['nombre']) ?>
                    </span>
                <?php endif; ?>

                <div class="dropdown">
                    <button class="user-chip" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar avatar-sm" style="background:<?= e(avatar_color($u['nombre'])) ?>"><?= e(initials($u['nombre'])) ?></span>
                        <span class="user-chip-text d-none d-md-flex">
                            <span class="user-chip-name"><?= e($u['nombre']) ?></span>
                            <span class="user-chip-role"><?= e(role_label($u['rol'])) ?></span>
                        </span>
                        <i class="bi bi-chevron-down small text-muted d-none d-md-inline"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li class="dropdown-header">
                            <div class="fw-semibold"><?= e($u['nombre']) ?></div>
                            <div class="small text-muted"><?= e($u['cargo'] ?: role_label($u['rol'])) ?></div>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= url('perfil.php') ?>"><i class="bi bi-person-gear me-2"></i>Mi perfil</a></li>
                        <li><a class="dropdown-item" href="<?= url('mi-evaluacion.php') ?>"><i class="bi bi-clipboard-check me-2"></i>Mi evaluación</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="<?= url('logout.php') ?>"><i class="bi bi-box-arrow-left me-2"></i>Cerrar sesión</a></li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="app-content">
            <?php if ($flashes): ?>
                <div class="flash-stack">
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
                        <div class="alert <?= $cls ?> alert-dismissible fade show app-alert" role="alert">
                            <i class="bi <?= $icon ?> me-2"></i><?= $f['message'] ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
