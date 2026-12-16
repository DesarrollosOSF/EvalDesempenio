<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$id = int_val($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;
$cycle = null;

if ($isEdit) {
    $cycle = cycle_by_id($id);
    if (!$cycle) {
        flash('danger', 'El ciclo no existe.');
        redirect('admin/ciclos.php');
    }
}

$existingCycles = fetch_all(
    "SELECT c.id, c.nombre,
            (SELECT COUNT(*) FROM categories cat WHERE cat.cycle_id = c.id) AS categorias,
            (SELECT COUNT(*) FROM questions q JOIN categories cat ON cat.id = q.category_id WHERE cat.cycle_id = c.id) AS preguntas
     FROM cycles c
     WHERE c.id <> ?
     ORDER BY c.fecha_inicio DESC, c.id DESC",
    [$id]
);

$form = [
    'nombre' => $cycle['nombre'] ?? '',
    'descripcion' => $cycle['descripcion'] ?? '',
    'fecha_inicio' => $cycle['fecha_inicio'] ?? date('Y-m-d'),
    'fecha_fin' => $cycle['fecha_fin'] ?? date('Y-12-31'),
    'estado' => $cycle['estado'] ?? 'borrador',
    'copiar_ciclo_id' => '',
];

$errors = [];

if (is_post() && post_str('accion') === 'guardar') {
    foreach ($form as $key => $value) {
        if (isset($_POST[$key])) {
            $form[$key] = is_string($_POST[$key]) ? trim($_POST[$key]) : $value;
        }
    }
    $generar = isset($_POST['generar']);

    if ($form['nombre'] === '') {
        $errors[] = 'El nombre del ciclo es obligatorio.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['fecha_inicio']) || !strtotime($form['fecha_inicio'])) {
        $errors[] = 'La fecha de inicio no es válida.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['fecha_fin']) || !strtotime($form['fecha_fin'])) {
        $errors[] = 'La fecha de fin no es válida.';
    }
    if (!$errors && strtotime($form['fecha_fin']) < strtotime($form['fecha_inicio'])) {
        $errors[] = 'La fecha de fin no puede ser anterior a la fecha de inicio.';
    }
    if (!in_array($form['estado'], ['borrador', 'activo', 'cerrado'], true)) {
        $form['estado'] = 'borrador';
    }

    $copyCycleId = int_val($form['copiar_ciclo_id']);
    if ($copyCycleId > 0 && ($copyCycleId === $id || !cycle_by_id($copyCycleId))) {
        $errors[] = 'El ciclo seleccionado para copiar el cuestionario no es válido.';
    }

    if (!$errors) {
        if ($isEdit) {
            db_exec(
                "UPDATE cycles SET nombre = ?, descripcion = ?, fecha_inicio = ?, fecha_fin = ?, estado = ? WHERE id = ?",
                [$form['nombre'], $form['descripcion'] ?: null, $form['fecha_inicio'], $form['fecha_fin'], $form['estado'], $id]
            );
            $cycleId = $id;
            log_action('ciclo_actualizado', 'Ciclo #' . $id . ' · ' . $form['nombre']);
            flash('success', 'Ciclo actualizado correctamente.');
        } else {
            db_exec(
                "INSERT INTO cycles (nombre, descripcion, fecha_inicio, fecha_fin, estado) VALUES (?, ?, ?, ?, ?)",
                [$form['nombre'], $form['descripcion'] ?: null, $form['fecha_inicio'], $form['fecha_fin'], $form['estado']]
            );
            $cycleId = db_last_id();
            log_action('ciclo_creado', 'Ciclo #' . $cycleId . ' · ' . $form['nombre']);
            flash('success', 'Ciclo creado correctamente.');
        }

        if ($copyCycleId > 0) {
            $cloned = clone_cycle_questionnaire($copyCycleId, $cycleId);
            flash('info', 'Se copiaron ' . $cloned['categories'] . ' categoría(s) y ' . $cloned['questions'] . ' pregunta(s) al ciclo.');
        }

        if ($form['estado'] === 'activo') {
            db_exec("UPDATE cycles SET estado = 'cerrado' WHERE estado = 'activo' AND id <> ?", [$cycleId]);
        }

        if ($generar || ($form['estado'] === 'activo' && !$isEdit)) {
            $stats = generate_cycle_evaluations($cycleId);
            $msg = 'Se generaron ' . $stats['creados'] . ' evaluaciones.';
            if ($stats['sin_evaluador'] > 0) {
                $msg .= ' ' . $stats['sin_evaluador'] . ' usuario(s) quedaron sin evaluador; asígnalos en Usuarios o Áreas.';
                flash('warning', $msg);
            } else {
                flash('info', $msg);
            }
        }

        redirect('admin/ciclos.php');
    }
}

$pageTitle = $isEdit ? 'Editar ciclo' : 'Nuevo ciclo';
$pageSubtitle = 'Define el período, el cuestionario y las fechas de la evaluación';
$activeNav = 'ciclos';

include __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2><?= $isEdit ? 'Editar ciclo' : 'Nuevo ciclo' ?></h2>
        <p><?= $isEdit ? e($cycle['nombre']) : 'Crea un período de evaluación de desempeño' ?></p>
    </div>
    <div class="page-head-actions">
        <a href="<?= url('admin/ciclos.php') ?>" class="btn btn-light btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisa la información:</strong>
        <ul class="mb-0 mt-1 ps-3"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="id" value="<?= $id ?>">

            <div class="form-section">
                <div class="form-section-head"><i class="bi bi-calendar-range text-brand"></i>Datos del ciclo</div>
                <div class="form-section-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label required" for="nombre">Nombre del ciclo</label>
                            <input type="text" class="form-control" id="nombre" name="nombre" value="<?= e($form['nombre']) ?>" placeholder="Ej. Evaluación de desempeño 2026" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="fecha_inicio">Fecha de inicio</label>
                            <input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio" value="<?= e($form['fecha_inicio']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="fecha_fin">Fecha de fin</label>
                            <input type="date" class="form-control" id="fecha_fin" name="fecha_fin" value="<?= e($form['fecha_fin']) ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="descripcion">Descripción</label>
                            <textarea class="form-control" id="descripcion" name="descripcion" rows="3" placeholder="Objetivo o alcance del ciclo (opcional)"><?= e($form['descripcion']) ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="estado">Estado</label>
                            <select class="form-select" id="estado" name="estado">
                                <option value="borrador"<?= selected($form['estado'], 'borrador') ?>>Borrador</option>
                                <option value="activo"<?= selected($form['estado'], 'activo') ?>>Activo</option>
                                <option value="cerrado"<?= selected($form['estado'], 'cerrado') ?>>Cerrado</option>
                            </select>
                            <div class="form-text">Solo un ciclo puede estar activo a la vez.</div>
                        </div>
                        <?php if ($existingCycles): ?>
                            <div class="col-md-6">
                                <label class="form-label" for="copiar_ciclo_id">Copiar categorías y preguntas desde</label>
                                <select class="form-select" id="copiar_ciclo_id" name="copiar_ciclo_id">
                                    <option value="">No copiar (crear manualmente)</option>
                                    <?php foreach ($existingCycles as $ec): ?>
                                        <option value="<?= (int) $ec['id'] ?>"<?= selected($form['copiar_ciclo_id'], $ec['id']) ?>>
                                            <?= e($ec['nombre']) ?> (<?= (int) $ec['categorias'] ?> cat. · <?= (int) $ec['preguntas'] ?> preg.)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Duplica la estructura del cuestionario de otro ciclo.</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="form-section">
                <div class="form-section-head"><i class="bi bi-magic text-brand"></i>Asignaciones</div>
                <div class="form-section-body">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="generar" name="generar" value="1" <?= $isEdit ? '' : 'checked' ?>>
                        <label class="form-check-label" for="generar">
                            Generar las evaluaciones para todos los usuarios activos
                        </label>
                        <div class="form-text">
                            Asegúrate de haber creado o copiado las categorías y preguntas del ciclo antes de generar evaluaciones.
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mb-4">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i><?= $isEdit ? 'Guardar cambios' : 'Crear ciclo' ?></button>
                <a href="<?= url('admin/ciclos.php') ?>" class="btn btn-light">Cancelar</a>
            </div>
        </form>
    </div>

    <div class="col-lg-4">
        <div class="panel">
            <div class="panel-head"><h3><i class="bi bi-lightbulb"></i>Recomendaciones</h3></div>
            <div class="panel-body">
                <ul class="fs-7 text-muted-2 ps-3 mb-0 d-grid gap-2">
                    <li>Cada ciclo tiene sus propias categorías y preguntas; puedes copiar las de un ciclo anterior o crearlas en <a href="<?= url('admin/categorias.php') ?>">Categorías</a>.</li>
                    <li>Antes de activar el ciclo verifica que cada área tenga jefe inmediato y jefe de área en <a href="<?= url('admin/areas.php') ?>">Áreas</a>.</li>
                    <li>Los usuarios sin evaluador quedarán marcados en el listado de ciclos para que puedas corregirlos.</li>
                    <li>Al cerrar el ciclo, las evaluaciones quedan bloqueadas, pero el administrador puede reabrirlas una a una.</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/layout/footer.php'; ?>