<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$pageTitle = 'Categorías';
$pageSubtitle = 'Secciones del cuestionario asociadas a cada ciclo';
$activeNav = 'categorias';

$cycles = all_cycles();
$activeCycle = active_cycle();
$cycleFilter = int_val($_GET['ciclo'] ?? $_POST['filtro_ciclo'] ?? 0);

$editId = int_val($_GET['editar'] ?? $_POST['id'] ?? 0);
$showForm = isset($_GET['accion']) || $editId > 0;
$editing = $editId > 0 ? fetch_one("SELECT * FROM categories WHERE id = ?", [$editId]) : null;

if ($editId > 0 && !$editing) {
    flash('danger', 'La categoría no existe.');
    redirect('admin/categorias.php');
}

$defaultCycleId = (int) ($editing['cycle_id'] ?? ($cycleFilter ?: ($activeCycle['id'] ?? ($cycles[0]['id'] ?? 0))));
$defaultOrden = $defaultCycleId > 0
    ? ((int) fetch_value("SELECT COUNT(*) FROM categories WHERE cycle_id = ?", [$defaultCycleId]) + 1)
    : 1;

$form = [
    'cycle_id' => (string) ($editing['cycle_id'] ?? ($defaultCycleId ?: '')),
    'nombre' => $editing['nombre'] ?? '',
    'descripcion' => $editing['descripcion'] ?? '',
    'orden' => (string) ($editing['orden'] ?? $defaultOrden),
    'activo' => (string) ($editing['activo'] ?? '1'),
];

$errors = [];

if (is_post() && post_str('accion') === 'guardar') {
    foreach ($form as $key => $value) {
        if (isset($_POST[$key])) {
            $form[$key] = is_string($_POST[$key]) ? trim($_POST[$key]) : $value;
        }
    }
    $form['activo'] = isset($_POST['activo']) ? '1' : '0';

    $cycleId = int_val($form['cycle_id']);
    $cycleRow = $cycleId > 0 ? cycle_by_id($cycleId) : null;
    if (!$cycleRow) {
        $errors[] = 'Selecciona un ciclo válido para la categoría.';
    }

    if ($form['nombre'] === '') {
        $errors[] = 'El nombre de la categoría es obligatorio.';
    }

    if ($cycleRow && $form['nombre'] !== '') {
        $dup = fetch_one(
            "SELECT id FROM categories WHERE cycle_id = ? AND nombre = ? AND id <> ?",
            [$cycleId, $form['nombre'], $editId]
        );
        if ($dup) {
            $errors[] = 'Ya existe una categoría con ese nombre en el ciclo seleccionado.';
        }
    }

    $orden = int_val($form['orden']);
    $activo = (int) $form['activo'];

    if (!$errors) {
        if ($editing) {
            db_exec(
                "UPDATE categories SET cycle_id = ?, nombre = ?, descripcion = ?, orden = ?, activo = ? WHERE id = ?",
                [$cycleId, $form['nombre'], $form['descripcion'] ?: null, $orden, $activo, $editId]
            );
            log_action('categoria_actualizada', 'Categoría #' . $editId . ' · ' . $form['nombre'] . ' (Ciclo #' . $cycleId . ')');
            flash('success', 'Categoría actualizada correctamente.');
        } else {
            db_exec(
                "INSERT INTO categories (cycle_id, nombre, descripcion, orden, activo) VALUES (?, ?, ?, ?, ?)",
                [$cycleId, $form['nombre'], $form['descripcion'] ?: null, $orden, $activo]
            );
            log_action('categoria_creada', 'Categoría #' . db_last_id() . ' · ' . $form['nombre'] . ' (Ciclo #' . $cycleId . ')');
            flash('success', 'Categoría creada correctamente.');
        }
        redirect('admin/categorias.php' . ($cycleFilter ? '?ciclo=' . $cycleFilter : ''));
    }
}

if (is_post() && post_str('accion') === 'toggle') {
    $id = int_val($_POST['id'] ?? 0);
    $cat = fetch_one("SELECT * FROM categories WHERE id = ?", [$id]);
    if ($cat) {
        db_exec("UPDATE categories SET activo = ? WHERE id = ?", [(int) !$cat['activo'], $id]);
        flash('success', 'Categoría ' . ($cat['activo'] ? 'desactivada' : 'activada') . ' correctamente.');
    }
    redirect('admin/categorias.php' . ($cycleFilter ? '?ciclo=' . $cycleFilter : ''));
}

// Eliminar categoría (incluyendo sus preguntas y respuestas asociadas)
if (is_post() && post_str('accion') === 'eliminar') {
    $id = int_val($_POST['id'] ?? 0);
    $cat = fetch_one("SELECT * FROM categories WHERE id = ?", [$id]);
    if (!$cat) {
        flash('danger', 'La categoría no existe.');
    } else {
        db()->beginTransaction();
        try {
            db_exec("DELETE FROM answers WHERE question_id IN (SELECT id FROM questions WHERE category_id = ?)", [$id]);
            db_exec("DELETE FROM question_areas WHERE question_id IN (SELECT id FROM questions WHERE category_id = ?)", [$id]);
            db_exec("DELETE FROM questions WHERE category_id = ?", [$id]);
            db_exec("DELETE FROM categories WHERE id = ?", [$id]);

            db()->commit();
            log_action('categoria_eliminada', 'Categoría #' . $id . ' · ' . $cat['nombre']);
            flash('success', 'Categoría y sus preguntas asociadas eliminadas correctamente.');
        } catch (Throwable $e) {
            db()->rollBack();
            flash('danger', 'No se pudo eliminar la categoría.');
        }
    }
    redirect('admin/categorias.php' . ($cycleFilter ? '?ciclo=' . $cycleFilter : ''));
}

$where = [];
$params = [];
if ($cycleFilter > 0) {
    $where[] = 'c.cycle_id = ?';
    $params[] = $cycleFilter;
}

$sql = "SELECT c.*, cy.nombre AS ciclo_nombre, cy.estado AS ciclo_estado,
               (SELECT COUNT(*) FROM questions q WHERE q.category_id = c.id) AS preguntas,
               (SELECT COUNT(*) FROM questions q WHERE q.category_id = c.id AND q.activo = 1) AS activas
        FROM categories c
        LEFT JOIN cycles cy ON cy.id = c.cycle_id";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY cy.fecha_inicio DESC, c.cycle_id DESC, c.orden, c.id';

$categories = fetch_all($sql, $params);

$totalQuestions = (int) fetch_value("SELECT COUNT(*) FROM questions");
$totalActive = (int) fetch_value("SELECT COUNT(*) FROM questions WHERE activo = 1");

include __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2>Categorías del cuestionario</h2>
        <p><?= count($categories) ?> categorías mostradas · <?= $totalActive ?> preguntas activas de <?= $totalQuestions ?> en el sistema</p>
    </div>
    <div class="page-head-actions">
        <?php if ($showForm): ?>
            <a href="<?= url('admin/categorias.php' . ($cycleFilter ? '?ciclo=' . $cycleFilter : '')) ?>" class="btn btn-light btn-sm"><i class="bi bi-list me-1"></i>Ver listado</a>
        <?php else: ?>
            <a href="<?= url('admin/categorias.php?accion=nuevo' . ($cycleFilter ? '&ciclo=' . $cycleFilter : '')) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Nueva categoría</a>
        <?php endif; ?>
    </div>
</div>

<?php if (!$cycles): ?>
    <div class="alert alert-warning">
        Antes de crear categorías debes crear al menos un <a href="<?= url('admin/ciclo-editar.php?accion=nuevo') ?>" class="fw-semibold">ciclo de evaluación</a>.
    </div>
<?php endif; ?>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisa la información:</strong>
        <ul class="mb-0 mt-1 ps-3"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<?php if ($showForm && $cycles): ?>
    <div class="panel mb-3">
        <div class="panel-head"><h3><i class="bi <?= $editing ? 'bi-pencil-square' : 'bi-plus-circle' ?>"></i><?= $editing ? 'Editar categoría' : 'Nueva categoría' ?></h3></div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="id" value="<?= $editId ?>">
            <input type="hidden" name="filtro_ciclo" value="<?= $cycleFilter ?>">
            <div class="panel-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label required" for="cycle_id">Ciclo de evaluación</label>
                        <select class="form-select" id="cycle_id" name="cycle_id" required>
                            <?php foreach ($cycles as $cy): ?>
                                <option value="<?= (int) $cy['id'] ?>"<?= selected($form['cycle_id'], $cy['id']) ?>>
                                    <?= e($cy['nombre']) ?> (<?= e(cycle_status_label($cy['estado'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label required" for="nombre">Nombre de la categoría</label>
                        <input type="text" class="form-control" id="nombre" name="nombre" value="<?= e($form['nombre']) ?>" placeholder="Ej. Trabajo en equipo" required>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" for="orden">Orden</label>
                        <input type="number" class="form-control" id="orden" name="orden" value="<?= e($form['orden']) ?>" min="0">
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="activo" name="activo" value="1"<?= $form['activo'] === '1' ? ' checked' : '' ?>>
                            <label class="form-check-label" for="activo">Activa</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="descripcion">Descripción</label>
                        <textarea class="form-control" id="descripcion" name="descripcion" rows="2" placeholder="Describe qué evalúa esta categoría (opcional)"><?= e($form['descripcion']) ?></textarea>
                    </div>
                </div>
            </div>
            <div class="panel-body border-top d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i><?= $editing ? 'Guardar cambios' : 'Crear categoría' ?></button>
                <a href="<?= url('admin/categorias.php' . ($cycleFilter ? '?ciclo=' . $cycleFilter : '')) ?>" class="btn btn-light">Cancelar</a>
            </div>
        </form>
    </div>
<?php endif; ?>

<div class="panel">
    <form method="get" class="filter-bar">
        <div>
            <label class="form-label" for="ciclo">Ciclo</label>
            <select class="form-select form-select-sm" name="ciclo" id="ciclo">
                <option value="">Todos los ciclos</option>
                <?php foreach ($cycles as $cy): ?>
                    <option value="<?= (int) $cy['id'] ?>"<?= selected($cycleFilter, $cy['id']) ?>>
                        <?= e($cy['nombre']) ?> (<?= e(cycle_status_label($cy['estado'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Filtrar</button>
            <a href="<?= url('admin/categorias.php') ?>" class="btn btn-light btn-sm" title="Limpiar filtros"><i class="bi bi-x-lg"></i></a>
        </div>
    </form>

    <div class="panel-body-tight">
        <?php if (!$categories): ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="bi bi-tags"></i></div>
                <h4>Aún no hay categorías</h4>
                <p>Crea la primera categoría asociada a un ciclo y luego agrega las preguntas del cuestionario.</p>
                <?php if ($cycles): ?>
                    <a href="<?= url('admin/categorias.php?accion=nuevo' . ($cycleFilter ? '&ciclo=' . $cycleFilter : '')) ?>" class="btn btn-primary">Crear categoría</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-app">
                    <thead>
                        <tr>
                            <th style="width:50px">Orden</th>
                            <th>Categoría</th>
                            <th>Ciclo</th>
                            <th>Preguntas</th>
                            <th>Estado</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <?php
                            $deleteMsg = (int) $cat['preguntas'] > 0
                                ? '¿Eliminar esta categoría permanentemente? También se borrarán las ' . (int) $cat['preguntas'] . ' pregunta(s) y sus respuestas asociadas. Esta acción no se puede deshacer.'
                                : '¿Eliminar esta categoría?';
                            ?>
                            <tr class="<?= $cat['activo'] ? '' : 'opacity-50' ?>">
                                <td><span class="badge badge-soft bg-secondary"><?= (int) $cat['orden'] ?></span></td>
                                <td>
                                    <div class="person-name"><?= e($cat['nombre']) ?></div>
                                    <div class="person-sub"><?= e($cat['descripcion'] ?: 'Sin descripción') ?></div>
                                </td>
                                <td class="fs-7">
                                    <span class="badge badge-soft bg-info text-dark"><?= e($cat['ciclo_nombre'] ?: 'Sin ciclo') ?></span>
                                </td>
                                <td>
                                    <span class="badge badge-soft bg-primary"><?= (int) $cat['activas'] ?> activas</span>
                                    <?php if ((int) $cat['preguntas'] > (int) $cat['activas']): ?>
                                        <span class="badge badge-soft bg-secondary"><?= (int) $cat['preguntas'] ?> en total</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($cat['activo']): ?>
                                        <span class="badge badge-soft bg-success">Activa</span>
                                    <?php else: ?>
                                        <span class="badge badge-soft bg-secondary">Inactiva</span>
                                    <?php endif; ?>
                                </td>
                                <td class="actions-cell">
                                    <a href="<?= url('admin/preguntas.php?ciclo=' . (int) $cat['cycle_id'] . '&categoria=' . (int) $cat['id']) ?>" class="btn btn-sm btn-light" title="Ver preguntas"><i class="bi bi-list-check"></i></a>
                                    <a href="<?= url('admin/categorias.php?editar=' . (int) $cat['id'] . ($cycleFilter ? '&ciclo=' . $cycleFilter : '')) ?>" class="btn btn-sm btn-light" title="Editar"><i class="bi bi-pencil"></i></a>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="accion" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                        <input type="hidden" name="filtro_ciclo" value="<?= $cycleFilter ?>">
                                        <button type="submit" class="btn btn-sm btn-light" title="<?= $cat['activo'] ? 'Desactivar' : 'Activar' ?>">
                                            <i class="bi <?= $cat['activo'] ? 'bi-toggle-on' : 'bi-toggle-off' ?>"></i>
                                        </button>
                                    </form>
                                    <form method="post" class="d-inline" data-confirm="<?= e($deleteMsg) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="accion" value="eliminar">
                                        <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                        <input type="hidden" name="filtro_ciclo" value="<?= $cycleFilter ?>">
                                        <button type="submit" class="btn btn-sm btn-light text-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/layout/footer.php'; ?>