<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$me = auth_user();
$evaluationId = int_val($_GET['id'] ?? 0);
$evaluation = $evaluationId ? evaluation_by_id($evaluationId) : null;

if (!$evaluation) {
    flash('danger', 'El informe solicitado no existe.');
    redirect('resultados.php');
}

if (!can_view_evaluation($evaluation)) {
    flash('danger', 'No tienes permisos para consultar este resultado.');
    redirect('resultados.php');
}

ensure_answers($evaluationId);
$scores = evaluation_scores($evaluationId);

$questions = questions_with_categories(true);
$answers = answers_for_evaluation($evaluationId);
$indicatorRows = indicators_for_evaluation($evaluationId);
$selfActions = improvement_actions_for_evaluation($evaluationId, 'autoevaluacion');
$bossActions = improvement_actions_for_evaluation($evaluationId, 'jefe');
$autoPrint = get_str('imprimir') === '1';

$grouped = [];
foreach ($questions as $q) {
    $qid = (int) $q['id'];
    if (!isset($answers[$qid])) {
        continue;
    }
    $catId = (int) $q['category_id'];
    if (!isset($grouped[$catId])) {
        $grouped[$catId] = ['nombre' => $q['categoria'], 'questions' => []];
    }
    $grouped[$catId]['questions'][] = $q;
}

$final = $scores['final'];
$ringColor = [
    'success' => '#10b981',
    'primary' => '#6366f1',
    'info' => '#0ea5e9',
    'warning' => '#f59e0b',
    'danger' => '#ef4444',
    'secondary' => '#94a3b8',
][score_color($final !== null ? (float) $final : null)];

$pageTitle = 'Informe de ' . $evaluation['evaluado_nombre'];
$pageSubtitle = $evaluation['ciclo_nombre'] . ' · ' . ($evaluation['area_nombre'] ?: 'Sin área');
$activeNav = 'resultados';

$exportUrl = url('exportar.php?tipo=detalle&ciclo=' . (int) $evaluation['cycle_id'] . '&persona=' . (int) $evaluation['evaluado_id']);

include __DIR__ . '/includes/layout/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <a href="<?= url('resultados.php?ciclo=' . (int) $evaluation['cycle_id']) ?>" class="btn btn-sm btn-light">
        <i class="bi bi-arrow-left me-1"></i>Volver a resultados
    </a>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= $exportUrl ?>" class="btn btn-sm btn-success"><i class="bi bi-file-earmark-excel me-1"></i>Exportar a Excel</a>
        <a href="<?= url('resultado.php?id=' . (int) $evaluation['id'] . '&imprimir=1') ?>" class="btn btn-sm btn-light"><i class="bi bi-printer me-1"></i>Imprimir / Guardar PDF</a>
        <?php if (is_admin() && $evaluation['estado'] === 'completado'): ?>
            <a href="<?= url('evaluar.php?id=' . (int) $evaluation['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-unlock me-1"></i>Reabrir</a>
        <?php elseif (can_evaluate_evaluation($evaluation) && $evaluation['estado'] !== 'completado'): ?>
            <a href="<?= url('evaluar.php?id=' . (int) $evaluation['id']) ?>" class="btn btn-sm btn-primary"><i class="bi bi-pencil-square me-1"></i>Evaluar</a>
        <?php endif; ?>
    </div>
</div>

<div class="print-only report-print-head">
    <div class="report-print-title">INFORME DE EVALUACIÓN DE DESEMPEÑO</div>
    <div class="report-print-subtitle"><?= e($evaluation['ciclo_nombre']) ?> · <?= e($evaluation['area_nombre'] ?: 'Sin área') ?></div>

    <div class="report-print-grid">
        <div class="report-print-person">
            <div class="report-print-label">Datos del usuario</div>
            <div class="report-print-name"><?= e($evaluation['evaluado_nombre']) ?></div>
            <div class="report-print-meta">Documento: <?= e($evaluation['documento']) ?></div>
            <div class="report-print-meta">Cargo: <?= e($evaluation['cargo'] ?: role_label($evaluation['evaluado_rol'])) ?></div>
            <div class="report-print-meta">Área: <?= e($evaluation['area_nombre'] ?: 'Sin área') ?></div>
            <div class="report-print-meta">Evaluador: <?= e($evaluation['evaluador_nombre'] ?: 'Sin asignar') ?></div>
        </div>
        <div class="report-print-result">
            <div class="report-print-label">Resultado final de la evaluación</div>
            <div class="report-print-score"><?= $final !== null ? number_format((float) $final, 1) . '%' : '—' ?></div>
            <div class="report-print-level"><?= e(score_label($final !== null ? (float) $final : null)) ?></div>
        </div>
    </div>
</div>

<div class="eval-hero no-print">
    <div class="eval-hero-inner">
        <div class="eval-hero-person">
            <span class="avatar avatar-lg" style="background:rgba(255,255,255,.18)"><?= e(initials($evaluation['evaluado_nombre'])) ?></span>
            <div>
                <h2><?= e($evaluation['evaluado_nombre']) ?></h2>
                <p><?= e($evaluation['cargo'] ?: role_label($evaluation['evaluado_rol'])) ?> · <?= e($evaluation['area_nombre'] ?: 'Sin área') ?></p>
                <p class="mt-1">
                    <i class="bi bi-hash"></i> <?= e($evaluation['documento']) ?> ·
                    <i class="bi bi-person-check ms-1"></i> <?= e($evaluation['evaluador_nombre'] ?: 'Sin evaluador') ?> ·
                    <?= e($evaluation['ciclo_nombre']) ?>
                </p>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <div class="score-ring" style="--score:<?= (float) ($final ?? 0) ?>;--ring-color:<?= $ringColor ?>;background:conic-gradient(<?= $ringColor ?> calc(<?= (float) ($final ?? 0) ?> * 1%), rgba(255,255,255,.18) 0)">
                <div class="score-ring-value" style="color:#fff"><?= $final !== null ? number_format((float) $final, 0) : '—' ?><small style="color:#c7d2fe">%</small></div>
            </div>
            <div>
                <div style="color:#c7d2fe;font-size:.72rem;text-transform:uppercase;letter-spacing:.08em;font-weight:700">Resultado final</div>
                <div style="font-size:1.2rem;font-weight:800"><?= e(score_label($final !== null ? (float) $final : null)) ?></div>
                <div class="mt-1"><?= evaluation_status_badge($evaluation['estado']) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="no-print">
    <?= grading_scale_legend() ?>
</div>

<div class="result-summary mb-3 no-print">
    <div class="result-metric">
        <div>
            <div class="label">Autoevaluación</div>
            <div class="value"><?= $scores['self'] !== null ? number_format((float) $scores['self'], 1) . '%' : '—' ?></div>
        </div>
        <div class="desc"><?= $scores['self_answered'] ?> de <?= $scores['applicable'] ?> preguntas · referencia</div>
    </div>
    <div class="result-metric">
        <div>
            <div class="label">Evaluación del jefe</div>
            <div class="value"><?= $scores['boss'] !== null ? number_format((float) $scores['boss'], 1) . '%' : '—' ?></div>
        </div>
        <div class="desc"><?= $scores['boss_answered'] ?> de <?= $scores['applicable'] ?> preguntas</div>
    </div>
    <div class="result-metric">
        <div>
            <div class="label">Resultado final</div>
            <div class="value" style="color:var(--bs-<?= score_color($final !== null ? (float) $final : null) ?>)"><?= $final !== null ? number_format((float) $final, 1) . '%' : '—' ?></div>
        </div>
        <div class="desc">Calificación del evaluador</div>
    </div>
</div>

<div class="row g-3 no-print">
    <div class="col-lg-5">
        <div class="panel h-100">
            <div class="panel-head">
                <div>
                    <h3><i class="bi bi-layers"></i>Resultado por categoría</h3>
                    <p>Comparativo entre autoevaluación y jefe</p>
                </div>
            </div>
            <div class="panel-body">
                <?php if (!$scores['categories']): ?>
                    <div class="empty-state py-4"><p class="mb-0">Sin categorías calificadas.</p></div>
                <?php else: ?>
                    <?php foreach ($scores['categories'] as $cat): ?>
                        <div class="category-score-row">
                            <div class="category-score-head">
                                <span class="name"><?= e($cat['nombre']) ?></span>
                                <span class="value">
                                    <?= $cat['final'] !== null ? number_format((float) $cat['final'], 1) . '%' : '—' ?>
                                </span>
                            </div>
                            <div class="score-bar mb-2 <?= $cat['final'] !== null ? 'bg-' . score_color((float) $cat['final']) : '' ?>">
                                <span style="width:<?= (float) ($cat['final'] ?? 0) ?>%"></span>
                            </div>
                            <div class="d-flex justify-content-between fs-8 text-muted-2">
                                <span>Auto: <strong><?= $cat['self'] !== null ? number_format((float) $cat['self'], 1) . '%' : '—' ?></strong></span>
                                <span>Jefe: <strong><?= $cat['boss'] !== null ? number_format((float) $cat['boss'], 1) . '%' : '—' ?></strong></span>
                                <span><?= $cat['applicable'] ?> preguntas</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="panel h-100">
            <div class="panel-head">
                <div>
                    <h3><i class="bi bi-info-circle"></i>Resumen de la evaluación</h3>
                    <p>Datos generales del proceso</p>
                </div>
            </div>
            <div class="panel-body">
                <div class="row g-3">
                    <div class="col-sm-6">
                        <div class="label fs-8 text-muted-2 text-uppercase fw-bold">Ciclo</div>
                        <div class="fw-semibold"><?= e($evaluation['ciclo_nombre']) ?></div>
                        <div class="fs-8 text-muted-2"><?= fecha($evaluation['fecha_inicio']) ?> — <?= fecha($evaluation['fecha_fin']) ?></div>
                    </div>
                    <div class="col-sm-6">
                        <div class="label fs-8 text-muted-2 text-uppercase fw-bold">Rol del evaluado</div>
                        <div><?= role_badge($evaluation['evaluado_rol']) ?></div>
                    </div>
                    <div class="col-sm-6">
                        <div class="label fs-8 text-muted-2 text-uppercase fw-bold">Evaluador asignado</div>
                        <div class="fw-semibold"><?= e($evaluation['evaluador_nombre'] ?: 'Sin asignar') ?></div>
                        <div class="fs-8 text-muted-2"><?= $evaluation['evaluador_rol'] ? e(role_label($evaluation['evaluador_rol'])) : '' ?></div>
                    </div>
                    <div class="col-sm-6">
                        <div class="label fs-8 text-muted-2 text-uppercase fw-bold">Fechas</div>
                        <div class="fs-7">Autoevaluación: <strong><?= fecha_hora($evaluation['self_completed_at']) ?></strong></div>
                        <div class="fs-7">Evaluación jefe: <strong><?= fecha_hora($evaluation['boss_completed_at']) ?></strong></div>
                    </div>
                    <div class="col-12">
                        <div class="divider my-1"></div>
                        <div class="label fs-8 text-muted-2 text-uppercase fw-bold mb-1">Observaciones generales</div>
                        <?php if ($evaluation['observaciones_generales']): ?>
                            <div class="comment-box"><?= nl2br(e($evaluation['observaciones_generales'])) ?></div>
                        <?php else: ?>
                            <p class="text-muted-2 fs-7 mb-0">Sin observaciones generales registradas.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="panel mt-3" id="indicadores-area">
    <div class="panel-head">
        <div>
            <h3><i class="bi bi-diagram-3"></i>CRITERIO V: INDICADORES POR AREA</h3>
            <p>Área evaluada: <?= e($evaluation['area_nombre'] ?: 'Sin área') ?></p>
        </div>
    </div>
    <div class="panel-body-tight">
        <?php if (!$indicatorRows): ?>
            <div class="report-empty">Sin indicadores por área registrados.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-app" style="min-width:720px">
                    <thead>
                        <tr>
                            <th style="width:24%">CRITERIO V: INDICADORES POR AREA</th>
                            <th style="width:20%">META</th>
                            <th style="width:20%">EVALUACION</th>
                            <th>OBSERVACION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($indicatorRows as $ind): ?>
                            <tr>
                                <td class="fs-7"><?= $ind['criterio'] !== '' && $ind['criterio'] !== null ? nl2br(e($ind['criterio'])) : '—' ?></td>
                                <td class="fs-7"><?= $ind['meta'] !== '' && $ind['meta'] !== null ? nl2br(e($ind['meta'])) : '—' ?></td>
                                <td class="fs-7"><?= $ind['evaluacion'] !== '' && $ind['evaluacion'] !== null ? nl2br(e($ind['evaluacion'])) : '—' ?></td>
                                <td class="fs-7"><?= $ind['observacion'] !== '' && $ind['observacion'] !== null ? nl2br(e($ind['observacion'])) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="panel mt-3" id="acciones-mejora">
    <div class="panel-head">
        <div>
            <h3><i class="bi bi-lightbulb"></i>ACCIONES PARA MEJORAR EL DESEMPEÑO</h3>
            <p>Acciones propuestas por el evaluado y definidas por el evaluador</p>
        </div>
    </div>
    <div class="panel-body-tight">
        <?php if (!$selfActions && !$bossActions): ?>
            <div class="report-empty">Sin acciones de mejora registradas.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-app" style="min-width:620px">
                    <thead>
                        <tr>
                            <th style="width:130px">Origen</th>
                            <th>Acción para mejorar el desempeño</th>
                            <th style="width:220px">Fecha de seguimiento / cumplimiento</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($selfActions as $action): ?>
                            <tr>
                                <td><span class="badge badge-soft bg-secondary">Evaluado</span></td>
                                <td class="fs-7"><?= nl2br(e($action['accion'])) ?></td>
                                <td class="fs-7 text-muted-2"><?= $action['fecha_seguimiento'] ? fecha($action['fecha_seguimiento']) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php foreach ($bossActions as $action): ?>
                            <tr>
                                <td><span class="badge badge-soft bg-primary">Evaluador</span></td>
                                <td class="fs-7"><?= nl2br(e($action['accion'])) ?></td>
                                <td class="fs-7 text-muted-2"><?= $action['fecha_seguimiento'] ? fecha($action['fecha_seguimiento']) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="panel mt-3 no-print">
    <div class="panel-head">
        <div>
            <h3><i class="bi bi-list-check"></i>Detalle por pregunta</h3>
            <p>Calificación de cada ítem del cuestionario</p>
        </div>
    </div>
    <div class="panel-body-tight">
        <?php if (!$grouped): ?>
            <div class="empty-state"><p class="mb-0">No hay respuestas registradas.</p></div>
        <?php else: ?>
            <?php foreach ($grouped as $group): ?>
                <div class="px-3 pt-3 pb-2 bg-brand-soft border-bottom">
                    <h4 class="fs-7 fw-bold text-uppercase text-muted-2 mb-0" style="letter-spacing:.05em"><?= e($group['nombre']) ?></h4>
                </div>
                <div class="table-wrap">
                    <table class="table table-app" style="min-width:640px">
                        <thead>
                            <tr>
                                <th style="width:45%">Pregunta</th>
                                <th>Auto</th>
                                <th>Jefe</th>
                                <th>Observación</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($group['questions'] as $q): ?>
                                <?php
                                $a = $answers[(int) $q['id']];
                                $max = max(1, (int) $q['escala_max']);
                                $aplica = (int) $a['aplica'] === 1;
                                ?>
                                <tr>
                                    <td>
                                        <div class="fs-7" style="color:#334155"><?= e($q['texto']) ?></div>
                                        <?php if (!$aplica): ?>
                                            <span class="badge badge-soft bg-secondary mt-1">No aplica</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($aplica && $a['self_score'] !== null): ?>
                                            <span class="badge badge-soft bg-<?= score_color(score_percent($a['self_score'], $max)) ?>"><?= number_format((float) score_percent($a['self_score'], $max), 1) ?>%</span>
                                        <?php else: ?>
                                            <span class="text-muted fs-8">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($aplica && $a['boss_score'] !== null): ?>
                                            <span class="badge badge-soft bg-<?= score_color(score_percent($a['boss_score'], $max)) ?>"><?= number_format((float) score_percent($a['boss_score'], $max), 1) ?>%</span>
                                        <?php else: ?>
                                            <span class="text-muted fs-8">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fs-7 text-muted-2" style="max-width:260px">
                                        <?= $a['observacion'] ? nl2br(e($a['observacion'])) : '<span class="text-muted fs-8">—</span>' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="panel mt-3" id="firmas-informe">
    <div class="panel-head">
        <div>
            <h3><i class="bi bi-vector-pen"></i>Firmas</h3>
            <p>Constancia de participación en la evaluación de desempeño</p>
        </div>
    </div>
    <div class="panel-body">
        <div class="signature-grid">
            <div class="signature-box">
                <div class="signature-role">Persona evaluada</div>
                <div class="signature-name"><?= e($evaluation['evaluado_nombre']) ?></div>
                <div class="signature-meta">Doc. <?= e($evaluation['documento']) ?> · <?= e($evaluation['cargo'] ?: role_label($evaluation['evaluado_rol'])) ?></div>
                <?php if ($evaluation['area_nombre']): ?>
                    <div class="signature-meta"><?= e($evaluation['area_nombre']) ?></div>
                <?php endif; ?>
                <div class="signature-line mt-4"></div>
                <div class="signature-caption">Firma del evaluado</div>
            </div>
            <div class="signature-box">
                <div class="signature-role">Evaluador</div>
                <div class="signature-name"><?= e($evaluation['evaluador_nombre'] ?: 'Sin asignar') ?></div>
                <div class="signature-meta"><?= $evaluation['evaluador_rol'] ? e(role_label($evaluation['evaluador_rol'])) : '—' ?></div>
                <div class="signature-meta">Ciclo: <?= e($evaluation['ciclo_nombre']) ?></div>
                <div class="signature-line mt-4"></div>
                <div class="signature-caption">Firma del evaluador</div>
            </div>
        </div>
    </div>
</div>

<?php
$inlineScript = '';
if ($autoPrint) {
    $inlineScript = <<<JS
(function () {
    function launchPrint() {
        setTimeout(function () { window.print(); }, 350);
    }
    if (document.readyState === 'complete') {
        launchPrint();
    } else {
        window.addEventListener('load', launchPrint);
    }
})();
JS;
}

include __DIR__ . '/includes/layout/footer.php'; ?>
