<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$pageTitle = 'Preguntas';
$pageSubtitle = 'Cuestionario de evaluación por categorías y ciclos';
$activeNav = 'preguntas';

$editId = int_val($_GET['editar'] ?? $_POST['id'] ?? 0);
$showForm = isset($_GET['accion']) || $editId > 0;
$editing = $editId > 0 ? fetch_one("SELECT * FROM questions WHERE id = ?", [$editId]) : null;

if ($editId > 0 && !$editing) {
    flash('danger', 'La pregunta no existe.');
    redirect('admin/preguntas.php');
}

$cycles = all_cycles();
$categories = all_categories();
$areas = fetch_all("SELECT * FROM areas ORDER BY activo DESC, nombre");

$selectedAreas = [];
if ($editing) {
    $selectedAreas = array_map('intval', array_column(
        fetch_all("SELECT area_id FROM question_areas WHERE question_id = ?", [$editId]),
        'area_id'
    ));
}

$form = [
    'category_id' => (string) ($editing['category_id'] ?? ($_GET['categoria'] ?? ($categories[0]['id'] ?? ''))),
    'texto' => $editing['texto'] ?? '',
    'ayuda' => $editing['ayuda'] ?? '',
    'peso' => (string) ($editing['peso'] ?? '1.00'),
    'escala_max' => (string) ($editing['escala_max'] ?? '5'),
    'orden' => (string) ($editing['orden'] ?? '1'),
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
    $postedAreas = is_array($_POST['areas'] ?? null) ? array_map('intval', $_POST['areas']) : [];

    if ($form['texto'] === '') {
        $errors[] = 'El texto de la pregunta es obligatorio.';
    }

    $categoryId = int_val($form['category_id']);
    $category = $categoryId ? fetch_one("SELECT id FROM categories WHERE id = ?", [$categoryId]) : null;
    if (!$category) {
        $errors[] = 'Selecciona una categoría válida.';
    }

    $peso = (float) str_replace(',', '.', $form['peso']);
    if ($peso <= 0 || $peso > 100) {
        $errors[] = 'El peso debe ser mayor que 0 y menor o igual a 100.';
    }

    $escala = int_val($form['escala_max'], 5);
    if ($escala < 2 || $escala > 10) {
        $errors[] = 'La escala debe estar entre 2 y 10.';
    }

    if (!$errors) {
        $orden = int_val($form['orden']);
        $activo = (int) $form['activo'];

        db()->beginTransaction();
        try {
            if ($editing) {
                db_exec(
                    "UPDATE questions SET category_id = ?, texto = ?, ayuda = ?, peso = ?, escala_max = ?, orden = ?, activo = ? WHERE id = ?",
                    [$categoryId, $form['texto'], $form['ayuda'] ?: null, $peso, $escala, $orden, $activo, $editId]
                );
                $questionId = $editId;
                log_action('pregunta_actualizada', 'Pregunta #' . $questionId);
            } else {
                db_exec(
                    "INSERT INTO questions (category_id, texto, ayuda, peso, escala_max, orden, activo) VALUES (?, ?, ?, ?, ?, ?, ?)",
                    [$categoryId, $form['texto'], $form['ayuda'] ?: null, $peso, $escala, $orden, $activo]
                );
                $questionId = db_last_id();
                log_action('pregunta_creada', 'Pregunta #' . $questionId);
            }

            db_exec("DELETE FROM question_areas WHERE question_id = ?", [$questionId]);
            if ($postedAreas) {
                $validAreas = array_map('intval', array_column(fetch_all("SELECT id FROM areas"), 'id'));
                $stmt = db()->prepare("INSERT IGNORE INTO question_areas (question_id, area_id) VALUES (?, ?)");
                foreach (array_unique($postedAreas) as $areaId) {
                    if (in_array($areaId, $validAreas, true)) {
                        $stmt->execute([$questionId, $areaId]);
                    }
                }
            }

            db()->commit();
            flash('success', $editing ? 'Pregunta actualizada correctamente.' : 'Pregunta creada correctamente.');
            $backParams = [];
            if (int_val($_POST['filtro_ciclo'] ?? 0)) {
                $backParams['ciclo'] = int_val($_POST['filtro_ciclo']);
            }
            if (int_val($_POST['categoria'] ?? 0)) {
                $backParams['categoria'] = int_val($_POST['categoria']);
            }
            $qs = $backParams ? ('?' . http_build_query($backParams)) : '';
            redirect('admin/preguntas.php' . $qs);
        } catch (Throwable $e) {
            db()->rollBack();
            $errors[] = 'No se pudo guardar la pregunta. Inténtalo de nuevo.';
        }
    }

    $selectedAreas = $postedAreas;
}

if (is_post() && post_str('accion') === 'toggle') {
    $id = int_val($_POST['id'] ?? 0);
    $q = fetch_one("SELECT * FROM questions WHERE id = ?", [$id]);
    if ($q) {
        db_exec("UPDATE questions SET activo = ? WHERE id = ?", [(int) !$q['activo'], $id]);
        flash('success', 'Pregunta ' . ($q['activo'] ? 'desactivada' : 'activada') . ' correctamente.');
    }
    redirect('admin/preguntas.php');
}

// Eliminar pregunta (aunque esté asociada a una categoría o tenga respuestas)
if (is_post() && post_str('accion') === 'eliminar') {
    $id = int_val($_POST['id'] ?? 0);
    $q = fetch_one("SELECT * FROM questions WHERE id = ?", [$id]);
    if (!$q) {
        flash('danger', 'La pregunta no existe.');
    } else {
        db()->beginTransaction();
        try {
            db_exec("DELETE FROM answers WHERE question_id = ?", [$id]);
            db_exec("DELETE FROM question_areas WHERE question_id = ?", [$id]);
            db_exec("DELETE FROM questions WHERE id = ?", [$id]);
            db()->commit();
            log_action('pregunta_eliminada', 'Pregunta #' . $id);
            flash('success', 'Pregunta eliminada correctamente.');
        } catch (Throwable $e) {
            db()->rollBack();
            flash('danger', 'No se pudo eliminar la pregunta.');
        }
    }
    redirect('admin/preguntas.php');
}

$cycleFilter = int_val($_GET['ciclo'] ?? 0);
$catFilter = int_val($_GET['categoria'] ?? 0);
$search = get_str('buscar');
$estadoFilter = get_str('estado');

$where = [];
$params = [];
if ($cycleFilter) {
    $where[] = 'c.cycle_id = ?';
    $params[] = $cycleFilter;
}
if ($catFilter) {
    $where[] = 'q.category_id = ?';
    $params[] = $catFilter;
}
if ($search !== '') {
    $where[] = '(q.texto LIKE ? OR q.ayuda LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($estadoFilter !== '') {
    $where[] = 'q.activo = ?';
    $params[] = (int) $estadoFilter;
}

$sql = "SELECT q.*, c.nombre AS categoria, cy.nombre AS ciclo_nombre,
               (SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id AND (a.self_score IS NOT NULL OR a.boss_score IS NOT NULL OR a.observacion IS NOT NULL)) AS respuestas
        FROM questions q
        JOIN categories c ON c.id = q.category_id
        LEFT JOIN cycles cy ON cy.id = c.cycle_id";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY cy.fecha_inicio DESC, c.cycle_id DESC, c.orden, q.orden, q.id';

$questions = fetch_all($sql, $params);
$questionAreasMap = question_areas_map();
$areaNames = [];
foreach ($areas as $area) {
    $areaNames[(int) $area['id']] = $area['nombre'];
}

$categoriesByCycle = [];
foreach ($categories as $cat) {
    $label = $cat['ciclo_nombre'] ?: 'Sin ciclo';
    $categoriesByCycle[$label][] = $cat;
}

$totalQuestions = (int) fetch_value("SELECT COUNT(*) FROM questions");
$activeQuestions = (int) fetch_value("SELECT COUNT(*) FROM questions WHERE activo = 1");

include __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2>Preguntas del cuestionario</h2>
        <p><?= $activeQuestions ?> preguntas activas de <?= $totalQuestions ?> · <?= count($categories) ?> categorías</p>
    </div>
    <div class="page-head-actions">
        <?php if ($showForm): ?>
            <a href="<?= url('admin/preguntas.php') ?>" class="btn btn-light btn-sm"><i class="bi bi-list me-1"></i>Ver listado</a>
        <?php else: ?>
            <a href="<?= url('admin/preguntas.php?accion=nuevo' . ($catFilter ? '&categoria=' . $catFilter : '')) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Nueva pregunta</a>
        <?php endif; ?>
    </div>
</div>

<?php if (!$categories): ?>
    <div class="alert alert-warning">
        Antes de crear preguntas debes crear al menos una <a href="<?= url('admin/categorias.php') ?>" class="fw-semibold">categoría</a> asociada a un ciclo.
    </div>
<?php endif; ?>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisa la información:</strong>
        <ul class="mb-0 mt-1 ps-3"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<?php if ($showForm && $categories): ?>
    <div class="panel mb-3">
        <div class="panel-head"><h3><i class="bi <?= $editing ? 'bi-pencil-square' : 'bi-plus-circle' ?>"></i><?= $editing ? 'Editar pregunta' : 'Nueva pregunta' ?></h3></div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="id" value="<?= $editId ?>">
            <input type="hidden" name="filtro_ciclo" value="<?= $cycleFilter ?>">
            <input type="hidden" name="categoria" value="<?= $catFilter ?>">

            <div class="panel-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required" for="category_id">Categoría (agrupada por ciclo)</label>
                        <select class="form-select" id="category_id" name="category_id" required>
                            <?php foreach ($categoriesByCycle as $cycleLabel => $cycleCats): ?>
                                <optgroup label="<?= e($cycleLabel) ?>">
                                    <?php foreach ($cycleCats as $cat): ?>
                                        <option value="<?= (int) $cat['id'] ?>"<?= selected($form['category_id'], $cat['id']) ?>>
                                            <?= e($cat['nombre']) ?><?= $cat['activo'] ? '' : ' (inactiva)' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="ayuda">Texto de ayuda</label>
                        <input type="text" class="form-control" id="ayuda" name="ayuda" value="<?= e($form['ayuda']) ?>" placeholder="Aclaración breve para el evaluador (opcional)">
                    </div>
                    <div class="col-12">
                        <label class="form-label required" for="texto">Pregunta</label>
                        <textarea class="form-control" id="texto" name="texto" rows="2" required placeholder="Ej. Cumple con los estándares de calidad establecidos."><?= e($form['texto']) ?></textarea>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="peso">Peso</label>
                        <input type="number" step="0.01" min="0.01" max="100" class="form-control" id="peso" name="peso" value="<?= e($form['peso']) ?>">
                        <div class="form-text">Importancia relativa. Por defecto 1.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="escala_max">Escala máxima</label>
                        <select class="form-select" id="escala_max" name="escala_max">
                            <?php foreach ([3, 4, 5, 6, 10] as $scale): ?>
                                <option value="<?= $scale ?>"<?= selected($form['escala_max'], $scale) ?>><?= $scale ?> puntos</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="orden">Orden</label>
                        <input type="number" min="0" class="form-control" id="orden" name="orden" value="<?= e($form['orden']) ?>">
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="activo" name="activo" value="1"<?= $form['activo'] === '1' ? ' checked' : '' ?>>
                            <label class="form-check-label" for="activo">Pregunta activa</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">¿A qué áreas aplica?</label>
                        <div class="form-text mb-2">Si no seleccionas ninguna, la pregunta aplica para todas las áreas. El evaluador siempre podrá marcarla como “No aplica” en el formulario.</div>
                        <?php if ($areas): ?>
                            <div class="d-flex flex-wrap gap-3 p-3 border rounded-3 bg-light">
                                <?php foreach ($areas as $area): ?>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="areas[]" value="<?= (int) $area['id'] ?>"
                                               id="area-<?= (int) $area['id'] ?>"<?= in_array((int) $area['id'], $selectedAreas, true) ? ' checked' : '' ?>>
                                        <label class="form-check-label fs-7" for="area-<?= (int) $area['id'] ?>">
                                            <?= e($area['nombre']) ?><?= $area['activo'] ? '' : ' (inactiva)' ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-muted fs-7 mb-0">No hay áreas registradas. La pregunta aplicará a todas.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="panel-body border-top d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i><?= $editing ? 'Guardar cambios' : 'Crear pregunta' ?></button>
                <a href="<?= url('admin/preguntas.php') ?>" class="btn btn-light">Cancelar</a>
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
                    <option value="<?= (int) $cy['id'] ?>"<?= selected($cycleFilter, $cy['id']) ?>><?= e($cy['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="categoria">Categoría</label>
            <select class="form-select form-select-sm" name="categoria" id="categoria">
                <option value="">Todas las categorías</option>
                <?php foreach ($categoriesByCycle as $cycleLabel => $cycleCats): ?>
                    <optgroup label="<?= e($cycleLabel) ?>">
                        <?php foreach ($cycleCats as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>"<?= selected($catFilter, $cat['id']) ?>><?= e($cat['nombre']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="buscar">Buscar</label>
            <input type="search" class="form-control form-control-sm" name="buscar" id="buscar" value="<?= e($search) ?>" placeholder="Texto de la pregunta">
        </div>
        <div>
            <label class="form-label" for="estado">Estado</label>
            <select class="form-select form-select-sm" name="estado" id="estado">
                <option value="">Todas</option>
                <option value="1"<?= selected($estadoFilter, '1') ?>>Activas</option>
                <option value="0"<?= selected($estadoFilter, '0') ?>>Inactivas</option>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Filtrar</button>
            <a href="<?= url('admin/preguntas.php') ?>" class="btn btn-light btn-sm" title="Limpiar filtros"><i class="bi bi-x-lg"></i></a>
        </div>
    </form>

    <div class="panel-body-tight">
        <?php if (!$questions): ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="bi bi-list-check"></i></div>
                <h4>No hay preguntas para mostrar</h4>
                <p>Ajusta los filtros o crea una nueva pregunta para el cuestionario.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-app">
                    <thead>
                        <tr>
                            <th style="width:42%">Pregunta</th>
                            <th>Categoría / Ciclo</th>
                            <th>Peso / Escala</th>
                            <th>Áreas</th>
                            <th>Respuestas</th>
                            <th>Estado</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($questions as $q): ?>
                            <?php
                            $qAreas = $questionAreasMap[(int) $q['id']] ?? [];
                            $deleteMsg = (int) $q['respuestas'] > 0
                                ? '¿Eliminar esta pregunta? También se borrarán las ' . (int) $q['respuestas'] . ' respuesta(s) registradas en las evaluaciones.'
                                : '¿Eliminar esta pregunta?';
                            ?>
                            <tr class="<?= $q['activo'] ? '' : 'opacity-50' ?>">
                                <td>
                                    <div class="fs-7" style="color:#334155;font-weight:550"><?= e($q['texto']) ?></div>
                                    <?php if ($q['ayuda']): ?>
                                        <div class="person-sub"><?= e($q['ayuda']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="fs-7">
                                    <div style="color:#334155"><?= e($q['categoria']) ?></div>
                                    <div class="person-sub"><?= e($q['ciclo_nombre'] ?: 'Sin ciclo') ?></div>
                                </td>
                                <td class="fs-7 text-muted-2">
                                    <span class="badge badge-soft bg-secondary">Peso <?= number_format((float) $q['peso'], 2) ?></span>
                                    <span class="badge badge-soft bg-secondary">0–<?= (int) $q['escala_max'] ?></span>
                                </td>
                                <td class="fs-8">
                                    <?php if (!$qAreas): ?>
                                        <span class="badge badge-soft bg-primary">Todas</span>
                                    <?php else: ?>
                                        <?php foreach (array_slice($qAreas, 0, 2) as $areaId): ?>
                                            <span class="badge badge-soft bg-secondary"><?= e($areaNames[$areaId] ?? 'Área') ?></span>
                                        <?php endforeach; ?>
                                        <?php if (count($qAreas) > 2): ?>
                                            <span class="badge badge-soft bg-secondary">+<?= count($qAreas) - 2 ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="fs-7 text-muted-2"><?= (int) $q['respuestas'] ?></td>
                                <td>
                                    <?php if ($q['activo']): ?>
                                        <span class="badge badge-soft bg-success">Activa</span>
                                    <?php else: ?>
                                        <span class="badge badge-soft bg-secondary">Inactiva</span>
                                    <?php endif; ?>
                                </td>
                                <td class="actions-cell">
                                    <a href="<?= url('admin/preguntas.php?editar=' . (int) $q['id']) ?>" class="btn btn-sm btn-light" title="Editar"><i class="bi bi-pencil"></i></a>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="accion" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int) $q['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-light" title="<?= $q['activo'] ? 'Desactivar' : 'Activar' ?>">
                                            <i class="bi <?= $q['activo'] ? 'bi-toggle-on' : 'bi-toggle-off' ?>"></i>
                                        </button>
                                    </form>
                                    <form method="post" class="d-inline" data-confirm="<?= e($deleteMsg) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="accion" value="eliminar">
                                        <input type="hidden" name="id" value="<?= (int) $q['id'] ?>">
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