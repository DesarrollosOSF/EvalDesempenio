<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$pageTitle = 'Áreas';
$pageSubtitle = 'Organiza las áreas y define sus jefes responsables';
$activeNav = 'areas';

$editId = int_val($_GET['editar'] ?? $_POST['id'] ?? 0);
$showForm = isset($_GET['accion']) || $editId > 0;
$editing = $editId > 0 ? fetch_one("SELECT * FROM areas WHERE id = ?", [$editId]) : null;

if ($editId > 0 && !$editing) {
    flash('danger', 'El área no existe.');
    redirect('admin/areas.php');
}

$form = [
    'nombre' => $editing['nombre'] ?? '',
    'descripcion' => $editing['descripcion'] ?? '',
    'jefe_inmediato_id' => (string) ($editing['jefe_inmediato_id'] ?? ''),
    'jefe_area_id' => (string) ($editing['jefe_area_id'] ?? ''),
    'activo' => (string) ($editing['activo'] ?? '1'),
    'sincronizar' => '0',
];

$errors = [];

if (is_post() && post_str('accion') === 'guardar') {
    foreach ($form as $key => $value) {
        if (isset($_POST[$key])) {
            $form[$key] = is_string($_POST[$key]) ? trim($_POST[$key]) : $value;
        }
    }
    $form['activo'] = isset($_POST['activo']) ? '1' : '0';
    $form['sincronizar'] = isset($_POST['sincronizar']) ? '1' : '0';

    if ($form['nombre'] === '') {
        $errors[] = 'El nombre del área es obligatorio.';
    }

    $dup = fetch_one("SELECT id FROM areas WHERE nombre = ? AND id <> ?", [$form['nombre'], $editId]);
    if ($dup) {
        $errors[] = 'Ya existe un área con ese nombre.';
    }

    $jefeInmediatoId = $form['jefe_inmediato_id'] !== '' ? (int) $form['jefe_inmediato_id'] : null;
    if ($jefeInmediatoId !== null) {
        $valid = fetch_one("SELECT id FROM users WHERE id = ? AND activo = 1 AND rol IN ('jefe_inmediato', 'admin')", [$jefeInmediatoId]);
        if (!$valid) {
            $errors[] = 'El jefe inmediato seleccionado no es válido.';
        }
    }

    $jefeAreaId = $form['jefe_area_id'] !== '' ? (int) $form['jefe_area_id'] : null;
    if ($jefeAreaId !== null) {
        $valid = fetch_one("SELECT id FROM users WHERE id = ? AND activo = 1 AND rol = 'jefe_area'", [$jefeAreaId]);
        if (!$valid) {
            $errors[] = 'El jefe de área seleccionado no es válido.';
        }
    }

    if (!$errors) {
        if ($editing) {
            db_exec(
                "UPDATE areas SET nombre = ?, descripcion = ?, jefe_inmediato_id = ?, jefe_area_id = ?, activo = ? WHERE id = ?",
                [$form['nombre'], $form['descripcion'] ?: null, $jefeInmediatoId, $jefeAreaId, (int) $form['activo'], $editId]
            );
            $areaId = $editId;
            log_action('area_actualizada', 'Área #' . $areaId . ' · ' . $form['nombre']);
            flash('success', 'Área actualizada correctamente.');
        } else {
            db_exec(
                "INSERT INTO areas (nombre, descripcion, jefe_inmediato_id, jefe_area_id, activo) VALUES (?, ?, ?, ?, ?)",
                [$form['nombre'], $form['descripcion'] ?: null, $jefeInmediatoId, $jefeAreaId, (int) $form['activo']]
            );
            $areaId = db_last_id();
            log_action('area_creada', 'Área #' . $areaId . ' · ' . $form['nombre']);
            flash('success', 'Área creada correctamente.');
        }

        if ($form['sincronizar'] === '1') {
            // Jefe de área como evaluador de los colaboradores del área.
            if ($jefeAreaId !== null) {
                db_exec("UPDATE users SET manager_id = ? WHERE area_id = ? AND rol = 'usuario' AND activo = 1", [$jefeAreaId, $areaId]);
            }
            // Jefe inmediato como evaluador de los jefes de área.
            if ($jefeInmediatoId !== null) {
                db_exec("UPDATE users SET manager_id = ? WHERE area_id = ? AND rol = 'jefe_area' AND activo = 1", [$jefeInmediatoId, $areaId]);
            }
            if ($jefeAreaId !== null || $jefeInmediatoId !== null) {
                $activeCycle = fetch_one("SELECT id FROM cycles WHERE estado IN ('borrador', 'activo') ORDER BY (estado = 'activo') DESC, id DESC LIMIT 1");
                if ($activeCycle) {
                    $evaluations = fetch_all(
                        "SELECT e.id, u.rol FROM evaluations e JOIN users u ON u.id = e.evaluado_id WHERE u.area_id = ? AND e.cycle_id = ? AND e.estado <> 'completado'",
                        [$areaId, (int) $activeCycle['id']]
                    );
                    foreach ($evaluations as $ev) {
                        if ($ev['rol'] === 'usuario' && $jefeAreaId !== null) {
                            db_exec("UPDATE evaluations SET evaluador_id = ? WHERE id = ?", [$jefeAreaId, (int) $ev['id']]);
                        } elseif ($ev['rol'] === 'jefe_area' && $jefeInmediatoId !== null) {
                            db_exec("UPDATE evaluations SET evaluador_id = ? WHERE id = ?", [$jefeInmediatoId, (int) $ev['id']]);
                        }
                    }
                }
            }
            flash('info', 'Se actualizaron los evaluadores de los usuarios del área.');
        }

        redirect('admin/areas.php');
    }
}

// Activar / desactivar área
if (is_post() && post_str('accion') === 'toggle') {
    $id = int_val($_POST['id'] ?? 0);
    $area = fetch_one("SELECT * FROM areas WHERE id = ?", [$id]);
    if ($area) {
        db_exec("UPDATE areas SET activo = ? WHERE id = ?", [(int) !$area['activo'], $id]);
        log_action('area_estado', 'Área #' . $id . ' ' . ($area['activo'] ? 'desactivada' : 'activada'));
        flash('success', 'Área ' . ($area['activo'] ? 'desactivada' : 'activada') . ' correctamente.');
    }
    redirect('admin/areas.php');
}
// Eliminar área
if (is_post() && post_str('accion') === 'eliminar') {
    $id = int_val($_POST['id'] ?? 0);
    $area = fetch_one("SELECT * FROM areas WHERE id = ?", [$id]);
    if (!$area) {
        flash('danger', 'El área no existe.');
    } else {
        $usersCount = (int) fetch_value("SELECT COUNT(*) FROM users WHERE area_id = ?", [$id]);
        if ($usersCount > 0) {
            flash('warning', 'No se puede eliminar el área porque tiene ' . $usersCount . ' usuario(s) asignado(s). Reasígnalos o desactiva el área.');
        } else {
            db()->beginTransaction();
            try {
                db_exec("DELETE FROM question_areas WHERE area_id = ?", [$id]);
                db_exec("DELETE FROM areas WHERE id = ?", [$id]);
                db()->commit();
                log_action('area_eliminada', 'Área #' . $id . ' · ' . $area['nombre']);
                flash('success', 'Área eliminada correctamente.');
            } catch (Throwable $e) {
                db()->rollBack();
                flash('danger', 'No se pudo eliminar el área.');
            }
        }
    }
    redirect('admin/areas.php');
}

$areas = fetch_all(
    "SELECT a.*,
            ji.nombre AS jefe_inmediato_nombre,
            ja.nombre AS jefe_area_nombre,
            (SELECT COUNT(*) FROM users u WHERE u.area_id = a.id AND u.activo = 1) AS usuarios,
            (SELECT COUNT(*) FROM users u WHERE u.area_id = a.id) AS total_usuarios
     FROM areas a
     LEFT JOIN users ji ON ji.id = a.jefe_inmediato_id
     LEFT JOIN users ja ON ja.id = a.jefe_area_id
     ORDER BY a.activo DESC, a.nombre"
);

$jefesInmediatos = fetch_all(
    "SELECT u.id, u.nombre, u.rol FROM users u WHERE u.activo = 1 AND u.rol IN ('jefe_inmediato', 'admin') ORDER BY FIELD(u.rol, 'jefe_inmediato', 'admin'), u.nombre"
);
$jefesArea = fetch_all("SELECT id, nombre FROM users WHERE activo = 1 AND rol = 'jefe_area' ORDER BY nombre");

include __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2>Áreas</h2>
        <p>Define los jefes inmediatos y jefes de área responsables de cada área.</p>
    </div>
    <div class="page-head-actions">
        <?php if ($showForm): ?>
            <a href="<?= url('admin/areas.php') ?>" class="btn btn-light btn-sm"><i class="bi bi-list me-1"></i>Ver listado</a>
        <?php else: ?>
            <a href="<?= url('admin/areas.php?accion=nuevo') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Nueva área</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisa la información:</strong>
        <ul class="mb-0 mt-1 ps-3"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<?php if ($showForm): ?>
    <div class="panel mb-3">
        <div class="panel-head">
            <h3><i class="bi <?= $editing ? 'bi-pencil-square' : 'bi-plus-circle' ?>"></i><?= $editing ? 'Editar área' : 'Nueva área' ?></h3>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="id" value="<?= $editId ?>">
            <div class="panel-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required" for="nombre">Nombre del área</label>
                        <input type="text" class="form-control" id="nombre" name="nombre" value="<?= e($form['nombre']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="descripcion">Descripción</label>
                        <input type="text" class="form-control" id="descripcion" name="descripcion" value="<?= e($form['descripcion']) ?>" placeholder="Descripción breve (opcional)">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="jefe_inmediato_id">Jefe inmediato</label>
                        <select class="form-select" id="jefe_inmediato_id" name="jefe_inmediato_id">
                            <option value="">Sin asignar</option>
                            <?php foreach ($jefesInmediatos as $jefe): ?>
                                <option value="<?= (int) $jefe['id'] ?>"<?= selected($form['jefe_inmediato_id'], $jefe['id']) ?>>
                                    <?= e($jefe['nombre']) ?><?= $jefe['rol'] === 'admin' ? ' (Administrador)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Responsable de evaluar a los jefes de área.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="jefe_area_id">Jefe de área</label>
                        <select class="form-select" id="jefe_area_id" name="jefe_area_id">
                            <option value="">Sin asignar</option>
                            <?php foreach ($jefesArea as $jefe): ?>
                                <option value="<?= (int) $jefe['id'] ?>"<?= selected($form['jefe_area_id'], $jefe['id']) ?>><?= e($jefe['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Responsable de evaluar a los colaboradores del área.</div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="activo" name="activo" value="1"<?= $form['activo'] === '1' ? ' checked' : '' ?>>
                            <label class="form-check-label" for="activo">Área activa</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="sincronizar" name="sincronizar" value="1">
                            <label class="form-check-label" for="sincronizar">
                                Actualizar automáticamente los evaluadores de los usuarios del área
                            </label>
                            <div class="form-text">Colaboradores → jefe de área · Jefes de área → jefe inmediato. No modifica evaluaciones ya completadas.</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="panel-body border-top d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i><?= $editing ? 'Guardar cambios' : 'Crear área' ?></button>
                <a href="<?= url('admin/areas.php') ?>" class="btn btn-light">Cancelar</a>
            </div>
        </form>
    </div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head">
        <div>
            <h3><i class="bi bi-diagram-3"></i>Áreas registradas</h3>
            <p><?= count($areas) ?> áreas en total</p>
        </div>
    </div>
    <div class="panel-body-tight">
        <?php if (!$areas): ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="bi bi-diagram-3"></i></div>
                <h4>Aún no hay áreas</h4>
                <p>Crea la primera área para poder registrar usuarios y asignar evaluadores.</p>
                <a href="<?= url('admin/areas.php?accion=nuevo') ?>" class="btn btn-primary">Crear área</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-app">
                    <thead>
                        <tr>
                            <th>Área</th>
                            <th>Jefe inmediato</th>
                            <th>Jefe de área</th>
                            <th>Usuarios</th>
                            <th>Estado</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($areas as $area): ?>
                            <tr class="<?= $area['activo'] ? '' : 'opacity-50' ?>">
                                <td>
                                    <div class="person-name"><?= e($area['nombre']) ?></div>
                                    <div class="person-sub"><?= e($area['descripcion'] ?: 'Sin descripción') ?></div>
                                </td>
                                <td class="fs-7 <?= $area['jefe_inmediato_nombre'] ? '' : 'text-danger' ?>">
                                    <?= e($area['jefe_inmediato_nombre'] ?: 'Sin asignar') ?>
                                </td>
                                <td class="fs-7 <?= $area['jefe_area_nombre'] ? '' : 'text-danger' ?>">
                                    <?= e($area['jefe_area_nombre'] ?: 'Sin asignar') ?>
                                </td>
                                <td><span class="badge badge-soft bg-primary"><?= (int) $area['usuarios'] ?></span></td>
                                <td>
                                    <?php if ($area['activo']): ?>
                                        <span class="badge badge-soft bg-success">Activa</span>
                                    <?php else: ?>
                                        <span class="badge badge-soft bg-secondary">Inactiva</span>
                                    <?php endif; ?>
                                </td>
                                <td class="actions-cell">
                                    <a href="<?= url('admin/areas.php?editar=' . (int) $area['id']) ?>" class="btn btn-sm btn-light" title="Editar"><i class="bi bi-pencil"></i></a>
                                    <a href="<?= url('admin/usuarios.php?area=' . (int) $area['id']) ?>" class="btn btn-sm btn-light" title="Ver usuarios"><i class="bi bi-people"></i></a>
                                    <?php if ((int) $area['total_usuarios'] === 0): ?>
                                        <form method="post" class="d-inline" data-confirm="¿Eliminar esta área permanentemente?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= (int) $area['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-light text-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-light text-muted" disabled title="Tiene usuarios asignados. Reasígnalos antes de eliminar.">
                                            <i class="bi bi-trash"></i>
                                        </button>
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

<?php include __DIR__ . '/../includes/layout/footer.php'; ?>
