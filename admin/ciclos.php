<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$pageTitle = 'Ciclos de evaluación';
$pageSubtitle = 'Administra los períodos, sus categorías y evaluaciones';
$activeNav = 'ciclos';

if (is_post()) {
    $action = post_str('accion');
    $id = int_val($_POST['id'] ?? 0);
    $cycle = $id ? cycle_by_id($id) : null;

    if (!$cycle) {
        flash('danger', 'El ciclo no existe.');
        redirect('admin/ciclos.php');
    }

    if ($action === 'activar') {
        db_exec("UPDATE cycles SET estado = 'cerrado' WHERE estado = 'activo' AND id <> ?", [$id]);
        db_exec("UPDATE cycles SET estado = 'activo' WHERE id = ?", [$id]);
        log_action('ciclo_activado', 'Ciclo #' . $id . ' · ' . $cycle['nombre']);
        flash('success', 'Ciclo activado. Los demás ciclos activos quedaron cerrados.');
        redirect('admin/ciclos.php');
    }

    if ($action === 'cerrar') {
        db_exec("UPDATE cycles SET estado = 'cerrado' WHERE id = ?", [$id]);
        log_action('ciclo_cerrado', 'Ciclo #' . $id . ' · ' . $cycle['nombre']);
        flash('success', 'Ciclo cerrado. Las evaluaciones quedaron bloqueadas para edición.');
        redirect('admin/ciclos.php');
    }

    if ($action === 'generar') {
        if ($cycle['estado'] === 'cerrado') {
            flash('warning', 'No se pueden generar evaluaciones en un ciclo cerrado.');
        } else {
            $stats = generate_cycle_evaluations($id);
            $msg = 'Se crearon ' . $stats['creados'] . ' evaluaciones y se conservaron ' . $stats['existentes'] . ' existentes.';
            if ($stats['sin_evaluador'] > 0) {
                $msg .= ' ' . $stats['sin_evaluador'] . ' usuario(s) quedaron sin evaluador asignado.';
                flash('warning', $msg);
            } else {
                flash('success', $msg);
            }
            log_action('ciclo_generado', 'Ciclo #' . $id . ' · ' . json_encode($stats, JSON_UNESCAPED_UNICODE));
        }
        redirect('admin/ciclos.php');
    }

    if ($action === 'eliminar') {
        db()->beginTransaction();
        try {
            // Eliminar respuestas y evaluaciones del ciclo
            db_exec("DELETE FROM answers WHERE evaluation_id IN (SELECT id FROM evaluations WHERE cycle_id = ?)", [$id]);
            db_exec("DELETE FROM evaluations WHERE cycle_id = ?", [$id]);

            // Eliminar preguntas (y sus áreas) y categorías del ciclo
            db_exec(
                "DELETE FROM question_areas WHERE question_id IN (
                    SELECT q.id FROM questions q
                    JOIN categories c ON c.id = q.category_id
                    WHERE c.cycle_id = ?
                )",
                [$id]
            );
            db_exec("DELETE FROM questions WHERE category_id IN (SELECT id FROM categories WHERE cycle_id = ?)", [$id]);
            db_exec("DELETE FROM categories WHERE cycle_id = ?", [$id]);

            // Eliminar el ciclo
            db_exec("DELETE FROM cycles WHERE id = ?", [$id]);

            db()->commit();
            log_action('ciclo_eliminado', 'Ciclo #' . $id . ' · ' . $cycle['nombre']);
            flash('success', 'Ciclo, categorías, preguntas y evaluaciones asociadas eliminados correctamente.');
        } catch (Throwable $e) {
            db()->rollBack();
            flash('danger', 'No se pudo eliminar el ciclo.');
        }
        redirect('admin/ciclos.php');
    }
}

$cycles = fetch_all(
    "SELECT c.*,
            (SELECT COUNT(*) FROM categories cat WHERE cat.cycle_id = c.id) AS categorias,
            (SELECT COUNT(*) FROM questions q JOIN categories cat ON cat.id = q.category_id WHERE cat.cycle_id = c.id AND q.activo = 1) AS preguntas,
            (SELECT COUNT(*) FROM evaluations e WHERE e.cycle_id = c.id) AS total,
            (SELECT COUNT(*) FROM evaluations e WHERE e.cycle_id = c.id AND e.estado = 'completado') AS completadas,
            (SELECT COUNT(*) FROM evaluations e WHERE e.cycle_id = c.id AND e.estado = 'autoevaluado') AS autoevaluados,
            (SELECT COUNT(*) FROM evaluations e WHERE e.cycle_id = c.id AND e.estado = 'pendiente') AS pendientes,
            (SELECT COUNT(*) FROM evaluations e WHERE e.cycle_id = c.id AND e.evaluador_id IS NULL) AS sin_evaluador
     FROM cycles c
     ORDER BY c.fecha_inicio DESC, c.id DESC"
);

$totalCycles = count($cycles);
$activeCount = 0;
foreach ($cycles as $c) {
    if ($c['estado'] === 'activo') {
        $activeCount++;
    }
}

include __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2>Ciclos de evaluación</h2>
        <p><?= $totalCycles ?> ciclos · <?= $activeCount ?> activo(s)</p>
    </div>
    <div class="page-head-actions">
        <a href="<?= url('admin/ciclo-editar.php?accion=nuevo') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Nuevo ciclo</a>
    </div>
</div>

<div class="alert alert-info d-flex gap-2 align-items-start">
    <i class="bi bi-info-circle-fill mt-1"></i>
    <div class="fs-7">
        <strong>Flujo recomendado:</strong> crea el ciclo → configura o copia sus <a href="<?= url('admin/categorias.php') ?>" class="fw-semibold">categorías</a> y preguntas →
        genera las evaluaciones para los usuarios → actívalo → cuando terminen, ciérralo.
    </div>
</div>

<?php if (!$cycles): ?>
    <div class="panel">
        <div class="empty-state">
            <div class="empty-icon"><i class="bi bi-calendar-plus"></i></div>
            <h4>Aún no hay ciclos de evaluación</h4>
            <p>Crea el primer ciclo para comenzar a evaluar el desempeño del equipo.</p>
            <a href="<?= url('admin/ciclo-editar.php?accion=nuevo') ?>" class="btn btn-primary">Crear ciclo</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($cycles as $cycle): ?>
            <?php
            $total = (int) $cycle['total'];
            $completed = (int) $cycle['completadas'];
            $progress = $total > 0 ? round($completed * 100 / $total) : 0;
            $hasData = ($total > 0 || (int) $cycle['categorias'] > 0);
            $deleteMsg = $hasData
                ? '¿Eliminar este ciclo permanentemente? También se borrarán todas sus evaluaciones, respuestas, categorías y preguntas asociadas. Esta acción no se puede deshacer.'
                : '¿Eliminar este ciclo? Esta acción no se puede deshacer.';
            ?>
            <div class="col-lg-6">
                <div class="panel h-100">
                    <div class="panel-head">
                        <div>
                            <h3><i class="bi bi-calendar-range"></i><?= e($cycle['nombre']) ?></h3>
                            <p><?= fecha($cycle['fecha_inicio']) ?> — <?= fecha($cycle['fecha_fin']) ?></p>
                        </div>
                        <?= cycle_status_badge($cycle['estado']) ?>
                    </div>
                    <div class="panel-body">
                        <?php if ($cycle['descripcion']): ?>
                            <p class="fs-7 text-muted-2 mb-3"><?= e($cycle['descripcion']) ?></p>
                        <?php endif; ?>

                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fs-8 text-muted-2 fw-semibold text-uppercase">Avance</span>
                            <span class="fs-7 fw-bold"><?= $completed ?> / <?= $total ?> completadas</span>
                        </div>
                        <div class="score-bar mb-3 <?= $progress >= 75 ? 'bg-success' : ($progress >= 40 ? 'bg-primary' : 'bg-warning') ?>">
                            <span style="width:<?= $progress ?>%"></span>
                        </div>

                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <span class="badge badge-soft bg-info text-dark"><?= (int) $cycle['categorias'] ?> categorías · <?= (int) $cycle['preguntas'] ?> preguntas</span>
                            <span class="badge badge-soft bg-secondary">Pendientes auto: <?= (int) $cycle['pendientes'] ?></span>
                            <span class="badge badge-soft bg-primary">Por calificar: <?= (int) $cycle['autoevaluados'] ?></span>
                            <span class="badge badge-soft bg-success">Completadas: <?= $completed ?></span>
                            <?php if ((int) $cycle['sin_evaluador'] > 0): ?>
                                <span class="badge badge-soft bg-danger">Sin evaluador: <?= (int) $cycle['sin_evaluador'] ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <a href="<?= url('admin/categorias.php?ciclo=' . (int) $cycle['id']) ?>" class="btn btn-sm btn-light"><i class="bi bi-tags me-1"></i>Categorías</a>
                            <a href="<?= url('admin/ciclo-editar.php?id=' . (int) $cycle['id']) ?>" class="btn btn-sm btn-light"><i class="bi bi-pencil me-1"></i>Editar</a>

                            <form method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="accion" value="generar">
                                <input type="hidden" name="id" value="<?= (int) $cycle['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-primary" <?= $cycle['estado'] === 'cerrado' ? 'disabled' : '' ?>>
                                    <i class="bi bi-magic me-1"></i><?= $total > 0 ? 'Completar asignaciones' : 'Generar evaluaciones' ?>
                                </button>
                            </form>

                            <?php if ($cycle['estado'] === 'activo'): ?>
                                <form method="post" class="d-inline" data-confirm="¿Cerrar el ciclo? Los usuarios ya no podrán editar sus evaluaciones.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="accion" value="cerrar">
                                    <input type="hidden" name="id" value="<?= (int) $cycle['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-light"><i class="bi bi-lock me-1"></i>Cerrar</button>
                                </form>
                            <?php else: ?>
                                <form method="post" class="d-inline" data-confirm="¿Activar este ciclo? Si hay otro ciclo activo se cerrará automáticamente.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="accion" value="activar">
                                    <input type="hidden" name="id" value="<?= (int) $cycle['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-play me-1"></i>Activar</button>
                                </form>
                            <?php endif; ?>

                            <form method="post" class="d-inline" data-confirm="<?= e($deleteMsg) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="accion" value="eliminar">
                                <input type="hidden" name="id" value="<?= (int) $cycle['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-light text-danger" title="Eliminar ciclo"><i class="bi bi-trash"></i></button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/layout/footer.php'; ?>