<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$me = auth_user();

$pageTitle = 'Mi evaluación';
$pageSubtitle = 'Diligencia tu autoevaluación de desempeño';
$activeNav = 'mi-evaluacion';

$cycle = active_cycle();
$evaluation = null;
$errors = [];
$answers = [];

if ($cycle) {
    $evaluation = evaluation_for_user_cycle((int) $me['id'], (int) $cycle['id']);
    if (!$evaluation) {
        $newId = ensure_evaluation((int) $me['id'], (int) $cycle['id']);
        if ($newId) {
            $evaluation = evaluation_by_id($newId);
        }
    }
    if ($evaluation) {
        ensure_answers((int) $evaluation['id']);
        $answers = answers_for_evaluation((int) $evaluation['id']);
    }
}

$questions = $cycle ? questions_with_categories(true, (int) $cycle['id']) : [];
$questionsById = [];
foreach ($questions as $q) {
    $questionsById[(int) $q['id']] = $q;
}

$canEdit = $evaluation
    && $evaluation['estado'] === 'pendiente'
    && ($cycle['estado'] ?? '') !== 'cerrado';

$actionsEditable = $evaluation
    && $evaluation['estado'] === 'autoevaluado'
    && ($cycle['estado'] ?? '') !== 'cerrado';

// Guardar acciones para mejorar el desempeño (modal posterior al envío)
if (is_post() && $evaluation && post_str('accion') === 'guardar_acciones') {
    if (!$actionsEditable) {
        flash('warning', 'Las acciones de mejora ya no pueden modificarse.');
        redirect('mi-evaluacion.php');
    }
    $actionRows = improvement_actions_from_post($_POST);
    db()->beginTransaction();
    try {
        write_improvement_actions((int) $evaluation['id'], 'autoevaluacion', $actionRows, (int) $me['id']);
        db()->commit();
        log_action('acciones_mejora_guardadas', 'Evaluación #' . (int) $evaluation['id']);
        flash('success', 'Acciones para mejorar el desempeño guardadas correctamente.');
        redirect('mi-evaluacion.php');
    } catch (Throwable $e) {
        db()->rollBack();
        flash('danger', 'No se pudieron guardar las acciones de mejora. Inténtalo de nuevo.');
        redirect('mi-evaluacion.php');
    }
}

// Procesar guardado / envío
if (is_post() && $evaluation && $cycle) {
    $accion = post_str('accion', 'borrador');

    if (!$canEdit) {
        flash('warning', 'Esta autoevaluación ya no puede modificarse.');
        redirect('mi-evaluacion.php');
    }

    $postedApplica = is_array($_POST['aplica'] ?? null) ? $_POST['aplica'] : [];
    $postedScores = is_array($_POST['self_score'] ?? null) ? $_POST['self_score'] : [];

    $newAnswers = [];
    $answered = 0;
    $applicableCount = 0;

    foreach ($answers as $qid => $answer) {
        $question = $questionsById[$qid] ?? null;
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

        $newAnswers[$qid] = [
            'question_id' => $qid,
            'aplica' => $aplica,
            'self_score' => $score ?? $displayScore,
            'boss_score' => $answer['boss_score'],
            'observacion' => $answer['observacion'],
        ];
    }

    if ($accion === 'enviar') {
        if ($applicableCount === 0) {
            $errors[] = 'Debes marcar al menos una pregunta como aplicable.';
        }
        if ($answered < $applicableCount && !$errors) {
            $errors[] = 'Faltan preguntas por calificar. Completa todos los puntajes de las preguntas aplicables antes de enviar.';
        }
    }

    if (!$errors) {
        $stmt = db()->prepare(
            "UPDATE answers SET aplica = ?, self_score = ? WHERE evaluation_id = ? AND question_id = ?"
        );
        db()->beginTransaction();
        try {
            foreach ($newAnswers as $qid => $a) {
                $stmt->execute([$a['aplica'], $a['self_score'], (int) $evaluation['id'], $qid]);
            }
            if ($accion === 'enviar') {
                db_exec(
                    "UPDATE evaluations SET estado = 'autoevaluado', self_completed_at = NOW() WHERE id = ?",
                    [(int) $evaluation['id']]
                );
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            $errors[] = 'No se pudo guardar la autoevaluación. Inténtalo de nuevo.';
        }

        if (!$errors) {
            log_action('autoevaluacion_' . ($accion === 'enviar' ? 'enviada' : 'borrador'), 'Evaluación #' . (int) $evaluation['id']);
            flash('success', $accion === 'enviar'
                ? '¡Autoevaluación enviada! Tu jefe ya puede revisarla y calificarte. Ahora registra tus acciones para mejorar el desempeño.'
                : 'Borrador guardado correctamente.');
            redirect('mi-evaluacion.php' . ($accion === 'enviar' ? '?acciones=1' : ''));
        }
    }

    // Si hay errores, mostrar los valores enviados
    foreach ($newAnswers as $qid => $a) {
        if (isset($answers[$qid])) {
            $answers[$qid] = array_merge($answers[$qid], $a);
        }
    }

    $evaluation = evaluation_by_id((int) $evaluation['id']);
}

$scores = $evaluation ? evaluation_scores((int) $evaluation['id']) : null;
$selfActions = $evaluation ? improvement_actions_for_evaluation((int) $evaluation['id'], 'autoevaluacion') : [];
$openActionsModal = $actionsEditable && get_str('acciones') === '1';

// Agrupar preguntas por categoría
$grouped = [];
foreach ($questions as $q) {
    $qid = (int) $q['id'];
    if (!isset($answers[$qid])) {
        continue;
    }
    $catId = (int) $q['category_id'];
    if (!isset($grouped[$catId])) {
        $grouped[$catId] = [
            'nombre' => $q['categoria'],
            'descripcion' => '',
            'questions' => [],
        ];
    }
    $grouped[$catId]['questions'][] = $q;
}

$answeredCount = 0;
$applicableCount = 0;
foreach ($answers as $qid => $a) {
    if ((int) $a['aplica'] === 1) {
        $applicableCount++;
        if ($a['self_score'] !== null && $a['self_score'] !== '') {
            $answeredCount++;
        }
    }
}

include __DIR__ . '/includes/layout/header.php';
?>

<?php if (!$cycle): ?>
    <div class="panel">
        <div class="empty-state">
            <div class="empty-icon"><i class="bi bi-calendar-x"></i></div>
            <h4>No hay un ciclo de evaluación activo</h4>
            <p>Aún no se ha abierto un período de evaluación. Te notificaremos cuando esté disponible.</p>
            <a href="<?= url('index.php') ?>" class="btn btn-light">Volver al panel</a>
        </div>
    </div>
<?php elseif (!$evaluation): ?>
    <div class="panel">
        <div class="empty-state">
            <div class="empty-icon"><i class="bi bi-clipboard-x"></i></div>
            <h4>Tu evaluación no está asignada</h4>
            <p>Contacta al administrador para que registre tu evaluación en el ciclo actual.</p>
            <a href="<?= url('index.php') ?>" class="btn btn-light">Volver al panel</a>
        </div>
    </div>
<?php else: ?>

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
            <span class="avatar avatar-lg" style="background:rgba(255,255,255,.18);backdrop-filter:blur(4px)"><?= e(initials($me['nombre'])) ?></span>
            <div>
                <h2><?= e($me['nombre']) ?></h2>
                <p><?= e($me['cargo'] ?: role_label($me['rol'])) ?><?php if ($me['area_nombre']): ?> · <?= e($me['area_nombre']) ?><?php endif; ?></p>
                <p class="mt-1"><i class="bi bi-person-check me-1"></i>Evaluador: <?= e($evaluation['evaluador_nombre'] ?: 'Sin asignar') ?></p>
            </div>
        </div>
        <div class="eval-hero-stats">
            <div class="eval-hero-stat">
                <span>Ciclo</span>
                <strong style="font-size:.95rem"><?= e($evaluation['ciclo_nombre']) ?></strong>
            </div>
            <div class="eval-hero-stat">
                <span>Estado</span>
                <strong style="font-size:.95rem"><?= e(evaluation_status_short($evaluation['estado'])) ?></strong>
            </div>
            <?php if ($scores && $scores['self'] !== null): ?>
                <div class="eval-hero-stat">
                    <span>Mi puntaje</span>
                    <strong><?= number_format($scores['self'], 1) ?>%</strong>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!$canEdit): ?>
    <div class="alert alert-info d-flex gap-2 align-items-start">
        <i class="bi bi-info-circle-fill mt-1"></i>
        <div>
            <strong>Autoevaluación <?= $evaluation['estado'] === 'pendiente' ? 'bloqueada' : 'enviada' ?>.</strong>
            <?php if ($evaluation['estado'] === 'pendiente'): ?>
                El ciclo de evaluación está cerrado, por lo que ya no es posible modificar tus respuestas.
            <?php elseif ($evaluation['estado'] === 'autoevaluado'): ?>
                Fue enviada el <?= fecha_hora($evaluation['self_completed_at']) ?>. Tu jefe realizará la calificación correspondiente.
            <?php else: ?>
                La evaluación fue completada el <?= fecha_hora($evaluation['boss_completed_at']) ?>.
            <?php endif; ?>
            <a href="<?= url('resultado.php?id=' . (int) $evaluation['id']) ?>" class="fw-semibold ms-1">Ver resultados <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
<?php endif; ?>

<?php if ($canEdit): ?>
<form method="post" id="selfForm" data-single-submit>
    <?= csrf_field() ?>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2">
        <?php $i = 1; foreach ($grouped as $catId => $group): ?>
            <a href="#cat-<?= (int) $catId ?>" class="btn btn-sm btn-light"><?= $i++ ?>. <?= e($group['nombre']) ?></a>
        <?php endforeach; ?>
    </div>
    <span class="small text-muted-2"><i class="bi bi-info-circle me-1"></i>Marca “No aplica” cuando la pregunta no corresponda a tu cargo o área.</span>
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
                $selfScore = $a['self_score'];
                $max = max(1, (int) $q['escala_max']);
                ?>
                <div class="question-row<?= $aplica ? '' : ' not-applicable' ?>">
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
                                Aplica a mi cargo
                            </label>
                            <?php if (!$aplica): ?>
                                <span class="badge badge-soft bg-secondary js-na-badge">No aplica</span>
                            <?php else: ?>
                                <span class="badge badge-soft bg-secondary js-na-badge d-none">No aplica</span>
                            <?php endif; ?>
                            <?php if (!$canEdit): ?>
                                <span class="badge badge-soft bg-<?= score_color(score_percent($selfScore, $max)) ?>">
                                    Auto: <?= $selfScore !== null ? number_format((float) score_percent($selfScore, $max), 0) . '%' : '—' ?>
                                </span>
                                <?php if ($a['boss_score'] !== null): ?>
                                    <span class="badge badge-soft bg-primary">Jefe: <?= number_format((float) score_percent($a['boss_score'], $max), 0) . '%' ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="question-inputs">
                        <?php if ($canEdit): ?>
                            <?= score_input_html('self_score[' . $qid . ']', $max, $selfScore, 'Autoevaluación') ?>
                        <?php else: ?>
                            <div class="text-end">
                                <span class="self-score-display<?= $selfScore === null ? ' empty' : '' ?>">
                                    <i class="bi bi-person"></i>
                                    <?= $selfScore !== null ? number_format((float) score_percent($selfScore, $max), 0) . '%' : 'Sin respuesta' ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if (!$canEdit && $a['observacion']): ?>
                        <div class="observation-box">
                            <div class="comment-box"><strong>Observación del jefe:</strong> <?= nl2br(e($a['observacion'])) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php $num++; endforeach; ?>

<?php if ($canEdit): ?>
    <div class="panel">
        <div class="sticky-actions">
            <div class="me-auto small text-muted-2 d-flex align-items-center gap-2">
                <i class="bi bi-list-check"></i>
                <span><strong id="answeredCount"><?= $answeredCount ?></strong> de <strong id="applicableCount"><?= $applicableCount ?></strong> preguntas respondidas</span>
            </div>
            <button type="submit" name="accion" value="borrador" class="btn btn-light">
                <i class="bi bi-save me-1"></i>Guardar borrador
            </button>
            <button type="submit" name="accion" value="enviar" class="btn btn-primary"
                    onclick="return confirm('¿Enviar tu autoevaluación? Después de enviarla no podrás modificarla.');">
                <i class="bi bi-send me-1"></i>Enviar autoevaluación
            </button>
        </div>
    </div>
</form>
<?php endif; ?>

<?php if (!$canEdit): ?>
<div class="panel mt-3" id="acciones-mejora">
    <div class="panel-head">
        <div>
            <h3><i class="bi bi-lightbulb"></i>Acciones para mejorar el desempeño</h3>
            <p>Acciones propuestas por ti con su fecha de seguimiento o cumplimiento.</p>
        </div>
        <?php if ($actionsEditable): ?>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#improvementActionsModal">
                <i class="bi bi-plus-lg me-1"></i><?= $selfActions ? 'Editar acciones' : 'Agregar acciones' ?>
            </button>
        <?php endif; ?>
    </div>
    <div class="panel-body-tight">
        <?php if (!$selfActions): ?>
            <div class="report-empty">Aún no has registrado acciones para mejorar el desempeño.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-app" style="min-width:520px">
                    <thead>
                        <tr>
                            <th>Acción para mejorar el desempeño</th>
                            <th style="width:220px">Fecha de seguimiento / cumplimiento</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($selfActions as $action): ?>
                            <tr>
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
<?php endif; ?>

<?php if ($actionsEditable): ?>
<div class="modal fade" id="improvementActionsModal" tabindex="-1" aria-labelledby="improvementActionsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="post" class="modal-content" id="improvementActionsForm">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar_acciones">
            <div class="modal-header">
                <h5 class="modal-title" id="improvementActionsModalLabel">ACCIONES PARA MEJORAR EL DESEMPEÑO</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted-2">Escribe una o varias acciones y la fecha de seguimiento o cumplimiento de cada una.</p>
                <div class="table-wrap">
                    <table class="table table-app dynamic-table is-compact" style="min-width:560px">
                        <thead>
                            <tr>
                                <th>Acción para mejorar el desempeño</th>
                                <th style="width:210px">Fecha de seguimiento / cumplimiento</th>
                                <th class="row-actions"></th>
                            </tr>
                        </thead>
                        <tbody id="selfActionRows">
                            <?php
                            $actionRows = $selfActions ?: [['accion' => '', 'fecha_seguimiento' => '']];
                            foreach ($actionRows as $row):
                            ?>
                                <tr>
                                    <td>
                                        <textarea name="mejora_accion[]" rows="2" class="form-control form-control-sm" placeholder="Escribe la acción de mejora..."><?= e($row['accion']) ?></textarea>
                                    </td>
                                    <td>
                                        <input type="date" name="mejora_fecha[]" class="form-control form-control-sm"
                                               value="<?= e($row['fecha_seguimiento'] ? substr((string) $row['fecha_seguimiento'], 0, 10) : '') ?>">
                                    </td>
                                    <td class="row-actions">
                                        <button type="button" class="btn btn-sm btn-light text-danger js-remove-row" title="Quitar fila"><i class="bi bi-x-lg"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-sm btn-light" data-add-row="#selfActionRows" data-row-template="#selfActionTemplate">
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
<template id="selfActionTemplate">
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

<?php if ($evaluation['estado'] === 'completado' && $evaluation['observaciones_generales']): ?>
    <div class="panel mt-3">
        <div class="panel-head">
            <h3><i class="bi bi-chat-left-text"></i>Observaciones generales del evaluador</h3>
        </div>
        <div class="panel-body">
            <p class="mb-0"><?= nl2br(e($evaluation['observaciones_generales'])) ?></p>
        </div>
    </div>
<?php endif; ?>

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

if ($openActionsModal) {
    $inlineScript .= <<<JS

(function () {
    var modalEl = document.getElementById('improvementActionsModal');
    if (modalEl && window.bootstrap && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
})();
JS;
}

include __DIR__ . '/includes/layout/footer.php';
