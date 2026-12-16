<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$me = auth_user();
$pageTitle = 'Resultados';
$pageSubtitle = 'Consulta y analiza los resultados de la evaluación de desempeño';
$activeNav = 'resultados';

$active = active_cycle();

if (array_key_exists('ciclo', $_GET)) {
    $cycleFilter = get_str('ciclo') === 'all' ? 0 : int_val($_GET['ciclo']);
} else {
    $cycleFilter = (int) ($active['id'] ?? 0);
}

$areaFilters = id_list($_GET['areas'] ?? []);
$legacyArea = int_val($_GET['area'] ?? 0);
if ($legacyArea > 0) {
    $areaFilters = id_list(array_merge($areaFilters, [$legacyArea]));
}

$personFilters = id_list($_GET['personas'] ?? []);
$legacyPerson = int_val($_GET['persona'] ?? 0);
if ($legacyPerson > 0) {
    $personFilters = id_list(array_merge($personFilters, [$legacyPerson]));
}

$estadoFilter = get_str('estado');
$search = get_str('buscar');

$filters = [
    'cycle_id' => $cycleFilter,
    'area_id' => $areaFilters,
    'user_id' => $personFilters,
    'estado' => $estadoFilter,
    'search' => $search,
];

$rows = fetch_results($filters, $me);
$cycles = all_cycles();
$areas = fetch_all("SELECT * FROM areas ORDER BY activo DESC, nombre");
$people = visible_users($me, false);

$areaNames = [];
foreach ($areas as $area) {
    $areaNames[(int) $area['id']] = $area['nombre'];
}
$personNames = [];
foreach ($people as $person) {
    $personNames[(int) $person['id']] = $person['nombre'];
}

$areaFilterLabel = !$areaFilters
    ? 'Todas las áreas'
    : (count($areaFilters) <= 2
        ? implode(', ', array_map(fn ($id) => $areaNames[$id] ?? 'Área', $areaFilters))
        : count($areaFilters) . ' áreas seleccionadas');
$personFilterLabel = !$personFilters
    ? 'Todas las personas'
    : (count($personFilters) <= 2
        ? implode(', ', array_map(fn ($id) => $personNames[$id] ?? 'Persona', $personFilters))
        : count($personFilters) . ' personas seleccionadas');

$finals = [];
$selves = [];
$bosses = [];
$completed = 0;
$areaAgg = [];
$levels = ['Muy Deficiente' => 0, 'Deficiente' => 0, 'Aceptable' => 0, 'Satisfactorio' => 0, 'Excelente' => 0];

foreach ($rows as $row) {
    $s = $row['scores'] ?? [];
    $final = $s['final'] ?? null;
    if ($row['estado'] === 'completado') {
        $completed++;
    }
    if ($final !== null) {
        $finals[] = (float) $final;
        $areaName = $row['area_nombre'] ?: 'Sin área';
        if (!isset($areaAgg[$areaName])) {
            $areaAgg[$areaName] = ['sum' => 0.0, 'n' => 0];
        }
        $areaAgg[$areaName]['sum'] += (float) $final;
        $areaAgg[$areaName]['n']++;
        $levels[score_label((float) $final)] = ($levels[score_label((float) $final)] ?? 0) + 1;
    }
    if (($s['self'] ?? null) !== null) {
        $selves[] = (float) $s['self'];
    }
    if (($s['boss'] ?? null) !== null) {
        $bosses[] = (float) $s['boss'];
    }
}

$avgFinal = $finals ? round(array_sum($finals) / count($finals), 1) : null;
$avgSelf = $selves ? round(array_sum($selves) / count($selves), 1) : null;
$avgBoss = $bosses ? round(array_sum($bosses) / count($bosses), 1) : null;
$totalRows = count($rows);
$completion = $totalRows > 0 ? round($completed * 100 / $totalRows, 0) : 0;

$areaChart = [];
foreach ($areaAgg as $name => $data) {
    $areaChart[] = ['area' => $name, 'promedio' => round($data['sum'] / max(1, $data['n']), 1), 'n' => $data['n']];
}
usort($areaChart, fn ($a, $b) => $b['promedio'] <=> $a['promedio']);

$maxLevel = max(1, max($levels));

// Resultado propio por categorías (vista de usuario básico)
$ownCategories = [];
if (!is_evaluator() && $rows) {
    foreach ($rows as $ownRow) {
        if (!empty($ownRow['scores']['categories'])) {
            $ownCategories = $ownRow['scores']['categories'];
            break;
        }
    }
}

$exportParams = ['ciclo' => $cycleFilter ?: 'all'];
if ($areaFilters) {
    $exportParams['areas'] = $areaFilters;
}
if ($personFilters) {
    $exportParams['personas'] = $personFilters;
}
if ($estadoFilter !== '') {
    $exportParams['estado'] = $estadoFilter;
}
if ($search !== '') {
    $exportParams['buscar'] = $search;
}

include __DIR__ . '/includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2>Panel de resultados</h2>
        <p>Puntajes consolidados de autoevaluación y evaluación del jefe. El resultado final corresponde únicamente a la calificación del jefe / evaluador; la autoevaluación se muestra como referencia.</p>
    </div>
    <div class="page-head-actions">
        <div class="btn-group">
            <a href="<?= url('exportar.php?tipo=resumen&' . http_build_query($exportParams)) ?>" class="btn btn-light btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i>Exportar resumen
            </a>
            <?php if ($totalRows > 0): ?>
                <a href="<?= url('exportar.php?tipo=detalle&' . http_build_query($exportParams)) ?>" class="btn btn-success btn-sm">
                    <i class="bi bi-file-earmark-spreadsheet me-1"></i>Exportar detalle (<?= $totalRows ?>)
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-icon bg-indigo"><i class="bi bi-people"></i></div>
        <div class="stat-label">Personas evaluadas</div>
        <div class="stat-value"><?= $totalRows ?></div>
        <div class="stat-meta">Según los filtros aplicados</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-teal"><i class="bi bi-trophy"></i></div>
        <div class="stat-label">Promedio final</div>
        <div class="stat-value"><?= $avgFinal !== null ? number_format($avgFinal, 1) . '%' : '—' ?></div>
        <div class="stat-meta"><?= $avgFinal !== null ? e(score_label($avgFinal)) : 'Aún sin resultados' ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-sky"><i class="bi bi-person-check"></i></div>
        <div class="stat-label">Auto · Jefe</div>
        <div class="stat-value" style="font-size:1.25rem"><?= $avgSelf !== null ? number_format($avgSelf, 1) . '%' : '—' ?> · <?= $avgBoss !== null ? number_format($avgBoss, 1) . '%' : '—' ?></div>
        <div class="stat-meta">Promedios de cada etapa</div>
    </div>
    <div class="stat-card accent">
        <div class="stat-icon bg-violet"><i class="bi bi-check2-circle"></i></div>
        <div class="stat-label">Completadas</div>
        <div class="stat-value"><?= $completion ?>%</div>
        <div class="stat-meta"><?= $completed ?> de <?= $totalRows ?> evaluaciones</div>
    </div>
</div>

<div class="panel mb-3">
    <form method="get" class="filter-bar five">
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
            <label class="form-label">Áreas</label>
            <div class="multi-select dropdown" data-multi-select data-placeholder="Todas las áreas">
                <button type="button" class="form-select form-select-sm multi-select-toggle"
                        data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Filtrar por áreas">
                    <span class="multi-select-value"><?= e($areaFilterLabel) ?></span>
                </button>
                <div class="dropdown-menu multi-select-menu">
                    <div class="multi-select-tools">
                        <span class="fw-semibold">Áreas</span>
                        <button type="button" class="btn btn-link p-0" data-multi-all
                                title="Quitar la selección y mostrar todas las áreas">Todas</button>
                    </div>
                    <div class="multi-select-list">
                        <?php if (!$areas): ?>
                            <div class="multi-select-empty">No hay áreas registradas.</div>
                        <?php endif; ?>
                        <?php foreach ($areas as $area): ?>
                            <label class="multi-select-option" data-option-label="<?= e(mb_strtolower($area['nombre'])) ?>">
                                <input class="form-check-input" type="checkbox" name="areas[]" value="<?= (int) $area['id'] ?>"
                                       data-label="<?= e($area['nombre']) ?>"
                                       <?= in_array((int) $area['id'], $areaFilters, true) ? ' checked' : '' ?>>
                                <span>
                                    <span class="ms-name"><?= e($area['nombre']) ?></span>
                                    <?php if (!$area['activo']): ?><span class="ms-sub">Área inactiva</span><?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <div>
            <label class="form-label">Personas</label>
            <div class="multi-select dropdown" data-multi-select data-placeholder="Todas las personas">
                <button type="button" class="form-select form-select-sm multi-select-toggle"
                        data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Filtrar por personas">
                    <span class="multi-select-value"><?= e($personFilterLabel) ?></span>
                </button>
                <div class="dropdown-menu multi-select-menu">
                    <div class="multi-select-tools">
                        <span class="fw-semibold">Personas</span>
                        <button type="button" class="btn btn-link p-0" data-multi-all
                                title="Quitar la selección y mostrar todas las personas">Todas</button>
                    </div>
                    <div class="multi-select-search">
                        <input type="search" class="form-control form-control-sm" placeholder="Buscar por nombre, documento o área…" data-multi-search>
                    </div>
                    <div class="multi-select-list">
                        <?php if (!$people): ?>
                            <div class="multi-select-empty">No hay personas disponibles.</div>
                        <?php endif; ?>
                        <?php foreach ($people as $person): ?>
                            <label class="multi-select-option" data-option-label="<?= e(mb_strtolower($person['nombre'] . ' ' . $person['documento'] . ' ' . ($person['area_nombre'] ?? ''))) ?>">
                                <input class="form-check-input" type="checkbox" name="personas[]" value="<?= (int) $person['id'] ?>"
                                       data-label="<?= e($person['nombre']) ?>"
                                       <?= in_array((int) $person['id'], $personFilters, true) ? ' checked' : '' ?>>
                                <span>
                                    <span class="ms-name"><?= e($person['nombre']) ?></span>
                                    <span class="ms-sub">Doc. <?= e($person['documento']) ?><?= $person['area_nombre'] ? ' · ' . e($person['area_nombre']) : '' ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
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
            <input type="search" class="form-control form-control-sm" name="buscar" id="buscar" value="<?= e($search) ?>" placeholder="Nombre o documento">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Filtrar</button>
            <a href="<?= url('resultados.php') ?>" class="btn btn-light btn-sm" title="Limpiar filtros"><i class="bi bi-x-lg"></i></a>
        </div>
    </form>
</div>

<?php if (!$rows): ?>
    <div class="panel">
        <div class="empty-state">
            <div class="empty-icon"><i class="bi bi-bar-chart"></i></div>
            <h4>No hay resultados para los filtros seleccionados</h4>
            <p>Prueba con otro ciclo, área o persona. Los resultados aparecen a medida que se registran las evaluaciones.</p>
            <a href="<?= url('resultados.php?ciclo=all') ?>" class="btn btn-light">Ver todos los ciclos</a>
        </div>
    </div>
<?php else: ?>

<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="panel h-100">
            <div class="panel-head">
                <div>
                    <h3><i class="bi bi-bar-chart"></i><?= is_evaluator() ? 'Promedio por área' : 'Mi desempeño por categoría' ?></h3>
                    <p>Resultado final = calificación del jefe / evaluador</p>
                </div>
            </div>
            <div class="panel-body">
                <?php if (is_evaluator()): ?>
                    <?php if (!$areaChart): ?>
                        <div class="empty-state py-4"><p class="mb-0">Aún no hay calificaciones finales para graficar.</p></div>
                    <?php else: ?>
                        <div class="chart-box"><canvas id="resultsAreaChart"></canvas></div>
                    <?php endif; ?>
                <?php else: ?>
                    <?php if (!$ownCategories): ?>
                        <div class="empty-state py-4"><p class="mb-0">Tu evaluación aún no tiene calificaciones registradas.</p></div>
                    <?php else: ?>
                        <div class="d-grid gap-3">
                            <?php foreach ($ownCategories as $cat): ?>
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="fw-semibold fs-7" style="color:#1e293b"><?= e($cat['nombre']) ?></span>
                                        <span class="fw-bold fs-7"><?= $cat['final'] !== null ? number_format((float) $cat['final'], 1) . '%' : '—' ?></span>
                                    </div>
                                    <div class="score-bar <?= $cat['final'] !== null ? 'bg-' . score_color((float) $cat['final']) : '' ?>">
                                        <span style="width:<?= (float) ($cat['final'] ?? 0) ?>%"></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="panel h-100">
            <div class="panel-head">
                <div>
                    <h3><i class="bi bi-pie-chart"></i>Distribución de resultados</h3>
                    <p>Por nivel de desempeño</p>
                </div>
            </div>
            <div class="panel-body">
                <?php if (!$finals): ?>
                    <div class="empty-state py-4"><p class="mb-0">Sin resultados finales todavía.</p></div>
                <?php else: ?>
                    <div class="d-grid gap-3">
                        <?php foreach ($levels as $label => $count): ?>
                            <?php
                            $color = match ($label) {
                                'Excelente' => 'success',
                                'Satisfactorio' => 'primary',
                                'Aceptable' => 'info',
                                'Deficiente' => 'warning',
                                default => 'danger',
                            };
                            ?>
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fs-7"><span class="legend-dot bg-<?= $color ?> me-2"></span><?= e($label) ?></span>
                                    <span class="fw-semibold fs-7"><?= $count ?> persona<?= $count === 1 ? '' : 's' ?></span>
                                </div>
                                <div class="score-bar <?= $count > 0 ? 'bg-' . $color : '' ?>">
                                    <span style="width:<?= round($count * 100 / $maxLevel) ?>%"></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <div>
            <h3><i class="bi bi-table"></i>Resultados detallados</h3>
            <p><?= $totalRows ?> registro<?= $totalRows === 1 ? '' : 's' ?> encontrado<?= $totalRows === 1 ? '' : 's' ?></p>
        </div>
        <span class="small text-muted-2 d-none d-md-inline"><i class="bi bi-info-circle me-1"></i>Haz clic en “Ver” para el informe por categoría.</span>
    </div>
    <div class="panel-body-tight">
        <div class="table-wrap">
            <table class="table table-app">
                <thead>
                    <tr>
                        <th>Persona</th>
                        <th>Área / Cargo</th>
                        <th>Ciclo</th>
                        <th>Evaluador</th>
                        <th>Auto</th>
                        <th>Jefe</th>
                        <th>Final</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $s = $row['scores'] ?? [];
                        $final = $s['final'] ?? null;
                        ?>
                        <tr>
                            <td>
                                <div class="person-cell">
                                    <span class="avatar avatar-sm" style="background:<?= e(avatar_color($row['evaluado_nombre'])) ?>"><?= e(initials($row['evaluado_nombre'])) ?></span>
                                    <div>
                                        <div class="person-name"><?= e($row['evaluado_nombre']) ?></div>
                                        <div class="person-sub">Doc. <?= e($row['documento']) ?> · <?= e(role_label($row['evaluado_rol'])) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fs-7" style="color:#334155"><?= e($row['area_nombre'] ?: 'Sin área') ?></div>
                                <div class="person-sub"><?= e($row['cargo'] ?: '—') ?></div>
                            </td>
                            <td class="text-muted-2 fs-7"><?= e($row['ciclo_nombre']) ?></td>
                            <td class="text-muted-2 fs-7"><?= e($row['evaluador_nombre'] ?: 'Sin asignar') ?></td>
                            <td>
                                <?php if (($s['self'] ?? null) !== null): ?>
                                    <span class="badge badge-soft bg-<?= score_color((float) $s['self']) ?>"><?= number_format((float) $s['self'], 1) ?>%</span>
                                <?php else: ?><span class="text-muted fs-8">—</span><?php endif; ?>
                            </td>
                            <td>
                                <?php if (($s['boss'] ?? null) !== null): ?>
                                    <span class="badge badge-soft bg-<?= score_color((float) $s['boss']) ?>"><?= number_format((float) $s['boss'], 1) ?>%</span>
                                <?php else: ?><span class="text-muted fs-8">—</span><?php endif; ?>
                            </td>
                            <td>
                                <?php if ($final !== null): ?>
                                    <span class="badge bg-<?= score_color((float) $final) ?>"><?= number_format((float) $final, 1) ?>%</span>
                                <?php else: ?>
                                    <span class="badge badge-soft bg-secondary">Pendiente</span>
                                <?php endif; ?>
                            </td>
                            <td><?= evaluation_status_badge($row['estado']) ?></td>
                            <td class="actions-cell">
                                <a href="<?= url('resultado.php?id=' . (int) $row['id']) ?>" class="btn btn-sm btn-light" title="Ver informe">
                                    <i class="bi bi-eye"></i>
                                    <span class="d-none d-md-inline ms-1">Ver</span>
                                </a>
                                <?php if (can_evaluate_evaluation($row) && $row['estado'] !== 'completado'): ?>
                                    <a href="<?= url('evaluar.php?id=' . (int) $row['id']) ?>" class="btn btn-sm btn-primary" title="Evaluar">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php endif; ?>

<?php
$inlineScript = '';
if (is_evaluator() && $areaChart):
    $labels = json_encode(array_column($areaChart, 'area'), JSON_UNESCAPED_UNICODE);
    $values = json_encode(array_column($areaChart, 'promedio'));
    $inlineScript = <<<JS
(function () {
    var ctx = document.getElementById('resultsAreaChart');
    if (!ctx || !window.Chart) return;
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: {$labels},
            datasets: [{
                label: 'Promedio final (%)',
                data: {$values},
                backgroundColor: 'rgba(99, 102, 241, .78)',
                hoverBackgroundColor: 'rgba(79, 70, 229, .95)',
                borderRadius: 8,
                maxBarThickness: 46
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
