<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$me = auth_user();
$pageTitle = 'Mi perfil';
$pageSubtitle = 'Información personal y seguridad de la cuenta';
$activeNav = 'perfil';

$errors = [];

if (is_post() && post_str('accion') === 'password') {
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if (!password_verify($current, $me['password_hash'])) {
        $errors[] = 'La contraseña actual no es correcta.';
    }
    if (mb_strlen($new) < 8) {
        $errors[] = 'La nueva contraseña debe tener al menos 8 caracteres.';
    }
    if ($new !== $confirm) {
        $errors[] = 'La confirmación de la nueva contraseña no coincide.';
    }
    if ($new !== '' && $new === $current) {
        $errors[] = 'La nueva contraseña debe ser diferente a la actual.';
    }

    if (!$errors) {
        db_exec("UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?", [
            password_hash($new, PASSWORD_DEFAULT),
            (int) $me['id'],
        ]);
        log_action('password_cambiada', 'Cambio de contraseña');
        flash('success', 'Tu contraseña fue actualizada correctamente.');
        redirect('perfil.php');
    }
}

$cycle = active_cycle();
$myEvaluation = $cycle ? evaluation_for_user_cycle((int) $me['id'], (int) $cycle['id']) : null;
$managerName = $me['manager_id'] ? fetch_value("SELECT nombre FROM users WHERE id = ?", [(int) $me['manager_id']]) : null;

include __DIR__ . '/includes/layout/header.php';
?>

<div class="page-head">
    <div>
        <h2>Mi perfil</h2>
        <p>Consulta tus datos y administra la seguridad de tu cuenta.</p>
    </div>
    <?php if ($me['rol'] !== 'admin'): ?>
        <div class="page-head-actions">
            <a href="<?= url('mi-evaluacion.php') ?>" class="btn btn-light btn-sm"><i class="bi bi-clipboard-check me-1"></i>Mi evaluación</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisa la información:</strong>
        <ul class="mb-0 mt-1 ps-3"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="panel h-100">
            <div class="panel-body text-center py-4">
                <span class="avatar avatar-lg mx-auto mb-3" style="background:<?= e(avatar_color($me['nombre'])) ?>;width:80px;height:80px;font-size:1.6rem"><?= e(initials($me['nombre'])) ?></span>
                <h3 class="fw-bold mb-1" style="color:#0f172a;font-size:1.15rem"><?= e($me['nombre']) ?></h3>
                <p class="text-muted-2 fs-7 mb-2"><?= e($me['cargo'] ?: 'Sin cargo registrado') ?></p>
                <div><?= role_badge($me['rol']) ?></div>
            </div>
            <div class="panel-body border-top pt-3">
                <div class="d-flex justify-content-between py-2 border-bottom fs-7">
                    <span class="text-muted-2">Documento</span>
                    <span class="fw-semibold"><?= e($me['documento']) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom fs-7">
                    <span class="text-muted-2">Correo</span>
                    <span class="fw-semibold"><?= e($me['email'] ?: '—') ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom fs-7">
                    <span class="text-muted-2">Área</span>
                    <span class="fw-semibold"><?= e($me['area_nombre'] ?: '—') ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom fs-7">
                    <span class="text-muted-2">Evaluador</span>
                    <span class="fw-semibold"><?= e($managerName ?: 'Sin asignar') ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 fs-7">
                    <span class="text-muted-2">Último acceso</span>
                    <span class="fw-semibold"><?= $me['last_login'] ? fecha_hora($me['last_login']) : '—' ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="panel mb-3">
            <div class="panel-head">
                <div>
                    <h3><i class="bi bi-shield-lock"></i>Cambiar contraseña</h3>
                    <p>Usa una contraseña segura de al menos 8 caracteres.</p>
                </div>
            </div>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="password">
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label required" for="current_password">Contraseña actual</label>
                            <input type="password" class="form-control" id="current_password" name="current_password" required autocomplete="current-password">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="new_password">Nueva contraseña</label>
                            <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" required autocomplete="new-password">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="confirm_password">Confirmar nueva contraseña</label>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="8" required autocomplete="new-password">
                        </div>
                    </div>
                </div>
                <div class="panel-body border-top">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-key me-1"></i>Actualizar contraseña</button>
                </div>
            </form>
        </div>

        <?php if ($me['rol'] !== 'admin'): ?>
            <div class="panel">
                <div class="panel-head">
                    <div>
                        <h3><i class="bi bi-clipboard-check"></i>Mi evaluación actual</h3>
                        <p><?= $cycle ? e($cycle['nombre']) : 'Sin ciclo activo' ?></p>
                    </div>
                </div>
                <div class="panel-body">
                    <?php if ($myEvaluation): ?>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div>
                                <div class="mb-1"><?= evaluation_status_badge($myEvaluation['estado']) ?></div>
                                <div class="fs-7 text-muted-2">Evaluador: <?= e($myEvaluation['evaluador_nombre'] ?: 'Sin asignar') ?></div>
                            </div>
                            <a href="<?= url('mi-evaluacion.php') ?>" class="btn btn-sm btn-primary">
                                <?= $myEvaluation['estado'] === 'pendiente' ? 'Diligenciar' : 'Ver evaluación' ?> <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </div>
                    <?php else: ?>
                        <p class="fs-7 text-muted-2 mb-0">No tienes una evaluación asignada en el ciclo actual.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/layout/footer.php'; ?>
