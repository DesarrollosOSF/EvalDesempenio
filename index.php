<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$me = auth_user();
$cycle = active_cycle();

$pageTitle = 'Panel';
$pageSubtitle = 'Resumen general de la evaluación de desempeño';
$activeNav = 'dashboard';

$results = [];
$stats = ['total' => 0, 'completados' => 0, 'autoevaluados' => 0, 'pendientes' => 0];
$avgFinal = null;
$avgSelf = null;
$avgBoss = null;
$toEvaluate = [];
$myEvaluation = null;
$areaAverages = [];

if ($cycle) {
    $results = fetch_results(['cycle_id' => (int) $cycle['id']], $me);
    foreach ($results as $row) {
        $stats['total']++;
        $stats[$row['estado'] === 'completado' ? 'completados' : ($row['estado'] === 'autoevaluado' ? 'autoevaluados' : 'pendientes')]++;
    }

    $finals = [];
    $selves = [];
    $bosses = [];
    foreach ($results as $row) {
        if (!empty($row['scores']['final'])) {
            $finals[] = (float) $row['scores']['final'];
        }
        if (!empty($row['scores']['self'])) {
            $selves[] = (float) $row['scores']['self'];
        }
        if (!empty($row['scores']['boss'])) {
            $bosses[] = (float) $row['scores']['boss'];
        }
    }
    $avgFinal = $finals ? round(array_sum($finals) / count($finals), 1) : null;
    $avgSelf = $selves ? round(array_sum($selves) / count($selves), 1) : null;
    $avgBoss = $bosses ? round(array_sum($bosses) / count($bosses), 1) : null;

    if (is_evaluator()) {
        $toEvaluate = fetch_all(
            "SELECT e.*, u.nombre, u.cargo, u.rol, u.area_id, a.nombre AS area_nombre
             FROM evaluations e
             JOIN users u ON u.id = e.evaluado_id
             LEFT JOIN areas a ON a.id = u.area_id
             WHERE e.cycle_id = ? AND e.evaluador_id = ?
             ORDER BY (e.estado = 'completado') ASC, u.nombre",
            [(int) $cycle['id'], (int) $me['id']]
        );
        $areaAverages = averages_by_area((int) $cycle['id'], $me);
    }

    if ($me['rol'] !== 'admin') {
        $myEvaluation = evaluation_for_user_cycle((int) $me['id'], (int) $cycle['id']);
    }
}

$activeUsers = (int) fetch_value("SELECT COUNT(*) FROM users WHERE activo = 1");
$activeAreas = (int) fetch_value("SELECT COUNT(*) FROM areas WHERE activo = 1");
$advance = $stats['total'] > 0 ? round($stats['completados'] * 100 / $stats['total'], 0) : 0;
$pendingToEvaluate = 0;
foreach ($toEvaluate as $item) {
    if ($item['estado'] !== 'completado') {
        $pendingToEvaluate++;
    }
}

$recent = $results;
usort($recent, function ($a, $b) {
    return strcmp((string) ($b['boss_completed_at'] ?? $b['self_completed_at'] ?? ''), (string) ($a['boss_completed_at'] ?? $a['self_completed_at'] ?? ''));
});

include __DIR__ . '/includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2>Hola, <?= e(explode(' ', $me['nombre'])[0]) ?></h2>
        <p>
            <?= e(role_label($me['rol'])) ?>
            <?php if ($me['area_nombre']): ?> · <?= e($me['area_nombre']) ?><?php endif; ?>
            <?php if ($cycle): ?> · <?= e($cycle['nombre']) ?><?php endif; ?>
        </p>
    </div>
    <?php if (is_admin()): ?>
        <div class="page-head-actions">
            <a href="<?= url('admin/usuarios.php?accion=nuevo') ?>" class="btn btn-primary btn-sm"><i class="bi bi-person-plus me-1"></i>Nuevo usuario</a>
            <a href="<?= url('admin/ciclos.php') ?>" class="btn btn-light btn-sm"><i class="bi bi-calendar-plus me-1"></i>Ciclos</a>
            <a href="<?= url('resultados.php') ?>" class="btn btn-light btn-sm"><i class="bi bi-bar-chart-line me-1"></i>Resultados</a>
        </div>
    <?php endif; ?>
</div>

<?php if (!$cycle): ?>
    <div class="panel">
        <div class="empty-state">
            <div class="empty-icon"><i class="bi bi-calendar-x"></i></div>
            <h4>No hay un ciclo de evaluación activo</h4>
            <?php if (is_admin()): ?>
                <p>Crea un ciclo de evaluación para comenzar a asignar las evaluaciones a los usuarios.</p>
                <a href="<?= url('admin/ciclos.php?accion=nuevo') ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Crear ciclo</a>
            <?php else: ?>
                <p>Cuando el administrador active un ciclo de evaluación podrás diligenciar tu autoevaluación.</p>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>

<?php if (is_admin()): ?>
    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-icon bg-indigo"><i class="bi bi-people"></i></div>
            <div class="stat-label">Usuarios activos</div>
            <div class="stat-value"><?= $activeUsers ?></div>
            <div class="stat-meta"><?= $activeAreas ?> áreas registradas</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon bg-sky"><i class="bi bi-clipboard-data"></i></div>
            <div class="stat-label">Evaluaciones del ciclo</div>
            <div class="stat-value"><?= $stats['total'] ?></div>
            <div class="stat-meta"><?= $stats['completados'] ?> completadas · <?= $stats['pendientes'] + $stats['autoevaluados'] ?> en proceso</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon bg-teal"><i class="bi bi-graph-up"></i></div>
            <div class="stat-label">Promedio general</div>
            <div class="stat-value"><?= $avgFinal !== null ? number_format($avgFinal, 1) . '%' : '—' ?></div>
            <div class="stat-meta">Auto <?= $avgSelf !== null ? number_format($avgSelf, 1) . '%' : '—' ?> · Jefe <?= $avgBoss !== null ? number_format($avgBoss, 1) . '%' : '—' ?></div>
        </div>
        <div class="stat-card accent">
            <div class="stat-icon bg-violet"><i class="bi bi-check2-circle"></i></div>
            <div class="stat-label">Avance del ciclo</div>
            <div class="stat-value"><?= $advance ?>%</div>
            <div class="score-bar mt-2 <?= $advance >= 75 ? 'bg-success' : ($advance >= 40 ? 'bg-primary' : 'bg-warning') ?>">
                <span style="width: <?= $advance ?>%"></span>
            </div>
        </div>
    </div>
<?php elseif (is_jefe_inmediato() || is_jefe_area()): ?>
    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-icon bg-indigo"><i class="bi bi-person-check"></i></div>
            <div class="stat-label">Personas a mi cargo</div>
            <div class="stat-value"><?= count($toEvaluate) ?></div>
            <div class="stat-meta">Evaluaciones asignadas a mí este ciclo</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon bg-amber"><i class="bi bi-hourglass-split"></i></div>
            <div class="stat-label">Pendientes por evaluar</div>
            <div class="stat-value"><?= $pendingToEvaluate ?></div>
            <div class="stat-meta"><?= count($toEvaluate) - $pendingToEvaluate ?> completadas</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon bg-teal"><i class="bi bi-graph-up"></i></div>
            <div class="stat-label">Promedio de mi equipo</div>
            <div class="stat-value"><?= $avgFinal !== null ? number_format($avgFinal, 1) . '%' : '—' ?></div>
            <div class="stat-meta">Basado en <?= count(array_filter($results, fn ($r) => !empty($r['scores']['final']))) ?> resultados</div>
        </div>
        <div class="stat-card accent">
            <div class="stat-icon bg-violet"><i class="bi bi-clipboard-check"></i></div>
            <div class="stat-label">Mi autoevaluación</div>
            <div class="stat-value" style="font-size:1.15rem;">
                <?= $myEvaluation ? e(evaluation_status_short($myEvaluation['estado'])) : 'Sin asignar' ?>
            </div>
            <div class="stat-meta mt-1">
                <a href="<?= url('mi-evaluacion.php') ?>" class="text-brand fw-semibold">
                    <?= ($myEvaluation && $myEvaluation['estado'] === 'pendiente') ? 'Diligenciar ahora' : 'Ver mi evaluación' ?> <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>
    </div>
<?php else: ?>
    <?php
    $myStatus = $myEvaluation['estado'] ?? null;
    $myScores = $myEvaluation ? evaluation_scores((int) $myEvaluation['id']) : null;
    ?>
    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-icon bg-indigo"><i class="bi bi-clipboard-check"></i></div>
            <div class="stat-label">Estado de mi evaluación</div>
            <div class="stat-value" style="font-size:1.1rem;"><?= $myStatus ? e(evaluation_status_short($myStatus)) : 'Sin asignar' ?></div>
            <div class="stat-meta mt-1">
                <?php if (!$myStatus || $myStatus === 'pendiente'): ?>
                    <a href="<?= url('mi-evaluacion.php') ?>" class="text-brand fw-semibold">Diligenciar autoevaluación <i class="bi bi-arrow-right"></i></a>
                <?php else: ?>
                    <a href="<?= url('mi-evaluacion.php') ?>" class="text-brand fw-semibold">Ver mi evaluación <i class="bi bi-arrow-right"></i></a>
                <?php endif; ?>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon bg-teal"><i class="bi bi-star"></i></div>
            <div class="stat-label">Mi autoevaluación</div>
            <div class="stat-value"><?= $myScores && $myScores['self'] !== null ? number_format($myScores['self'], 1) . '%' : '—' ?></div>
            <div class="stat-meta">Puntaje que asigné a mi desempeño</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon bg-sky"><i class="bi bi-person-badge"></i></div>
            <div class="stat-label">Evaluación de mi jefe</div>
            <div class="stat-value"><?= $myScores && $myScores['boss'] !== null ? number_format($myScores['boss'], 1) . '%' : '—' ?></div>
            <div class="stat-meta"><?= $myEvaluation && $myEvaluation['evaluador_nombre'] ? 'Evaluador: ' . e($myEvaluation['evaluador_nombre']) : 'Aún sin evaluar' ?></div>
        </div>
        <div class="stat-card accent">
            <div class="stat-icon bg-violet"><i class="bi bi-trophy"></i></div>
            <div class="stat-label">Resultado final</div>
            <div class="stat-value"><?= $myScores && $myScores['final'] !== null ? number_format($myScores['final'], 1) . '%' : '—' ?></div>
            <div class="stat-meta"><?= $myScores && $myScores['final'] !== null ? e(score_label($myScores['final'])) : 'Pendiente de calificación' ?></div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <?php if (is_evaluator()): ?>
        <div class="col-lg-7">
            <div class="panel h-100">
                <div class="panel-head">
                    <div>
                        <h3><i class="bi bi-list-check"></i>Evaluaciones a mi cargo</h3>
                        <p>Personas que debo evaluar en el ciclo actual</p>
                    </div>
                    <a href="<?= url('evaluaciones.php') ?>" class="btn btn-sm btn-light">Ver todas</a>
                </div>
                <div class="panel-body-tight">
                    <?php if (!$toEvaluate): ?>
                        <div class="empty-state">
                            <div class="empty-icon"><i class="bi bi-people"></i></div>
                            <h4>No tienes evaluaciones asignadas</h4>
                            <p>Cuando el administrador asigne personas a tu cargo aparecerán aquí.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table table-app">
                                <thead>
                                    <tr>
                                        <th>Persona</th>
                                        <th>Área</th>
                                        <th>Estado</th>
                                        <th class="text-end">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (array_slice($toEvaluate, 0, 6) as $item): ?>
                                        <tr>
                                            <td>
                                                <div class="person-cell">
                                                    <span class="avatar avatar-sm" style="background:<?= e(avatar_color($item['nombre'])) ?>"><?= e(initials($item['nombre'])) ?></span>
                                                    <div>
                                                        <div class="person-name"><?= e($item['nombre']) ?></div>
                                                        <div class="person-sub"><?= e($item['cargo'] ?: role_label($item['rol'])) ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-muted-2"><?= e($item['area_nombre'] ?: '—') ?></td>
                                            <td><?= evaluation_status_badge($item['estado']) ?></td>
                                            <td class="actions-cell">
                                                <a href="<?= url('evaluar.php?id=' . (int) $item['id']) ?>" class="btn btn-sm <?= $item['estado'] === 'completado' ? 'btn-light' : 'btn-primary' ?>">
                                                    <?= $item['estado'] === 'completado' ? 'Ver' : 'Evaluar' ?>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="panel h-100">
                <div class="panel-head">
                    <div>
                        <h3><i class="bi bi-bar-chart"></i>Promedio por área</h3>
                        <p>Resultados del ciclo actual</p>
                    </div>
                </div>
                <div class="panel-body">
                    <?php if (!$areaAverages): ?>
                        <div class="empty-state py-4">
                            <div class="empty-icon"><i class="bi bi-graph-up"></i></div>
                            <h4>Sin resultados todavía</h4>
                            <p>Los promedios aparecerán cuando se registren calificaciones.</p>
                        </div>
                    <?php else: ?>
                        <div class="chart-box" style="height:260px"><canvas id="areaChart"></canvas></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="col-lg-7">
            <div class="panel h-100">
                <div class="panel-head">
                    <div>
                        <h3><i class="bi bi-clipboard-check"></i>Mi evaluación actual</h3>
                        <p><?= e($cycle['nombre']) ?> · <?= fecha($cycle['fecha_inicio']) ?> — <?= fecha($cycle['fecha_fin']) ?></p>
                    </div>
                    <?= $myStatus ? evaluation_status_badge($myStatus) : '<span class="badge bg-secondary">Sin asignar</span>' ?>
                </div>
                <div class="panel-body">
                    <?php if ($myEvaluation): ?>
                        <div class="d-flex flex-wrap align-items-center gap-4">
                            <?php
                            $selfVal = $myScores['self'] ?? null;
                            $color = score_color($selfVal);
                            $ringColor = ['success' => '#10b981', 'primary' => '#6366f1', 'warning' => '#f59e0b', 'danger' => '#ef4444', 'secondary' => '#94a3b8'][$color];
                            ?>
                            <div class="score-ring" style="--score:<?= (float) ($selfVal ?? 0) ?>;--ring-color:<?= $ringColor ?>">
                                <div class="score-ring-value"><?= $selfVal !== null ? number_format($selfVal, 0) : '—' ?><small>%</small></div>
                            </div>
                            <div class="flex-grow-1">
                                <h5 class="mb-1 fw-bold" style="color:#0f172a">Autoevaluación</h5>
                                <p class="text-muted-2 mb-2 fs-7">
                                    <?php if ($myEvaluation['estado'] === 'pendiente'): ?>
                                        Aún no has enviado tu autoevaluación. Responde el cuestionario para que tu jefe pueda calificarte.
                                    <?php elseif ($myEvaluation['estado'] === 'autoevaluado'): ?>
                                        Tu autoevaluación fue enviada el <?= fecha_hora($myEvaluation['self_completed_at']) ?>. Está pendiente la calificación de tu jefe.
                                    <?php else: ?>
                                        Evaluación completada el <?= fecha_hora($myEvaluation['boss_completed_at']) ?>. Consulta el detalle en resultados.
                                    <?php endif; ?>
                                </p>
                                <div class="d-flex gap-2 flex-wrap">
                                    <?php if ($myEvaluation['estado'] === 'pendiente'): ?>
                                        <a href="<?= url('mi-evaluacion.php') ?>" class="btn btn-primary btn-sm"><i class="bi bi-pencil-square me-1"></i>Diligenciar</a>
                                    <?php endif; ?>
                                    <a href="<?= url('resultados.php?persona=' . (int) $me['id']) ?>" class="btn btn-light btn-sm"><i class="bi bi-bar-chart me-1"></i>Ver resultados</a>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="empty-state py-4">
                            <div class="empty-icon"><i class="bi bi-clipboard-plus"></i></div>
                            <h4>Tu evaluación está por iniciar</h4>
                            <p>Ingresa a “Mi evaluación” para diligenciar tu autoevaluación de este ciclo.</p>
                            <a href="<?= url('mi-evaluacion.php') ?>" class="btn btn-primary"><i class="bi bi-arrow-right me-1"></i>Comenzar</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="panel h-100">
                <div class="panel-head">
                    <div>
                        <h3><i class="bi bi-stars"></i>¿Cómo funciona?</h3>
                        <p>Tu proceso de evaluación</p>
                    </div>
                </div>
                <div class="panel-body">
                    <ol class="list-unstyled mb-0 d-grid gap-3">
                        <li class="d-flex gap-3">
                            <span class="category-num" style="flex:0 0 auto">1</span>
                            <div><strong class="d-block fs-7" style="color:#1e293b">Autoevaluación</strong><span class="fs-8 text-muted-2">Respondes el cuestionario y calificas tu propio desempeño.</span></div>
                        </li>
                        <li class="d-flex gap-3">
                            <span class="category-num" style="flex:0 0 auto">2</span>
                            <div><strong class="d-block fs-7" style="color:#1e293b">Evaluación de tu jefe</strong><span class="fs-8 text-muted-2">Tu jefe revisa tu autoevaluación y registra su calificación y observaciones.</span></div>
                        </li>
                        <li class="d-flex gap-3">
                            <span class="category-num" style="flex:0 0 auto">3</span>
                            <div><strong class="d-block fs-7" style="color:#1e293b">Resultados</strong><span class="fs-8 text-muted-2">Consultas tu puntaje final por categoría y las observaciones recibidas.</span></div>
                        </li>
                    </ol>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if (is_evaluator() && $recent): ?>
    <div class="panel mt-3">
        <div class="panel-head">
            <div>
                <h3><i class="bi bi-clock-history"></i>Actividad reciente</h3>
                <p>Últimas evaluaciones registradas</p>
            </div>
            <a href="<?= url('resultados.php') ?>" class="btn btn-sm btn-light">Ver resultados</a>
        </div>
        <div class="panel-body-tight">
            <div class="table-wrap">
                <table class="table table-app">
                    <thead>
                        <tr>
                            <th>Persona</th>
                            <th>Área</th>
                            <th>Evaluador</th>
                            <th>Resultado final</th>
                            <th>Fecha</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice(array_filter($recent, fn ($r) => !empty($r['scores']['final'])), 0, 5) as $row): ?>
                            <?php $final = $row['scores']['final']; ?>
                            <tr>
                                <td>
                                    <div class="person-cell">
                                        <span class="avatar avatar-sm" style="background:<?= e(avatar_color($row['evaluado_nombre'])) ?>"><?= e(initials($row['evaluado_nombre'])) ?></span>
                                        <div>
                                            <div class="person-name"><?= e($row['evaluado_nombre']) ?></div>
                                            <div class="person-sub"><?= e($row['cargo'] ?: role_label($row['evaluado_rol'])) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-muted-2"><?= e($row['area_nombre'] ?: '—') ?></td>
                                <td class="text-muted-2"><?= e($row['evaluador_nombre'] ?: '—') ?></td>
                                <td>
                                    <span class="badge badge-soft bg-<?= score_color((float) $final) ?>"><?= number_format((float) $final, 1) ?>%</span>
                                </td>
                                <td class="text-muted-2 fs-7"><?= fecha_hora($row['boss_completed_at']) ?></td>
                                <td class="actions-cell">
                                    <a href="<?= url('resultado.php?id=' . (int) $row['id']) ?>" class="btn btn-sm btn-light"><i class="bi bi-eye"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php endif; ?>

<?php
$inlineScript = '';
if (is_evaluator() && $areaAverages):
    $labels = array_map(fn ($a) => $a['area'], $areaAverages);
    $values = array_map(fn ($a) => $a['promedio'], $areaAverages);
    $labelsJson = json_encode($labels, JSON_UNESCAPED_UNICODE);
    $valuesJson = json_encode($values);
    $inlineScript = <<<JS
(function () {
    var ctx = document.getElementById('areaChart');
    if (!ctx || !window.Chart) return;
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: {$labelsJson},
            datasets: [{
                label: 'Promedio final (%)',
                data: {$valuesJson},
                backgroundColor: 'rgba(99, 102, 241, .75)',
                hoverBackgroundColor: 'rgba(79, 70, 229, .95)',
                borderRadius: 8,
                maxBarThickness: 42
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, max: 100, ticks: { callback: function(v){ return v + '%'; }, color: '#94a3b8', font: { size: 11 } }, grid: { color: '#eef1f6' } },
                x: { ticks: { color: '#64748b', font: { size: 11 } }, grid: { display: false } }
            }
        }
    });
})();
JS;
    $useChart = true;
endif;

include __DIR__ . '/includes/layout/footer.php';
