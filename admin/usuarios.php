<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$pageTitle = 'Usuarios';
$pageSubtitle = 'Gestión de personas, roles y asignaciones';
$activeNav = 'usuarios';

// Activar / desactivar usuario
if (is_post() && post_str('accion') === 'toggle') {
    $id = int_val($_POST['id'] ?? 0);
    $target = fetch_one("SELECT * FROM users WHERE id = ?", [$id]);

    if (!$target) {
        flash('danger', 'El usuario no existe.');
    } elseif ($id === (int) auth_user()['id']) {
        flash('warning', 'No puedes desactivar tu propio usuario.');
    } else {
        db_exec("UPDATE users SET activo = ? WHERE id = ?", [(int) !$target['activo'], $id]);
        log_action('usuario_estado', 'Usuario #' . $id . ' ' . ($target['activo'] ? 'desactivado' : 'activado'));
        flash('success', 'Usuario ' . ($target['activo'] ? 'desactivado' : 'activado') . ' correctamente.');
    }
    redirect('admin/usuarios.php');
}

// Eliminar usuario (incluyendo sus evaluaciones asociadas)
if (is_post() && post_str('accion') === 'eliminar') {
    $id = int_val($_POST['id'] ?? 0);
    $target = fetch_one("SELECT * FROM users WHERE id = ?", [$id]);

    if (!$target) {
        flash('danger', 'El usuario no existe.');
    } elseif ($id === (int) auth_user()['id']) {
        flash('warning', 'No puedes eliminar tu propio usuario.');
    } else {
        db()->beginTransaction();
        try {
            // Desvincular como jefe en áreas y como manager de otros usuarios
            db_exec("UPDATE areas SET jefe_inmediato_id = NULL WHERE jefe_inmediato_id = ?", [$id]);
            db_exec("UPDATE areas SET jefe_area_id = NULL WHERE jefe_area_id = ?", [$id]);
            db_exec("UPDATE users SET manager_id = NULL WHERE manager_id = ?", [$id]);

            // Desvincular como evaluador y eliminar evaluaciones donde es el evaluado (y sus respuestas por cascada)
            db_exec("UPDATE evaluations SET evaluador_id = NULL WHERE evaluador_id = ?", [$id]);
            db_exec("DELETE FROM answers WHERE evaluation_id IN (SELECT id FROM evaluations WHERE evaluado_id = ?)", [$id]);
            db_exec("DELETE FROM evaluations WHERE evaluado_id = ?", [$id]);

            // Eliminar usuario
            db_exec("DELETE FROM users WHERE id = ?", [$id]);

            db()->commit();
            log_action('usuario_eliminado', 'Usuario #' . $id . ' · ' . $target['nombre']);
            flash('success', 'Usuario y sus evaluaciones asociadas eliminados correctamente.');
        } catch (Throwable $e) {
            db()->rollBack();
            flash('danger', 'No se pudo eliminar el usuario.');
        }
    }
    redirect('admin/usuarios.php');
}

$search = get_str('buscar');
$areaFilter = int_val($_GET['area'] ?? 0);
$rolFilter = get_str('rol');
$estadoFilter = get_str('estado');

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(u.nombre LIKE ? OR u.documento LIKE ? OR u.cargo LIKE ? OR u.email LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($areaFilter) {
    $where[] = 'u.area_id = ?';
    $params[] = $areaFilter;
}
if ($rolFilter !== '') {
    $where[] = 'u.rol = ?';
    $params[] = $rolFilter;
}
if ($estadoFilter !== '') {
    $where[] = 'u.activo = ?';
    $params[] = (int) $estadoFilter;
}

$sql = "SELECT u.*, a.nombre AS area_nombre, m.nombre AS manager_nombre,
               (SELECT COUNT(*) FROM evaluations e WHERE e.evaluado_id = u.id OR e.evaluador_id = u.id) AS eval_count,
               ((SELECT COUNT(*) FROM users s WHERE s.manager_id = u.id) +
                (SELECT COUNT(*) FROM areas ar WHERE ar.jefe_inmediato_id = u.id OR ar.jefe_area_id = u.id)) AS deps_count
        FROM users u
        LEFT JOIN areas a ON a.id = u.area_id
        LEFT JOIN users m ON m.id = u.manager_id";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= " ORDER BY u.activo DESC, FIELD(u.rol, 'admin', 'jefe_inmediato', 'jefe_area', 'usuario'), a.nombre, u.nombre";

$users = fetch_all($sql, $params);
$areas = fetch_all("SELECT * FROM areas ORDER BY nombre");

$totalActive = (int) fetch_value("SELECT COUNT(*) FROM users WHERE activo = 1");
$totalInactive = (int) fetch_value("SELECT COUNT(*) FROM users WHERE activo = 0");
$withoutManager = (int) fetch_value("SELECT COUNT(*) FROM users WHERE activo = 1 AND manager_id IS NULL");
$countByRole = fetch_all("SELECT rol, COUNT(*) AS total FROM users WHERE activo = 1 GROUP BY rol");
$roleCounts = [];
foreach ($countByRole as $r) {
    $roleCounts[$r['rol']] = (int) $r['total'];
}

include __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2>Usuarios</h2>
        <p><?= $totalActive ?> usuarios activos · <?= $totalInactive ?> inactivos</p>
    </div>
    <div class="page-head-actions">
        <a href="<?= url('admin/usuario-editar.php?accion=nuevo') ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-person-plus me-1"></i>Nuevo usuario
        </a>
    </div>
</div>

<?php if ($withoutManager > 0): ?>
    <div class="alert alert-warning d-flex gap-2 align-items-start">
        <i class="bi bi-exclamation-triangle-fill mt-1"></i>
        <div>
            Hay <strong><?= $withoutManager ?></strong> usuario(s) activo(s) sin evaluador asignado.
            Edita cada usuario para asignar su jefe, o define los jefes de cada área en <a href="<?= url('admin/areas.php') ?>" class="fw-semibold">Áreas</a>.
        </div>
    </div>
<?php endif; ?>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-icon bg-dark"><i class="bi bi-shield-lock"></i></div>
        <div class="stat-label">Administradores</div>
        <div class="stat-value"><?= $roleCounts['admin'] ?? 0 ?></div>
        <div class="stat-meta">Acceso total al sistema</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-indigo"><i class="bi bi-person-up"></i></div>
        <div class="stat-label">Jefes inmediatos</div>
        <div class="stat-value"><?= $roleCounts['jefe_inmediato'] ?? 0 ?></div>
        <div class="stat-meta">Evalúan a jefes de área</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-sky"><i class="bi bi-person-gear"></i></div>
        <div class="stat-label">Jefes de área</div>
        <div class="stat-value"><?= $roleCounts['jefe_area'] ?? 0 ?></div>
        <div class="stat-meta">Evalúan a sus colaboradores</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-teal"><i class="bi bi-person"></i></div>
        <div class="stat-label">Usuarios básicos</div>
        <div class="stat-value"><?= $roleCounts['usuario'] ?? 0 ?></div>
        <div class="stat-meta">Diligencian su autoevaluación</div>
    </div>
</div>

<div class="panel">
    <form method="get" class="filter-bar">
        <div>
            <label class="form-label" for="buscar">Buscar</label>
            <input type="search" class="form-control form-control-sm" name="buscar" id="buscar" value="<?= e($search) ?>" placeholder="Nombre, documento, cargo o correo">
        </div>
        <div>
            <label class="form-label" for="area">Área</label>
            <select class="form-select form-select-sm" name="area" id="area">
                <option value="">Todas las áreas</option>
                <?php foreach ($areas as $area): ?>
                    <option value="<?= (int) $area['id'] ?>"<?= selected($areaFilter, $area['id']) ?>><?= e($area['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="rol">Rol</label>
            <select class="form-select form-select-sm" name="rol" id="rol">
                <option value="">Todos los roles</option>
                <option value="admin"<?= selected($rolFilter, 'admin') ?>>Administrador</option>
                <option value="jefe_inmediato"<?= selected($rolFilter, 'jefe_inmediato') ?>>Jefe Inmediato</option>
                <option value="jefe_area"<?= selected($rolFilter, 'jefe_area') ?>>Jefe de Área</option>
                <option value="usuario"<?= selected($rolFilter, 'usuario') ?>>Usuario Básico</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="estado">Estado</label>
            <select class="form-select form-select-sm" name="estado" id="estado">
                <option value="">Todos</option>
                <option value="1"<?= selected($estadoFilter, '1') ?>>Activos</option>
                <option value="0"<?= selected($estadoFilter, '0') ?>>Inactivos</option>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Filtrar</button>
            <a href="<?= url('admin/usuarios.php') ?>" class="btn btn-light btn-sm" title="Limpiar filtros"><i class="bi bi-x-lg"></i></a>
        </div>
    </form>

    <div class="panel-body-tight">
        <?php if (!$users): ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="bi bi-person-x"></i></div>
                <h4>No se encontraron usuarios</h4>
                <p>Ajusta los filtros o crea un nuevo usuario.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-app">
                    <thead>
                        <tr>
                            <th>Persona</th>
                            <th>Área / Cargo</th>
                            <th>Rol</th>
                            <th>Evaluador</th>
                            <th>Estado</th>
                            <th>Último acceso</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <?php
                            $hasRefs = ((int) $user['eval_count'] > 0 || (int) $user['deps_count'] > 0);
                            $deleteMsg = $hasRefs
                                ? '¿Eliminar este usuario permanentemente? También se borrarán sus evaluaciones asociadas y se desvinculará de áreas/subordinados.'
                                : '¿Eliminar este usuario permanentemente? Esta acción no se puede deshacer.';
                            ?>
                            <tr class="<?= $user['activo'] ? '' : 'opacity-50' ?>">
                                <td>
                                    <div class="person-cell">
                                        <span class="avatar avatar-sm" style="background:<?= e(avatar_color($user['nombre'])) ?>"><?= e(initials($user['nombre'])) ?></span>
                                        <div>
                                            <div class="person-name"><?= e($user['nombre']) ?></div>
                                            <div class="person-sub">Doc. <?= e($user['documento']) ?><?= $user['email'] ? ' · ' . e($user['email']) : '' ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="fs-7" style="color:#334155"><?= e($user['area_nombre'] ?: 'Sin área') ?></div>
                                    <div class="person-sub"><?= e($user['cargo'] ?: '—') ?></div>
                                </td>
                                <td><?= role_badge($user['rol']) ?></td>
                                <td class="text-muted-2 fs-7"><?= e($user['manager_nombre'] ?: 'Sin asignar') ?></td>
                                <td>
                                    <?php if ($user['activo']): ?>
                                        <span class="badge badge-soft bg-success">Activo</span>
                                    <?php else: ?>
                                        <span class="badge badge-soft bg-secondary">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted-2 fs-7"><?= $user['last_login'] ? fecha_hora($user['last_login']) : 'Nunca' ?></td>
                                <td class="actions-cell">
                                    <a href="<?= url('admin/usuario-editar.php?id=' . (int) $user['id']) ?>" class="btn btn-sm btn-light" title="Editar">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <a href="<?= url('resultados.php?persona=' . (int) $user['id'] . '&ciclo=all') ?>" class="btn btn-sm btn-light" title="Ver resultados">
                                        <i class="bi bi-bar-chart"></i>
                                    </a>
                                    <?php if ((int) $user['id'] !== (int) auth_user()['id']): ?>
                                        <form method="post" class="d-inline" data-confirm="<?= $user['activo'] ? '¿Desactivar este usuario? No podrá iniciar sesión.' : '¿Activar este usuario?' ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="accion" value="toggle">
                                            <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-light" title="<?= $user['activo'] ? 'Desactivar' : 'Activar' ?>">
                                                <i class="bi <?= $user['activo'] ? 'bi-person-slash' : 'bi-person-check' ?>"></i>
                                            </button>
                                        </form>
                                        <form method="post" class="d-inline" data-confirm="<?= e($deleteMsg) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-light text-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                                        </form>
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