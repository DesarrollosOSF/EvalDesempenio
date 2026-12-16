<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_login();

if (!is_evaluator()) {
    redirect('mi-evaluacion.php');
}

$me = auth_user();
$pageTitle = 'Evaluaciones';
$pageSubtitle = 'Personas a tu cargo en el ciclo de evaluación';
$activeNav = 'evaluaciones';

$active = active_cycle();

if (array_key_exists('ciclo', $_GET)) {
    $cycleFilter = get_str('ciclo') === 'all' ? 0 : int_val($_GET['ciclo']);
} else {
    $cycleFilter = (int) ($active['id'] ?? 0);
}

$areaFilter = int_val($_GET['area'] ?? 0);
$estadoFilter = get_str('estado');
$search = get_str('buscar');

$filters = [
    'cycle_id' => $cycleFilter,
    'area_id' => $areaFilter,
    'estado' => $estadoFilter,
    'search' => $search,
];

$rows = fetch_results($filters, $me);
$rows = array_values(array_filter($rows, 'can_evaluate_evaluation'));

$statusOrder = ['pendiente' => 0, 'autoevaluado' => 1, 'completado' => 2];
usort($rows, function ($a, $b) use ($statusOrder) {
    $cmp = ($statusOrder[$a['estado']] ?? 9) <=> ($statusOrder[$b['estado']] ?? 9);
    if ($cmp !== 0) {
        return $cmp;
    }
    return strcasecmp($a['evaluado_nombre'], $b['evaluado_nombre']);
});

$counts = ['total' => count($rows), 'pendiente' => 0, 'autoevaluado' => 0, 'completado' => 0];
foreach ($rows as $row) {
    $counts[$row['estado']] = ($counts[$row['estado']] ?? 0) + 1;
}

$cycles = all_cycles();
$areas = fetch_all("SELECT * FROM areas WHERE activo = 1 ORDER BY nombre");

include __DIR__ . '/includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2>Evaluaciones a mi cargo</h2>
        <p>
            <?= is_admin() ? 'Como administrador puedes evaluar a cualquier colaborador.' : 'Registra la calificación y las observaciones de las personas asignadas a tu cargo.' ?>
        </p>
    </div>
    <div class="page-head-actions">
        <a href="<?= url('resultados.php' . ($cycleFilter ? '?ciclo=' . $cycleFilter : '')) ?>" class="btn btn-light btn-sm">
            <i class="bi bi-bar-chart-line me-1"></i>Ver resultados
        </a>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-icon bg-indigo"><i class="bi bi-people"></i></div>
        <div class="stat-label">Total</div>
        <div class="stat-value"><?= $counts['total'] ?></div>
        <div class="stat-meta">Evaluaciones encontradas</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-amber"><i class="bi bi-hourglass-split"></i></div>
        <div class="stat-label">Sin autoevaluación</div>
        <div class="stat-value"><?= $counts['pendiente'] ?></div>
        <div class="stat-meta">Esperando a la persona</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-sky"><i class="bi bi-pencil-square"></i></div>
        <div class="stat-label">Por calificar</div>
        <div class="stat-value"><?= $counts['autoevaluado'] ?></div>
        <div class="stat-meta">Autoevaluación enviada</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-teal"><i class="bi bi-check2-circle"></i></div>
        <div class="stat-label">Completadas</div>
        <div class="stat-value"><?= $counts['completado'] ?></div>
        <div class="stat-meta">Con evaluación del jefe</div>
    </div>
</div>

<div class="panel">
    <form method="get" class="filter-bar">
        <div>
            <label class="form-label" for="ciclo">Ciclo</label>
            <select class="form-select form-select-sm" name="ciclo" id="ciclo">
                <option value="all"<?= $cycleFilter === 0 ? ' selected' : '' ?>>Todos los ciclos</option>
                <?php foreach ($cycles as $c): ?>
                    <option value="<?= (int) $c['id'] ?>"<?= selected($cycleFilter, $c['id']) ?>><?= e($c['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="area">Área</label>
            <select class="form-select form-select-sm" name="area" id="area">
                <option value="">Todas las áreas</option>
                <?php foreach ($areas as $area): ?>
                    <option value="<?= (int) $area['id'] ?>"<?= selected($areaFilter, $area['id']) ?>><?= e($area['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="estado">Estado</label>
            <select class="form-select form-select-sm" name="estado" id="estado">
                <option value="">Todos</option>
                <option value="pendiente"<?= selected($estadoFilter, 'pendiente') ?>>Sin autoevaluación</option>
                <option value="autoevaluado"<?= selected($estadoFilter, 'autoevaluado') ?>>Por calificar</option>
                <option value="completado"<?= selected($estadoFilter, 'completado') ?>>Completadas</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="buscar">Buscar</label>
            <input type="search" class="form-control form-control-sm" name="buscar" id="buscar" value="<?= e($search) ?>" placeholder="Nombre, documento o cargo">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Filtrar</button>
            <a href="<?= url('evaluaciones.php') ?>" class="btn btn-light btn-sm" title="Limpiar filtros"><i class="bi bi-x-lg"></i></a>
        </div>
    </form>

    <div class="panel-body-tight">
        <?php if (!$rows): ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="bi bi-check2-all"></i></div>
                <h4>No hay evaluaciones para mostrar</h4>
                <p>No se encontraron personas asignadas a tu cargo con los filtros seleccionados.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-app">
                    <thead>
                        <tr>
                            <th>Persona</th>
                            <th>Área</th>
                            <th>Rol</th>
                            <th>Auto</th>
                            <th>Jefe</th>
                            <th>Estado</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $scores = $row['scores'] ?? ['self' => null, 'boss' => null];
                            $self = $scores['self'] ?? null;
                            $boss = $scores['boss'] ?? null;
                            ?>
                            <tr>
                                <td>
                                    <div class="person-cell">
                                        <span class="avatar avatar-sm" style="background:<?= e(avatar_color($row['evaluado_nombre'])) ?>"><?= e(initials($row['evaluado_nombre'])) ?></span>
                                        <div>
                                            <div class="person-name"><?= e($row['evaluado_nombre']) ?></div>
                                            <div class="person-sub"><?= e($row['cargo'] ?: 'Sin cargo') ?> · Doc. <?= e($row['documento']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-muted-2">
                                    <?= e($row['area_nombre'] ?: '—') ?><br>
                                    <span class="fs-8 text-muted">Ciclo: <?= e($row['ciclo_nombre']) ?></span>
                                </td>
                                <td><?= role_badge($row['evaluado_rol']) ?></td>
                                <td>
                                    <?php if ($self !== null): ?>
                                        <span class="badge badge-soft bg-<?= score_color((float) $self) ?>"><?= number_format((float) $self, 1) ?>%</span>
                                    <?php else: ?>
                                        <span class="text-muted fs-8">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($boss !== null): ?>
                                        <span class="badge badge-soft bg-<?= score_color((float) $boss) ?>"><?= number_format((float) $boss, 1) ?>%</span>
                                    <?php else: ?>
                                        <span class="text-muted fs-8">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= evaluation_status_badge($row['estado']) ?></td>
                                <td class="actions-cell">
                                    <?php if ($row['estado'] === 'completado'): ?>
                                        <a href="<?= url('resultado.php?id=' . (int) $row['id']) ?>" class="btn btn-sm btn-light" title="Ver informe">
                                            <i class="bi bi-eye me-1"></i>Ver
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= url('evaluar.php?id=' . (int) $row['id']) ?>" class="btn btn-sm btn-primary">
                                            <i class="bi bi-pencil-square me-1"></i>Evaluar
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/layout/footer.php'; ?>
