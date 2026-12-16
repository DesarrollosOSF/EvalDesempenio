<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$me = auth_user();
$id = int_val($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;
$user = null;

if ($isEdit) {
    $user = fetch_one("SELECT * FROM users WHERE id = ?", [$id]);
    if (!$user) {
        flash('danger', 'El usuario no existe.');
        redirect('admin/usuarios.php');
    }
}

$areas = fetch_all("SELECT * FROM areas ORDER BY activo DESC, nombre");
$managers = fetch_all(
    "SELECT u.id, u.nombre, u.rol, a.nombre AS area_nombre
     FROM users u
     LEFT JOIN areas a ON a.id = u.area_id
     WHERE u.activo = 1 AND u.rol IN ('admin', 'jefe_inmediato', 'jefe_area')
     ORDER BY FIELD(u.rol, 'admin', 'jefe_inmediato', 'jefe_area'), u.nombre"
);

$assignedAreaIds = [];
if ($isEdit) {
    $bossColumn = $user['rol'] === 'jefe_inmediato'
        ? 'jefe_inmediato_id'
        : ($user['rol'] === 'jefe_area' ? 'jefe_area_id' : null);
    if ($bossColumn !== null) {
        $assignedAreaIds = id_list(array_column(
            fetch_all("SELECT id FROM areas WHERE $bossColumn = ?", [$id]),
            'id'
        ));
    }
}

$form = [
    'nombre' => $user['nombre'] ?? '',
    'documento' => $user['documento'] ?? '',
    'email' => $user['email'] ?? '',
    'cargo' => $user['cargo'] ?? '',
    'area_id' => (string) ($user['area_id'] ?? ''),
    'rol' => $user['rol'] ?? 'usuario',
    'manager_id' => (string) ($user['manager_id'] ?? ''),
    'activo' => (string) ($user['activo'] ?? '1'),
    'area_ids' => $assignedAreaIds,
    'sync_evaluators' => '1',
];

$errors = [];

if (is_post() && post_str('accion') === 'guardar') {
    foreach ($form as $key => $value) {
        if (isset($_POST[$key])) {
            $form[$key] = is_string($_POST[$key]) ? trim($_POST[$key]) : $value;
        }
    }
    $form['activo'] = isset($_POST['activo']) ? '1' : '0';
    $form['area_ids'] = id_list($_POST['area_ids'] ?? []);
    $form['sync_evaluators'] = isset($_POST['sync_evaluators']) ? '1' : '0';

    $password = (string) ($_POST['password'] ?? '');

    if ($form['nombre'] === '') {
        $errors[] = 'El nombre es obligatorio.';
    }
    if ($form['documento'] === '') {
        $errors[] = 'El número de documento es obligatorio.';
    }
    if (!in_array($form['rol'], ['admin', 'jefe_inmediato', 'jefe_area', 'usuario'], true)) {
        $errors[] = 'El rol seleccionado no es válido.';
    }
    if (!in_array($form['activo'], ['0', '1'], true)) {
        $form['activo'] = '1';
    }

    $areaId = $form['area_id'] !== '' ? (int) $form['area_id'] : null;
    if ($areaId !== null) {
        $areaExists = fetch_one("SELECT id FROM areas WHERE id = ?", [$areaId]);
        if (!$areaExists) {
            $errors[] = 'El área seleccionada no existe.';
        }
    }

    if ($form['area_ids']) {
        $validAreaIds = id_list(array_column(fetch_all("SELECT id FROM areas"), 'id'));
        foreach ($form['area_ids'] as $assignedAreaId) {
            if (!in_array($assignedAreaId, $validAreaIds, true)) {
                $errors[] = 'Una de las áreas a cargo seleccionadas no existe.';
                break;
            }
        }
    }

    if ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'El correo electrónico no es válido.';
    }

    $dupDoc = fetch_one("SELECT id FROM users WHERE documento = ? AND id <> ?", [$form['documento'], $id]);
    if ($dupDoc) {
        $errors[] = 'Ya existe un usuario con ese número de documento.';
    }
    if ($form['email'] !== '') {
        $dupEmail = fetch_one("SELECT id FROM users WHERE email = ? AND id <> ?", [$form['email'], $id]);
        if ($dupEmail) {
            $errors[] = 'Ya existe un usuario con ese correo electrónico.';
        }
    }

    $managerId = $form['manager_id'] !== '' ? (int) $form['manager_id'] : null;
    if ($managerId !== null) {
        if ($isEdit && $managerId === $id) {
            $errors[] = 'Un usuario no puede ser su propio evaluador.';
        }
        $manager = fetch_one("SELECT id FROM users WHERE id = ? AND activo = 1 AND rol IN ('admin', 'jefe_inmediato', 'jefe_area')", [$managerId]);
        if (!$manager) {
            $errors[] = 'El evaluador seleccionado no es válido.';
        }
    }

    if ($isEdit && $id === (int) $me['id']) {
        if ($form['rol'] !== 'admin') {
            $errors[] = 'No puedes cambiar tu propio rol de administrador.';
        }
        if ($form['activo'] !== '1') {
            $errors[] = 'No puedes desactivar tu propio usuario.';
        }
    }

    if (!$isEdit) {
        if (mb_strlen($password) < 8) {
            $errors[] = 'La contraseña debe tener al menos 8 caracteres.';
        }
    } elseif ($password !== '' && mb_strlen($password) < 8) {
        $errors[] = 'La nueva contraseña debe tener al menos 8 caracteres.';
    }

    // Si no se indica evaluador, se resuelve según el rol y el área.
    if ($managerId === null) {
        $temp = [
            'id' => $isEdit ? $id : 0,
            'manager_id' => null,
            'rol' => $form['rol'],
            'area_id' => $areaId,
        ];
        $resolved = resolve_evaluator($temp);
        $managerId = $resolved ?: null;
    }

    if (!$errors) {
        $email = $form['email'] !== '' ? $form['email'] : null;

        if ($isEdit) {
            $sql = "UPDATE users SET nombre = ?, documento = ?, email = ?, cargo = ?, area_id = ?, rol = ?, manager_id = ?, activo = ?";
            $params = [
                $form['nombre'], $form['documento'], $email, $form['cargo'] ?: null,
                $areaId, $form['rol'], $managerId, (int) $form['activo'],
            ];
            if ($password !== '') {
                $sql .= ", password_hash = ?";
                $params[] = password_hash($password, PASSWORD_DEFAULT);
            }
            $sql .= " WHERE id = ?";
            $params[] = $id;
            db_exec($sql, $params);
            $userId = $id;
            log_action('usuario_actualizado', 'Usuario #' . $userId . ' · ' . $form['nombre']);
            flash('success', 'Usuario actualizado correctamente.');
        } else {
            db_exec(
                "INSERT INTO users (nombre, documento, email, password_hash, cargo, area_id, rol, manager_id, activo, must_change_password)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)",
                [
                    $form['nombre'], $form['documento'], $email,
                    password_hash($password, PASSWORD_DEFAULT),
                    $form['cargo'] ?: null, $areaId, $form['rol'], $managerId, (int) $form['activo'],
                ]
            );
            $userId = db_last_id();
            log_action('usuario_creado', 'Usuario #' . $userId . ' · ' . $form['nombre']);
            flash('success', 'Usuario creado correctamente. Ya puede iniciar sesión con su documento y contraseña.');
        }

        // Un jefe puede tener varias áreas a cargo: sincronizar todas sus asignaciones.
        sync_boss_area_assignments($userId, $form['rol'], $form['area_ids'], $form['sync_evaluators'] === '1');
        if (in_array($form['rol'], ['jefe_inmediato', 'jefe_area'], true) && !$form['area_ids']) {
            flash('info', 'El usuario no tiene áreas a cargo asignadas. Puedes asignarlas ahora o más adelante desde esta misma ficha.');
        }

        // Mantener actualizada la evaluación del ciclo activo.
        $activeCycle = fetch_one("SELECT id, estado FROM cycles WHERE estado IN ('borrador', 'activo') ORDER BY (estado = 'activo') DESC, id DESC LIMIT 1");
        if ($activeCycle && $form['activo'] === '1') {
            $evalId = ensure_evaluation($userId, (int) $activeCycle['id']);
            if ($evalId) {
                $evalRow = fetch_one("SELECT estado FROM evaluations WHERE id = ?", [$evalId]);
                if ($evalRow && $evalRow['estado'] !== 'completado') {
                    db_exec("UPDATE evaluations SET evaluador_id = ? WHERE id = ?", [$managerId, $evalId]);
                }
            }
        }

        redirect('admin/usuarios.php');
    }
}

$pageTitle = $isEdit ? 'Editar usuario' : 'Nuevo usuario';
$pageSubtitle = $isEdit ? 'Actualiza los datos y permisos de la persona' : 'Registra una persona en el sistema';
$activeNav = 'usuarios';

include __DIR__ . '/../includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2><?= $isEdit ? 'Editar usuario' : 'Nuevo usuario' ?></h2>
        <p><?= $isEdit ? e($user['nombre']) : 'Completa la información de la persona' ?></p>
    </div>
    <div class="page-head-actions">
        <a href="<?= url('admin/usuarios.php') ?>" class="btn btn-light btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisa la información:</strong>
        <ul class="mb-0 mt-1 ps-3">
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" data-single-submit>
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id" value="<?= $id ?>">

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="form-section">
                <div class="form-section-head"><i class="bi bi-person-vcard text-brand"></i>Datos personales</div>
                <div class="form-section-body">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label required" for="nombre">Nombre completo</label>
                            <input type="text" class="form-control" id="nombre" name="nombre" value="<?= e($form['nombre']) ?>" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label required" for="documento">Número de documento</label>
                            <input type="text" class="form-control" id="documento" name="documento" value="<?= e($form['documento']) ?>" required>
                            <div class="form-text">Será su usuario para iniciar sesión.</div>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label" for="email">Correo electrónico</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?= e($form['email']) ?>" placeholder="opcional@empresa.com">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="cargo">Cargo</label>
                            <input type="text" class="form-control" id="cargo" name="cargo" value="<?= e($form['cargo']) ?>" placeholder="Ej. Analista de compras">
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-section">
                <div class="form-section-head"><i class="bi bi-diagram-3 text-brand"></i>Asignación y permisos</div>
                <div class="form-section-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="area_id">Área principal</label>
                            <select class="form-select" id="area_id" name="area_id">
                                <option value="">Sin área</option>
                                <?php foreach ($areas as $area): ?>
                                    <option value="<?= (int) $area['id'] ?>"<?= selected($form['area_id'], $area['id']) ?>><?= e($area['nombre']) ?><?= $area['activo'] ? '' : ' (inactiva)' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="rol">Rol</label>
                            <select class="form-select" id="rol" name="rol" required>
                                <option value="usuario"<?= selected($form['rol'], 'usuario') ?>>Usuario Básico</option>
                                <option value="jefe_area"<?= selected($form['rol'], 'jefe_area') ?>>Jefe de Área</option>
                                <option value="jefe_inmediato"<?= selected($form['rol'], 'jefe_inmediato') ?>>Jefe Inmediato</option>
                                <option value="admin"<?= selected($form['rol'], 'admin') ?>>Administrador</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="manager_id">Evaluador asignado</label>
                            <select class="form-select" id="manager_id" name="manager_id">
                                <option value="">Automático según el área y el rol</option>
                                <?php foreach ($managers as $manager): ?>
                                    <?php if ($isEdit && (int) $manager['id'] === $id) continue; ?>
                                    <option value="<?= (int) $manager['id'] ?>"<?= selected($form['manager_id'], $manager['id']) ?>>
                                        <?= e($manager['nombre']) ?> — <?= e(role_label($manager['rol'])) ?><?= $manager['area_nombre'] ? ' · ' . e($manager['area_nombre']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">
                                Si lo dejas vacío, el sistema asignará como evaluador al jefe del área según el rol:
                                jefe inmediato → administrador; jefe de área → jefe inmediato del área; usuario → jefe de área;
                                administrador → otro administrador activo.
                            </div>
                        </div>

                        <div class="col-12<?= in_array($form['rol'], ['jefe_inmediato', 'jefe_area'], true) ? '' : ' d-none' ?>" data-role-area-picker>
                            <div class="form-section-subhead">
                                <i class="bi bi-diagram-3 text-brand"></i>
                                Áreas a cargo
                            </div>
                            <div class="form-text mb-2">
                                Selecciona todas las áreas que este jefe supervisa. Un mismo jefe inmediato puede tener a su cargo
                                varias áreas (por ejemplo, cartera, compras, contabilidad y tesorería).
                            </div>
                            <?php if ($areas): ?>
                                <div class="area-picker">
                                    <?php foreach ($areas as $area): ?>
                                        <label class="form-check">
                                            <input class="form-check-input" type="checkbox" name="area_ids[]"
                                                   value="<?= (int) $area['id'] ?>"
                                                   id="boss-area-<?= (int) $area['id'] ?>"
                                                   <?= in_array((int) $area['id'], $form['area_ids'], true) ? ' checked' : '' ?>>
                                            <span class="form-check-label fs-7">
                                                <?= e($area['nombre']) ?><?= $area['activo'] ? '' : ' (inactiva)' ?>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-muted fs-7 mb-0">No hay áreas registradas. Crea primero las áreas en <a href="<?= url('admin/areas.php') ?>">Áreas</a>.</p>
                            <?php endif; ?>
                            <div class="form-check mt-3">
                                <input class="form-check-input" type="checkbox" id="sync_evaluators" name="sync_evaluators" value="1"
                                       <?= $form['sync_evaluators'] === '1' ? ' checked' : '' ?>>
                                <label class="form-check-label fs-7" for="sync_evaluators">
                                    Actualizar automáticamente el evaluador de los jefes de área / colaboradores de estas áreas
                                </label>
                                <div class="form-text">No modifica las evaluaciones que ya están completadas.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-section">
                <div class="form-section-head"><i class="bi bi-key text-brand"></i>Acceso</div>
                <div class="form-section-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label <?= $isEdit ? '' : 'required' ?>" for="password">
                                <?= $isEdit ? 'Nueva contraseña' : 'Contraseña' ?>
                            </label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="password" name="password" minlength="8"
                                       <?= $isEdit ? '' : 'required' ?> autocomplete="new-password"
                                       placeholder="<?= $isEdit ? 'Dejar vacío para conservarla' : 'Mínimo 8 caracteres' ?>">
                                <button class="btn btn-light border" type="button" data-toggle-password="#password" tabindex="-1"><i class="bi bi-eye"></i></button>
                            </div>
                            <div class="form-text"><?= $isEdit ? 'Solo se actualiza si escribes una nueva contraseña.' : 'Entrega esta contraseña al usuario.' ?></div>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="activo" name="activo" value="1"<?= $form['activo'] === '1' ? ' checked' : '' ?>>
                                <label class="form-check-label" for="activo">Usuario activo</label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 mb-4">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i><?= $isEdit ? 'Guardar cambios' : 'Crear usuario' ?></button>
                <a href="<?= url('admin/usuarios.php') ?>" class="btn btn-light">Cancelar</a>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="panel mb-3">
                <div class="panel-head">
                    <h3><i class="bi bi-info-circle"></i>Roles y permisos</h3>
                </div>
                <div class="panel-body">
                    <div class="d-grid gap-3">
                        <div>
                            <div class="mb-1"><?= role_badge('admin') ?></div>
                            <div class="fs-8 text-muted-2">Gestiona usuarios, áreas, cuestionario y ciclos. Consulta y exporta todos los resultados. Puede evaluar a cualquier colaborador y ser asignado como evaluador de otro administrador.</div>
                        </div>
                        <div>
                            <div class="mb-1"><?= role_badge('jefe_inmediato') ?></div>
                            <div class="fs-8 text-muted-2">Evalúa a los jefes de área y consulta los resultados de las áreas a su cargo.</div>
                        </div>
                        <div>
                            <div class="mb-1"><?= role_badge('jefe_area') ?></div>
                            <div class="fs-8 text-muted-2">Evalúa a los colaboradores de su área y consulta sus resultados.</div>
                        </div>
                        <div>
                            <div class="mb-1"><?= role_badge('usuario') ?></div>
                            <div class="fs-8 text-muted-2">Diligencia su autoevaluación y consulta únicamente sus propios resultados.</div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($isEdit): ?>
                <div class="panel">
                    <div class="panel-head"><h3><i class="bi bi-clock-history"></i>Información</h3></div>
                    <div class="panel-body">
                        <div class="d-flex justify-content-between fs-7 mb-2">
                            <span class="text-muted-2">Creado</span>
                            <span class="fw-semibold"><?= fecha($user['created_at']) ?></span>
                        </div>
                        <div class="d-flex justify-content-between fs-7 mb-2">
                            <span class="text-muted-2">Último acceso</span>
                            <span class="fw-semibold"><?= $user['last_login'] ? fecha_hora($user['last_login']) : 'Nunca' ?></span>
                        </div>
                        <div class="d-flex justify-content-between fs-7">
                            <span class="text-muted-2">Área actual</span>
                            <span class="fw-semibold"><?= e($user['area_id'] ? (fetch_value("SELECT nombre FROM areas WHERE id = ?", [$user['area_id']]) ?: '—') : '—') ?></span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php include __DIR__ . '/../includes/layout/footer.php'; ?>
