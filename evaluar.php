<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_login();

if (!is_evaluator()) {
    redirect('mi-evaluacion.php');
}

$me = auth_user();
$evaluationId = int_val($_GET['id'] ?? $_POST['id'] ?? 0);
$evaluation = $evaluationId ? evaluation_by_id($evaluationId) : null;

if (!$evaluation) {
    flash('danger', 'La evaluación solicitada no existe.');
    redirect('evaluaciones.php');
}

if (!can_evaluate_evaluation($evaluation)) {
    if (can_view_evaluation($evaluation)) {
        flash('info', 'No tienes asignada esta evaluación, pero puedes consultar el resultado.');
        redirect('resultado.php?id=' . $evaluationId);
    }
    flash('danger', 'No tienes permisos para evaluar a esta persona.');
    redirect('evaluaciones.php');
}

ensure_answers($evaluationId);

$cycle = cycle_by_id((int) $evaluation['cycle_id']);
$canEdit = $evaluation['estado'] !== 'completado'
    && $cycle
    && $cycle['estado'] !== 'cerrado';

$isBackupEvaluator = (int) ($evaluation['evaluador_id'] ?? 0) !== (int) $me['id'] && $me['rol'] !== 'admin';

// Reabrir evaluación (solo administrador)
if (is_post() && post_str('accion') === 'reabrir') {
    if (!is_admin()) {
        flash('danger', 'Solo el administrador puede reabrir una evaluación.');
        redirect('evaluar.php?id=' . $evaluationId);
    }
    if (!$cycle || $cycle['estado'] === 'cerrado') {
        flash('warning', 'El ciclo está cerrado. Actívalo o edítalo antes de reabrir la evaluación.');
        redirect('evaluar.php?id=' . $evaluationId);
    }
    $newState = !empty($evaluation['self_completed_at']) ? 'autoevaluado' : 'pendiente';
    db_exec("UPDATE evaluations SET estado = ?, boss_completed_at = NULL WHERE id = ?", [$newState, $evaluationId]);
    log_action('evaluacion_reabierta', 'Evaluación #' . $evaluationId);
    flash('success', 'La evaluación se reabrió. Ya puedes editarla.');
    redirect('evaluar.php?id=' . $evaluationId);
}

// Acciones de mejora del evaluador: solo se editan cuando la evaluación está finalizada.
$actionsEditable = $evaluation['estado'] === 'completado'
    && $cycle
    && $cycle['estado'] !== 'cerrado';

if (is_post() && post_str('accion') === 'guardar_acciones') {
    if (!$actionsEditable) {
        flash('warning', 'Las acciones de mejora se registran cuando la evaluación está finalizada.');
        redirect('evaluar.php?id=' . $evaluationId);
    }
    $actionRows = improvement_actions_from_post($_POST);
    db()->beginTransaction();
    try {
        write_improvement_actions($evaluationId, 'jefe', $actionRows, (int) $me['id']);
        db()->commit();
        log_action('acciones_mejora_guardadas', 'Evaluación #' . $evaluationId);
        flash('success', 'Acciones para mejorar el desempeño guardadas correctamente.');
        redirect('evaluar.php?id=' . $evaluationId);
    } catch (Throwable $e) {
        db()->rollBack();
        flash('danger', 'No se pudieron guardar las acciones de mejora. Inténtalo de nuevo.');
        redirect('evaluar.php?id=' . $evaluationId);
    }
}

$cycleId = (int) $evaluation['cycle_id'];
$questions = questions_with_categories(true, $cycleId);
$answers = answers_for_evaluation($evaluationId);
$categoriesMap = categories_map($cycleId, true);

$errors = [];

$indicatorRows = indicators_for_evaluation($evaluationId);
$selfActions = improvement_actions_for_evaluation($evaluationId, 'autoevaluacion');
$bossActions = improvement_actions_for_evaluation($evaluationId, 'jefe');

if (is_post() && post_str('accion') !== 'reabrir') {
    $action = post_str('accion', 'borrador');

    if (!$canEdit) {
        flash('warning', 'Esta evaluación ya está cerrada y no puede modificarse.');
        redirect('evaluar.php?id=' . $evaluationId);
    }

    $hasIndicatorsField = array_key_exists('indicadores_present', $_POST);
    $postedIndicators = $hasIndicatorsField ? indicators_from_post($_POST) : $indicatorRows;

    $postedApplica = is_array($_POST['aplica'] ?? null) ? $_POST['aplica'] : [];
    $postedScores = is_array($_POST['boss_score'] ?? null) ? $_POST['boss_score'] : [];
    $postedObs = is_array($_POST['observacion'] ?? null) ? $_POST['observacion'] : [];

    $newAnswers = [];
    $answered = 0;
    $applicableCount = 0;

    foreach ($answers as $qid => $answer) {
        $question = null;
        foreach ($questions as $q) {
            if ((int) $q['id'] === $qid) {
                $question = $q;
                break;
            }
        }
        if (!$question) {
            continue;
        }

        $max = max(1, (int) $question['escala_max']);
        $aplica = isset($postedApplica[$qid]) ? 1 : 0;
        $rawScore = $postedScores[$qid] ?? '';
        $score = null;
        $displayScore = null;

        if ($aplica === 1) {
            $applicableCount++;
            if ($rawScore !== '' && is_numeric($rawScore)) {
                $scoreInt = (int) $rawScore;
                $displayScore = $scoreInt;
                if ($scoreInt < 0 || $scoreInt > $max) {
                    $errors[] = 'Uno de los puntajes está fuera de la escala permitida (0 a ' . $max . ').';
                } else {
                    $score = $scoreInt;
                    $answered++;
                }
            }
        }

        $observation = isset($postedObs[$qid]) ? trim((string) $postedObs[$qid]) : '';

        $newAnswers[$qid] = array_merge($answer, [
            'aplica' => $aplica,
            'boss_score' => $score ?? $displayScore,
            'observacion' => $observation !== '' ? $observation : null,
        ]);
    }

    if ($action === 'finalizar') {
        if ($applicableCount === 0) {
            $errors[] = 'Debes marcar al menos una pregunta como aplicable.';
        }
        if ($answered < $applicableCount && !$errors) {
            $errors[] = 'Faltan preguntas por calificar. Completa todos los puntajes antes de finalizar la evaluación.';
        }
    }

    $generalObservation = trim((string) ($_POST['observaciones_generales'] ?? ''));

    if ($generalObservation !== '') {
        $evaluation['observaciones_generales'] = $generalObservation;
    }

    if (!$errors) {
        $stmt = db()->prepare(
            "UPDATE answers SET aplica = ?, boss_score = ?, observacion = ? WHERE evaluation_id = ? AND question_id = ?"
        );

        db()->beginTransaction();
        try {
            foreach ($newAnswers as $qid => $a) {
                $stmt->execute([
                    $a['aplica'],
                    $a['boss_score'],
                    $a['observacion'],
                    $evaluationId,
                    $qid,
                ]);
            }

            if ($hasIndicatorsField) {
                write_evaluation_indicators($evaluationId, $postedIndicators, (int) $me['id']);
            }

            if ($action === 'finalizar') {
                db_exec(
                    "UPDATE evaluations SET estado = 'completado', boss_completed_at = NOW(), observaciones_generales = ? WHERE id = ?",
                    [$generalObservation !== '' ? $generalObservation : null, $evaluationId]
                );
            } else {
                db_exec(
                    "UPDATE evaluations SET observaciones_generales = ? WHERE id = ?",
                    [$generalObservation !== '' ? $generalObservation : null, $evaluationId]
                );
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            $errors[] = 'No se pudo guardar la evaluación. Inténtalo de nuevo.';
        }

        if (!$errors) {
            log_action(
                $action === 'finalizar' ? 'evaluacion_finalizada' : 'evaluacion_borrador',
                'Evaluación #' . $evaluationId . ' de ' . $evaluation['evaluado_nombre']
            );
            flash('success', $action === 'finalizar'
                ? '¡Evaluación finalizada! Ya puedes consultar el resultado consolidado.'
                : 'Borrador de evaluación guardado.');
            redirect('evaluar.php?id=' . $evaluationId);
        }
    }

    // Conservar valores enviados si hubo errores
    $answers = $newAnswers;
    $indicatorRows = $postedIndicators;
}

$evaluation = evaluation_by_id($evaluationId) ?? $evaluation;
if (is_post() && isset($generalObservation)) {
    $evaluation['observaciones_generales'] = $generalObservation;
}
$scores = compute_scores($answers, questions_map(false, $cycleId), $categoriesMap);

// Agrupar por categoría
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

$answeredCount = 0;
$applicableCount = 0;
foreach ($answers as $a) {
    if ((int) $a['aplica'] === 1) {
        $applicableCount++;
        if ($a['boss_score'] !== null && $a['boss_score'] !== '') {
            $answeredCount++;
        }
    }
}

$pageTitle = 'Evaluar a ' . $evaluation['evaluado_nombre'];
$pageSubtitle = $evaluation['ciclo_nombre'] . ' · ' . ($evaluation['area_nombre'] ?: 'Sin área');
$activeNav = 'evaluaciones';

include __DIR__ . '/includes/layout/header.php';
?>

<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="<?= url('evaluaciones.php') ?>" class="btn btn-sm btn-light"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    <a href="<?= url('resultado.php?id=' . (int) $evaluation['id']) ?>" class="btn btn-sm btn-light"><i class="bi bi-bar-chart-line me-1"></i>Ver informe</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisa la información:</strong>
        <ul class="mb-0 mt-1 ps-3">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?= grading_scale_legend() ?>

<div class="eval-hero">
    <div class="eval-hero-inner">
        <div class="eval-hero-person">
            <span class="avatar avatar-lg" style="background:rgba(255,255,255,.18)"><?= e(initials($evaluation['evaluado_nombre'])) ?></span>
            <div>
                <h2><?= e($evaluation['evaluado_nombre']) ?></h2>
                <p><?= e($evaluation['cargo'] ?: role_label($evaluation['evaluado_rol'])) ?> · <?= e($evaluation['area_nombre'] ?: 'Sin área') ?></p>
                <p class="mt-1"><i class="bi bi-hash"></i> Doc. <?= e($evaluation['documento']) ?> · <i class="bi bi-person-check ms-1"></i> Evaluador: <?= e($evaluation['evaluador_nombre'] ?: 'Sin asignar') ?></p>
            </div>
        </div>
        <div class="eval-hero-stats">
            <div class="eval-hero-stat">
                <span>Autoevaluación</span>
                <strong><?= $scores['self'] !== null ? number_format($scores['self'], 1) . '%' : '—' ?></strong>
            </div>
            <div class="eval-hero-stat">
                <span>Mi calificación</span>
                <strong><?= $scores['boss'] !== null ? number_format($scores['boss'], 1) . '%' : '—' ?></strong>
            </div>
            <div class="eval-hero-stat">
                <span>Resultado final</span>
                <strong><?= $scores['final'] !== null ? number_format($scores['final'], 1) . '%' : '—' ?></strong>
            </div>
            <div class="eval-hero-stat">
                <span>Estado</span>
                <strong style="font-size:.9rem"><?= e(evaluation_status_short($evaluation['estado'])) ?></strong>
            </div>
        </div>
    </div>
</div>

<?php if ($isBackupEvaluator): ?>
    <div class="alert alert-info d-flex gap-2 align-items-start">
        <i class="bi bi-people-fill mt-1"></i>
        <div>
            La evaluación está asignada a <strong><?= e($evaluation['evaluador_nombre'] ?: 'otro evaluador') ?></strong>.
            Como jefe del área puedes apoyar el registro de la calificación.
        </div>
    </div>
<?php endif; ?>

<?php if ($evaluation['estado'] === 'pendiente'): ?>
    <div class="alert alert-warning d-flex gap-2 align-items-start">
        <i class="bi bi-hourglass-split mt-1"></i>
        <div>
            <strong>La persona aún no ha enviado su autoevaluación.</strong>
            Puedes calificar de todas formas; cuando la envíe, sus respuestas aparecerán aquí como referencia.
        </div>
    </div>
<?php endif; ?>

<?php if ($evaluation['estado'] === 'completado'): ?>
    <div class="alert alert-success d-flex gap-2 align-items-start justify-content-between flex-wrap">
        <div class="d-flex gap-2">
            <i class="bi bi-check-circle-fill mt-1"></i>
            <div>
                <strong>Evaluación completada el <?= fecha_hora($evaluation['boss_completed_at']) ?>.</strong>
                Las calificaciones y observaciones se encuentran en modo de solo lectura.
                <a href="<?= url('resultado.php?id=' . (int) $evaluation['id']) ?>" class="fw-semibold">Ver informe completo</a>
            </div>
        </div>
        <?php if (is_admin()): ?>
            <form method="post" class="d-inline" data-confirm="¿Reabrir esta evaluación para editarla?">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $evaluation['id'] ?>">
                <button type="submit" name="accion" value="reabrir" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-unlock me-1"></i>Reabrir evaluación
                </button>
            </form>
        <?php endif; ?>
    </div>
<?php elseif (!$canEdit): ?>
    <div class="alert alert-warning">
        <i class="bi bi-lock-fill me-1"></i>
        El ciclo de evaluación está cerrado, por lo que no es posible modificar las calificaciones.
    </div>
<?php endif; ?>

<?php if ($canEdit): ?>
<form method="post" id="bossForm" data-single-submit>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $evaluation['id'] ?>">
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2">
        <?php $i = 1; foreach ($grouped as $catId => $group): ?>
            <a href="#cat-<?= (int) $catId ?>" class="btn btn-sm btn-light"><?= $i++ ?>. <?= e($group['nombre']) ?></a>
        <?php endforeach; ?>
    </div>
    <span class="small text-muted-2"><i class="bi bi-info-circle me-1"></i>Compara la autoevaluación con tu calificación y agrega observaciones donde lo consideres.</span>
</div>

<?php $num = 1; foreach ($grouped as $catId => $group): ?>
    <div class="category-block" id="cat-<?= (int) $catId ?>">
        <div class="category-head">
            <span class="category-num"><?= $num ?></span>
            <div>
                <h4><?= e($group['nombre']) ?></h4>
                <p><?= count($group['questions']) ?> preguntas</p>
            </div>
        </div>
        <div class="category-body">
            <?php foreach ($group['questions'] as $q): ?>
                <?php
                $qid = (int) $q['id'];
                $a = $answers[$qid];
                $aplica = (int) $a['aplica'] === 1;
                $max = max(1, (int) $q['escala_max']);
                $selfScore = $a['self_score'];
                $bossScore = $a['boss_score'];
                ?>
                <div class="question-row eval-boss<?= $aplica ? '' : ' not-applicable' ?>">
                    <div>
                        <div class="question-text"><?= e($q['texto']) ?></div>
                        <?php if ($q['ayuda']): ?>
                            <div class="question-help"><?= e($q['ayuda']) ?></div>
                        <?php endif; ?>
                        <div class="question-meta">
                            <label class="applicability">
                                <input type="checkbox" class="form-check-input js-applicable"
                                       name="aplica[<?= $qid ?>]" value="1" <?= $canEdit ? '' : 'disabled' ?>
                                       <?= $aplica ? 'checked' : '' ?>>
                                Aplica
                            </label>
                            <span class="self-score-display<?= $selfScore === null ? ' empty' : '' ?>">
                                <i class="bi bi-person"></i>
                                Auto: <?= $selfScore !== null ? number_format((float) score_percent($selfScore, $max), 0) . '%' : 'sin respuesta' ?>
                            </span>
                            <?php if (!$aplica): ?>
                                <span class="badge badge-soft bg-secondary js-na-badge">No aplica</span>
                            <?php else: ?>
                                <span class="badge badge-soft bg-secondary js-na-badge d-none">No aplica</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!$canEdit && $a['observacion']): ?>
                            <div class="comment-box mt-2"><strong>Observación:</strong> <?= nl2br(e($a['observacion'])) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="question-inputs">
                        <?php if ($canEdit): ?>
                            <?= score_input_html('boss_score[' . $qid . ']', $max, $bossScore, 'Calificación del jefe') ?>
                            <textarea name="observacion[<?= $qid ?>]" rows="2" class="form-control form-control-sm js-observation"
                                      placeholder="Observación (opcional)"><?= e($a['observacion'] ?? '') ?></textarea>
                        <?php else: ?>
                            <div class="text-end">
                                <span class="badge badge-soft bg-<?= score_color(score_percent($bossScore, $max)) ?>" style="font-size:.9rem">
                                    Jefe: <?= $bossScore !== null ? number_format((float) score_percent($bossScore, $max), 0) . '%' : 'Sin calificar' ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php $num++; endforeach; ?>

<div class="panel mb-3" id="indicadores-area">
    <div class="panel-head">
        <div>
            <h3><i class="bi bi-diagram-3"></i>CRITERIO V: INDICADORES POR AREA</h3>
            <p>Área evaluada: <?= e($evaluation['area_nombre'] ?: 'Sin área') ?><?= $canEdit ? ' · Agrega los criterios, metas, evaluación y observaciones que consideres.' : ' · Indicadores registrados por el evaluador.' ?></p>
        </div>
        <?php if ($canEdit): ?>
            <button type="button" class="btn btn-sm btn-light" data-add-row="#indicatorRows" data-row-template="#indicatorRowTemplate">
                <i class="bi bi-plus-lg me-1"></i>Agregar criterio
            </button>
        <?php endif; ?>
    </div>
    <div class="panel-body-tight">
        <?php if ($canEdit): ?>
            <input type="hidden" name="indicadores_present" value="1">
        <?php endif; ?>
        <?php if (!$indicatorRows && !$canEdit): ?>
            <div class="report-empty">Sin indicadores por área registrados.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-app dynamic-table" style="min-width:820px">
                    <thead>
                        <tr>
                            <th style="width:24%">CRITERIO V: INDICADORES POR AREA</th>
                            <th style="width:18%">META</th>
                            <th style="width:18%">EVALUACION</th>
                            <th>OBSERVACION</th>
                            <?php if ($canEdit): ?><th class="row-actions"></th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="indicatorRows">
                        <?php if ($canEdit): ?>
                            <?php
                            $rows = $indicatorRows ?: [['criterio' => '', 'meta' => '', 'evaluacion' => '', 'observacion' => '']];
                            foreach ($rows as $ind):
                            ?>
                                <tr>
                                    <td><textarea name="ind_criterio[]" rows="2" class="form-control form-control-sm" placeholder="Criterio o indicador por área"><?= e($ind['criterio'] ?? '') ?></textarea></td>
                                    <td><textarea name="ind_meta[]" rows="2" class="form-control form-control-sm" placeholder="Meta"><?= e($ind['meta'] ?? '') ?></textarea></td>
                                    <td><textarea name="ind_evaluacion[]" rows="2" class="form-control form-control-sm" placeholder="Evaluación"><?= e($ind['evaluacion'] ?? '') ?></textarea></td>
                                    <td><textarea name="ind_observacion[]" rows="2" class="form-control form-control-sm" placeholder="Observación"><?= e($ind['observacion'] ?? '') ?></textarea></td>
                                    <td class="row-actions">
                                        <button type="button" class="btn btn-sm btn-light text-danger js-remove-row" title="Quitar fila"><i class="bi bi-x-lg"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <?php foreach ($indicatorRows as $ind): ?>
                                <tr>
                                    <td class="fs-7"><?= $ind['criterio'] !== '' && $ind['criterio'] !== null ? nl2br(e($ind['criterio'])) : '—' ?></td>
                                    <td class="fs-7"><?= $ind['meta'] !== '' && $ind['meta'] !== null ? nl2br(e($ind['meta'])) : '—' ?></td>
                                    <td class="fs-7"><?= $ind['evaluacion'] !== '' && $ind['evaluacion'] !== null ? nl2br(e($ind['evaluacion'])) : '—' ?></td>
                                    <td class="fs-7"><?= $ind['observacion'] !== '' && $ind['observacion'] !== null ? nl2br(e($ind['observacion'])) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canEdit): ?>
<template id="indicatorRowTemplate">
    <tr>
        <td><textarea name="ind_criterio[]" rows="2" class="form-control form-control-sm" placeholder="Criterio o indicador por área"></textarea></td>
        <td><textarea name="ind_meta[]" rows="2" class="form-control form-control-sm" placeholder="Meta"></textarea></td>
        <td><textarea name="ind_evaluacion[]" rows="2" class="form-control form-control-sm" placeholder="Evaluación"></textarea></td>
        <td><textarea name="ind_observacion[]" rows="2" class="form-control form-control-sm" placeholder="Observación"></textarea></td>
        <td class="row-actions">
            <button type="button" class="btn btn-sm btn-light text-danger js-remove-row" title="Quitar fila"><i class="bi bi-x-lg"></i></button>
        </td>
    </tr>
</template>
<?php endif; ?>

<div class="panel">
    <div class="panel-head">
        <h3><i class="bi bi-chat-left-text"></i>Observaciones generales</h3>
    </div>
    <div class="panel-body">
        <textarea name="observaciones_generales" rows="4" class="form-control"
                  placeholder="Escribe una apreciación general del desempeño, fortalezas y oportunidades de mejora…"
                  <?= $canEdit ? '' : 'disabled' ?>><?= e($evaluation['observaciones_generales'] ?? '') ?></textarea>
        <div class="form-text mt-2">Estas observaciones serán visibles para la persona evaluada y el administrador.</div>
    </div>

    <?php if ($canEdit): ?>
        <div class="sticky-actions">
            <div class="me-auto small text-muted-2 d-flex align-items-center gap-2">
                <i class="bi bi-list-check"></i>
                <span><strong id="answeredCount"><?= $answeredCount ?></strong> de <strong id="applicableCount"><?= $applicableCount ?></strong> preguntas calificadas</span>
            </div>
            <button type="submit" name="accion" value="borrador" class="btn btn-light">
                <i class="bi bi-save me-1"></i>Guardar borrador
            </button>
            <button type="submit" name="accion" value="finalizar" class="btn btn-primary"
                    onclick="return confirm('¿Finalizar la evaluación? Después de finalizarla quedará en modo de solo lectura.');">
                <i class="bi bi-check2-circle me-1"></i>Finalizar evaluación
            </button>
        </div>
    <?php endif; ?>
</div>

<?php if ($canEdit): ?>
</form>
<?php endif; ?>

<?php if (!$canEdit): ?>
<div class="panel mt-3" id="acciones-mejora">
    <div class="panel-head">
        <div>
            <h3><i class="bi bi-lightbulb"></i>ACCIONES PARA MEJORAR EL DESEMPEÑO</h3>
            <p>Acciones y fechas de seguimiento o cumplimiento registradas en la evaluación.</p>
        </div>
        <?php if ($actionsEditable): ?>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#bossActionsModal">
                <i class="bi bi-plus-lg me-1"></i><?= $bossActions ? 'Editar acciones' : 'Agregar acciones' ?>
            </button>
        <?php endif; ?>
    </div>
    <div class="panel-body">
        <?php if ($selfActions): ?>
            <div class="subtable-title">Acciones propuestas por el evaluado (<?= e($evaluation['evaluado_nombre']) ?>)</div>
            <div class="table-wrap mb-3">
                <table class="table table-app" style="min-width:560px">
                    <thead>
                        <tr>
                            <th>Acción para mejorar el desempeño</th>
                            <th style="width:220px">Fecha de seguimiento / cumplimiento</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($selfActions as $selfAction): ?>
                            <tr>
                                <td class="fs-7"><?= nl2br(e($selfAction['accion'])) ?></td>
                                <td class="fs-7 text-muted-2"><?= $selfAction['fecha_seguimiento'] ? fecha($selfAction['fecha_seguimiento']) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($bossActions): ?>
            <div class="subtable-title">Acciones definidas por el evaluador</div>
            <div class="table-wrap">
                <table class="table table-app" style="min-width:560px">
                    <thead>
                        <tr>
                            <th>Acción para mejorar el desempeño</th>
                            <th style="width:220px">Fecha de seguimiento / cumplimiento</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bossActions as $bossAction): ?>
                            <tr>
                                <td class="fs-7"><?= nl2br(e($bossAction['accion'])) ?></td>
                                <td class="fs-7 text-muted-2"><?= $bossAction['fecha_seguimiento'] ? fecha($bossAction['fecha_seguimiento']) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif (!$selfActions): ?>
            <div class="report-empty">Sin acciones registradas por el evaluador.</div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($actionsEditable): ?>
<div class="modal fade" id="bossActionsModal" tabindex="-1" aria-labelledby="bossActionsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="post" class="modal-content" id="bossActionsForm">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $evaluation['id'] ?>">
            <input type="hidden" name="accion" value="guardar_acciones">
            <div class="modal-header">
                <h5 class="modal-title" id="bossActionsModalLabel">ACCIONES PARA MEJORAR EL DESEMPEÑO</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted-2">Escribe una o varias acciones definidas por el evaluador y la fecha de seguimiento o cumplimiento de cada una.</p>
                <div class="table-wrap">
                    <table class="table table-app dynamic-table is-compact" style="min-width:560px">
                        <thead>
                            <tr>
                                <th>Acción para mejorar el desempeño</th>
                                <th style="width:210px">Fecha de seguimiento / cumplimiento</th>
                                <th class="row-actions"></th>
                            </tr>
                        </thead>
                        <tbody id="bossActionRows">
                            <?php
                            $rows = $bossActions ?: [['accion' => '', 'fecha_seguimiento' => '']];
                            foreach ($rows as $bossAction):
                            ?>
                                <tr>
                                    <td>
                                        <textarea name="mejora_accion[]" rows="2" class="form-control form-control-sm" placeholder="Escribe la acción de mejora..."><?= e($bossAction['accion'] ?? '') ?></textarea>
                                    </td>
                                    <td>
                                        <input type="date" name="mejora_fecha[]" class="form-control form-control-sm"
                                               value="<?= e(!empty($bossAction['fecha_seguimiento']) ? substr((string) $bossAction['fecha_seguimiento'], 0, 10) : '') ?>">
                                    </td>
                                    <td class="row-actions">
                                        <button type="button" class="btn btn-sm btn-light text-danger js-remove-row" title="Quitar fila"><i class="bi bi-x-lg"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-sm btn-light" data-add-row="#bossActionRows" data-row-template="#bossActionTemplate">
                    <i class="bi bi-plus-lg me-1"></i>Agregar acción
                </button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Guardar acciones</button>
            </div>
        </form>
    </div>
</div>
<template id="bossActionTemplate">
    <tr>
        <td>
            <textarea name="mejora_accion[]" rows="2" class="form-control form-control-sm" placeholder="Escribe la acción de mejora..."></textarea>
        </td>
        <td>
            <input type="date" name="mejora_fecha[]" class="form-control form-control-sm" value="">
        </td>
        <td class="row-actions">
            <button type="button" class="btn btn-sm btn-light text-danger js-remove-row" title="Quitar fila"><i class="bi bi-x-lg"></i></button>
        </td>
    </tr>
</template>
<?php endif; ?>

<?php
$inlineScript = '';
if ($canEdit):
    $inlineScript = <<<JS
(function () {
    function updateProgress() {
        var rows = document.querySelectorAll('.question-row');
        var applicable = 0, answered = 0;
        rows.forEach(function (row) {
            var cb = row.querySelector('.js-applicable');
            var sel = row.querySelector('.js-score');
            if (cb && cb.checked) {
                applicable++;
                if (sel && sel.value !== '') answered++;
            }
        });
        var a = document.getElementById('answeredCount');
        var b = document.getElementById('applicableCount');
        if (a) a.textContent = answered;
        if (b) b.textContent = applicable;
    }
    document.addEventListener('change', function (e) {
        if (e.target.classList.contains('js-score') || e.target.classList.contains('js-applicable')) {
            updateProgress();
        }
    });
    updateProgress();
})();
JS;
endif;

include __DIR__ . '/includes/layout/footer.php';
