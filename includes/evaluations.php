<?php
/**
 * Lógica de evaluaciones, permisos y cálculo de resultados.
 */
declare(strict_types=1);

// ---------- Ciclos ----------
function all_cycles(bool $onlyOpen = false): array
{
    $sql = "SELECT * FROM cycles";
    if ($onlyOpen) {
        $sql .= " WHERE estado <> 'cerrado'";
    }
    $sql .= " ORDER BY fecha_inicio DESC, id DESC";
    return fetch_all($sql);
}

function active_cycle(): ?array
{
    return fetch_one("SELECT * FROM cycles WHERE estado = 'activo' ORDER BY id DESC LIMIT 1");
}

function cycle_by_id(int $id): ?array
{
    return fetch_one("SELECT * FROM cycles WHERE id = ?", [$id]);
}

function cycle_status_label(string $estado): string
{
    return match ($estado) {
        'borrador' => 'Borrador',
        'activo'   => 'Activo',
        'cerrado'  => 'Cerrado',
        default    => ucfirst($estado),
    };
}

function cycle_status_badge(string $estado): string
{
    $map = ['borrador' => 'bg-secondary', 'activo' => 'bg-success', 'cerrado' => 'bg-dark'];
    return '<span class="badge ' . ($map[$estado] ?? 'bg-secondary') . '">' . e(cycle_status_label($estado)) . '</span>';
}

function evaluation_status_label(string $estado): string
{
    return match ($estado) {
        'pendiente'    => 'Pendiente autoevaluación',
        'autoevaluado' => 'Pendiente evaluación del jefe',
        'completado'   => 'Completada',
        default        => ucfirst($estado),
    };
}

function evaluation_status_badge(string $estado): string
{
    $map = [
        'pendiente'    => 'bg-warning text-dark',
        'autoevaluado' => 'bg-info text-dark',
        'completado'   => 'bg-success',
    ];
    return '<span class="badge ' . ($map[$estado] ?? 'bg-secondary') . '">' . e(evaluation_status_label($estado)) . '</span>';
}

/** Etiqueta corta para tablas. */
function evaluation_status_short(string $estado): string
{
    return match ($estado) {
        'pendiente'    => 'Autoevaluación',
        'autoevaluado' => 'Eval. jefe',
        'completado'   => 'Completada',
        default        => ucfirst($estado),
    };
}

// ---------- Evaluadores ----------
/**
 * Determina quién debe evaluar a un usuario.
 * Prioridad: evaluador explícito -> jefe del área -> administrador.
 */
function resolve_evaluator(array $user): ?int
{
    $userId = (int) $user['id'];

    if (!empty($user['manager_id'])) {
        $manager = fetch_one(
            "SELECT id FROM users WHERE id = ? AND activo = 1 AND id <> ?",
            [(int) $user['manager_id'], $userId]
        );
        if ($manager) {
            return (int) $manager['id'];
        }
    }

    $rol = (string) ($user['rol'] ?? '');

    if ($rol === 'jefe_inmediato') {
        $admin = fetch_one("SELECT id FROM users WHERE rol = 'admin' AND activo = 1 ORDER BY id LIMIT 1");
        return $admin ? (int) $admin['id'] : null;
    }

    if (!empty($user['area_id'])) {
        $area = fetch_one("SELECT jefe_area_id, jefe_inmediato_id FROM areas WHERE id = ?", [(int) $user['area_id']]);
        if ($area) {
            $candidate = null;
            if ($rol === 'usuario') {
                $candidate = (int) ($area['jefe_area_id'] ?? 0);
            } elseif ($rol === 'jefe_area') {
                $candidate = (int) ($area['jefe_inmediato_id'] ?? 0);
            } elseif ($rol === 'jefe_inmediato') {
                $candidate = (int) ($area['jefe_inmediato_id'] ?? 0);
            }
            if ($candidate > 0 && $candidate !== $userId) {
                $valid = fetch_one("SELECT id FROM users WHERE id = ? AND activo = 1", [$candidate]);
                if ($valid) {
                    return $candidate;
                }
            }
        }
    }

    // Último recurso: el administrador activo se encarga de la evaluación.
    $admin = fetch_one("SELECT id FROM users WHERE rol = 'admin' AND activo = 1 AND id <> ? ORDER BY id LIMIT 1", [$userId]);
    return $admin ? (int) $admin['id'] : null;
}

// ---------- Evaluaciones ----------
function ensure_evaluation(int $evaluadoId, int $cycleId): ?int
{
    $existing = fetch_one(
        "SELECT id, evaluador_id FROM evaluations WHERE cycle_id = ? AND evaluado_id = ?",
        [$cycleId, $evaluadoId]
    );

    if ($existing) {
        if (empty($existing['evaluador_id'])) {
            $user = fetch_one("SELECT u.*, a.jefe_area_id, a.jefe_inmediato_id FROM users u LEFT JOIN areas a ON a.id = u.area_id WHERE u.id = ?", [$evaluadoId]);
            if ($user) {
                $evaluator = resolve_evaluator($user);
                if ($evaluator) {
                    db_exec("UPDATE evaluations SET evaluador_id = ? WHERE id = ?", [$evaluator, (int) $existing['id']]);
                }
            }
        }
        return (int) $existing['id'];
    }

    $user = fetch_one("SELECT u.*, a.jefe_area_id, a.jefe_inmediato_id FROM users u LEFT JOIN areas a ON a.id = u.area_id WHERE u.id = ?", [$evaluadoId]);
    if (!$user) {
        return null;
    }

    $evaluator = resolve_evaluator($user);

    db_exec(
        "INSERT INTO evaluations (cycle_id, evaluado_id, evaluador_id, estado, created_at)
         VALUES (?, ?, ?, 'pendiente', NOW())",
        [$cycleId, $evaluadoId, $evaluator]
    );
    $evalId = db_last_id();
    ensure_answers($evalId);
    return $evalId;
}

function ensure_answers(int $evaluationId): void
{
    $evaluation = fetch_one(
        "SELECT e.id, e.cycle_id, u.area_id
         FROM evaluations e
         JOIN users u ON u.id = e.evaluado_id
         WHERE e.id = ?",
        [$evaluationId]
    );
    if (!$evaluation) {
        return;
    }

    $areaId = (int) ($evaluation['area_id'] ?? 0);
    $cycleId = (int) ($evaluation['cycle_id'] ?? 0);

    $questions = fetch_all(
        "SELECT q.id,
                CASE
                    WHEN EXISTS (SELECT 1 FROM question_areas qa WHERE qa.question_id = q.id)
                    THEN EXISTS (SELECT 1 FROM question_areas qa2 WHERE qa2.question_id = q.id AND qa2.area_id = ?)
                    ELSE 1
                END AS aplica
         FROM questions q
         JOIN categories c ON c.id = q.category_id
         WHERE q.activo = 1 AND c.activo = 1 AND c.cycle_id = ?",
        [$areaId, $cycleId]
    );

    if (!$questions) {
        return;
    }

    $stmt = db()->prepare(
        "INSERT IGNORE INTO answers (evaluation_id, question_id, aplica, self_score, boss_score, observacion)
         VALUES (?, ?, ?, NULL, NULL, NULL)"
    );

    db()->beginTransaction();
    try {
        foreach ($questions as $q) {
            $stmt->execute([$evaluationId, (int) $q['id'], (int) $q['aplica']]);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

/**
 * Clona las categorías y preguntas (con sus áreas asociadas) de un ciclo a otro.
 */
function clone_cycle_questionnaire(int $sourceCycleId, int $targetCycleId): array
{
    $stats = ['categories' => 0, 'questions' => 0];
    if ($sourceCycleId <= 0 || $targetCycleId <= 0 || $sourceCycleId === $targetCycleId) {
        return $stats;
    }

    $sourceCategories = fetch_all(
        "SELECT * FROM categories WHERE cycle_id = ? ORDER BY orden, id",
        [$sourceCycleId]
    );
    if (!$sourceCategories) {
        return $stats;
    }

    $stmtCat = db()->prepare(
        "INSERT INTO categories (cycle_id, nombre, descripcion, orden, activo) VALUES (?, ?, ?, ?, ?)"
    );
    $stmtQ = db()->prepare(
        "INSERT INTO questions (category_id, texto, ayuda, peso, escala_max, orden, activo) VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $stmtQA = db()->prepare(
        "INSERT IGNORE INTO question_areas (question_id, area_id) VALUES (?, ?)"
    );

    db()->beginTransaction();
    try {
        foreach ($sourceCategories as $cat) {
            $exists = fetch_one(
                "SELECT id FROM categories WHERE cycle_id = ? AND nombre = ?",
                [$targetCycleId, $cat['nombre']]
            );
            if ($exists) {
                $newCatId = (int) $exists['id'];
            } else {
                $stmtCat->execute([
                    $targetCycleId,
                    $cat['nombre'],
                    $cat['descripcion'],
                    (int) $cat['orden'],
                    (int) $cat['activo'],
                ]);
                $newCatId = db_last_id();
                $stats['categories']++;
            }

            $questions = fetch_all(
                "SELECT * FROM questions WHERE category_id = ? ORDER BY orden, id",
                [(int) $cat['id']]
            );
            foreach ($questions as $q) {
                $stmtQ->execute([
                    $newCatId,
                    $q['texto'],
                    $q['ayuda'],
                    1.00,
                    100,
                    (int) $q['orden'],
                    (int) $q['activo'],
                ]);
                $newQId = db_last_id();
                $stats['questions']++;

                $areas = fetch_all("SELECT area_id FROM question_areas WHERE question_id = ?", [(int) $q['id']]);
                foreach ($areas as $ar) {
                    $stmtQA->execute([$newQId, (int) $ar['area_id']]);
                }
            }
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }

    return $stats;
}

function evaluation_by_id(int $id): ?array
{
    return fetch_one(
        "SELECT e.*, c.nombre AS ciclo_nombre, c.estado AS ciclo_estado, c.fecha_inicio, c.fecha_fin,
                u.nombre AS evaluado_nombre, u.documento, u.cargo, u.rol AS evaluado_rol, u.area_id,
                a.nombre AS area_nombre,
                ev.nombre AS evaluador_nombre, ev.rol AS evaluador_rol
         FROM evaluations e
         JOIN cycles c ON c.id = e.cycle_id
         JOIN users u ON u.id = e.evaluado_id
         LEFT JOIN areas a ON a.id = u.area_id
         LEFT JOIN users ev ON ev.id = e.evaluador_id
         WHERE e.id = ?",
        [$id]
    );
}

function evaluation_for_user_cycle(int $userId, int $cycleId): ?array
{
    $row = fetch_one("SELECT id FROM evaluations WHERE evaluado_id = ? AND cycle_id = ?", [$userId, $cycleId]);
    if ($row) {
        return evaluation_by_id((int) $row['id']);
    }
    return null;
}

/**
 * Genera las evaluaciones del ciclo para todos los usuarios activos.
 * Devuelve estadísticas del proceso.
 */
function generate_cycle_evaluations(int $cycleId): array
{
    $cycle = cycle_by_id($cycleId);
    $stats = ['creados' => 0, 'existentes' => 0, 'sin_evaluador' => 0, 'cycle' => $cycle];

    if (!$cycle || $cycle['estado'] === 'cerrado') {
        return $stats;
    }

    $users = fetch_all(
        "SELECT u.*, a.jefe_area_id, a.jefe_inmediato_id
         FROM users u
         LEFT JOIN areas a ON a.id = u.area_id
         WHERE u.activo = 1
         ORDER BY u.id"
    );

    foreach ($users as $user) {
        $existing = fetch_one(
            "SELECT id, evaluador_id FROM evaluations WHERE cycle_id = ? AND evaluado_id = ?",
            [$cycleId, (int) $user['id']]
        );

        if ($existing) {
            $stats['existentes']++;
            if (empty($existing['evaluador_id'])) {
                $evaluator = resolve_evaluator($user);
                if ($evaluator) {
                    db_exec("UPDATE evaluations SET evaluador_id = ? WHERE id = ?", [$evaluator, (int) $existing['id']]);
                    $stats['creados']++;
                } else {
                    $stats['sin_evaluador']++;
                }
            }
            continue;
        }

        $evaluator = resolve_evaluator($user);
        if (!$evaluator) {
            $stats['sin_evaluador']++;
        }

        db_exec(
            "INSERT INTO evaluations (cycle_id, evaluado_id, evaluador_id, estado, created_at)
             VALUES (?, ?, ?, 'pendiente', NOW())",
            [$cycleId, (int) $user['id'], $evaluator]
        );
        ensure_answers(db_last_id());
        $stats['creados']++;
    }

    return $stats;
}

/**
 * Sincroniza las áreas a cargo de un jefe inmediato o jefe de área.
 * Un jefe puede quedar a cargo de varias áreas; las áreas que ya no estén
 * seleccionadas quedan sin ese responsable.
 */
function sync_boss_area_assignments(int $userId, string $rol, array $areaIds, bool $syncEvaluators = true): void
{
    $column = match ($rol) {
        'jefe_inmediato' => 'jefe_inmediato_id',
        'jefe_area'      => 'jefe_area_id',
        default          => null,
    };

    $areaIds = id_list($areaIds);

    if ($column === null) {
        // El usuario dejó de ser jefe: retirar sus áreas y recalcular evaluadores.
        $affected = id_list(array_column(
            fetch_all("SELECT id FROM areas WHERE jefe_inmediato_id = ? OR jefe_area_id = ?", [$userId, $userId]),
            'id'
        ));
        db_exec("UPDATE areas SET jefe_inmediato_id = NULL WHERE jefe_inmediato_id = ?", [$userId]);
        db_exec("UPDATE areas SET jefe_area_id = NULL WHERE jefe_area_id = ?", [$userId]);

        if ($syncEvaluators && $affected) {
            $cycle = fetch_one("SELECT id FROM cycles WHERE estado IN ('borrador', 'activo') ORDER BY (estado = 'activo') DESC, id DESC LIMIT 1");
            $in = sql_placeholders($affected);

            // Quienes dependían de este jefe vuelven a resolver su evaluador.
            $dependencySql = "u.area_id IN ($in) AND u.activo = 1 AND u.rol IN ('jefe_area', 'usuario')
                              AND (u.manager_id = ?";
            $dependencyParams = array_merge($affected, [$userId]);

            if ($cycle) {
                $dependencySql .= " OR EXISTS (
                    SELECT 1 FROM evaluations e
                    WHERE e.evaluado_id = u.id AND e.cycle_id = ?
                      AND e.evaluador_id = ? AND e.estado <> 'completado'
                )";
                $dependencyParams[] = (int) $cycle['id'];
                $dependencyParams[] = $userId;
            }

            $dependencySql .= ')';
            $dependents = fetch_all("SELECT u.* FROM users u WHERE $dependencySql", $dependencyParams);

            db_exec(
                "UPDATE users SET manager_id = NULL WHERE manager_id = ? AND area_id IN ($in)",
                array_merge([$userId], $affected)
            );

            foreach ($dependents as $dependent) {
                if ((int) ($dependent['manager_id'] ?? 0) === $userId) {
                    $dependent['manager_id'] = null;
                }
                $newEvaluator = resolve_evaluator($dependent);
                db_exec("UPDATE users SET manager_id = ? WHERE id = ?", [$newEvaluator, (int) $dependent['id']]);
                if ($cycle) {
                    db_exec(
                        "UPDATE evaluations SET evaluador_id = ?
                         WHERE cycle_id = ? AND evaluado_id = ? AND estado <> 'completado'",
                        [$newEvaluator, (int) $cycle['id'], (int) $dependent['id']]
                    );
                }
            }
        }
        return;
    }

    $affected = id_list(array_column(
        fetch_all("SELECT id FROM areas WHERE $column = ?", [$userId]),
        'id'
    ));
    $affected = id_list(array_merge($affected, $areaIds));

    if ($areaIds) {
        $in = sql_placeholders($areaIds);
        db_exec(
            "UPDATE areas SET $column = NULL WHERE $column = ? AND id NOT IN ($in)",
            array_merge([$userId], $areaIds)
        );
        db_exec(
            "UPDATE areas SET $column = ? WHERE id IN ($in)",
            array_merge([$userId], $areaIds)
        );
    } else {
        db_exec("UPDATE areas SET $column = NULL WHERE $column = ?", [$userId]);
    }

    if (!$syncEvaluators || !$affected) {
        return;
    }

    $targetRole = $rol === 'jefe_inmediato' ? 'jefe_area' : 'usuario';
    $cycle = fetch_one("SELECT id FROM cycles WHERE estado IN ('borrador', 'activo') ORDER BY (estado = 'activo') DESC, id DESC LIMIT 1");

    foreach ($affected as $areaId) {
        $area = fetch_one("SELECT jefe_inmediato_id, jefe_area_id FROM areas WHERE id = ?", [$areaId]);
        if (!$area) {
            continue;
        }
        $bossId = $rol === 'jefe_inmediato'
            ? (int) ($area['jefe_inmediato_id'] ?? 0)
            : (int) ($area['jefe_area_id'] ?? 0);
        $bossId = $bossId > 0 ? $bossId : null;

        db_exec(
            "UPDATE users SET manager_id = ? WHERE area_id = ? AND rol = ? AND activo = 1",
            [$bossId, $areaId, $targetRole]
        );

        if ($cycle) {
            db_exec(
                "UPDATE evaluations e
                 JOIN users u ON u.id = e.evaluado_id
                 SET e.evaluador_id = ?
                 WHERE e.cycle_id = ? AND u.area_id = ? AND u.rol = ? AND e.estado <> 'completado'",
                [$bossId, (int) $cycle['id'], $areaId, $targetRole]
            );
        }
    }
}

// ---------- Preguntas y respuestas ----------
function all_categories(bool $onlyActive = false, ?int $cycleId = null): array
{
    $where = [];
    $params = [];
    if ($onlyActive) {
        $where[] = 'c.activo = 1';
    }
    if ($cycleId !== null && $cycleId > 0) {
        $where[] = 'c.cycle_id = ?';
        $params[] = $cycleId;
    }

    $sql = "SELECT c.*, cy.nombre AS ciclo_nombre, cy.estado AS ciclo_estado
            FROM categories c
            LEFT JOIN cycles cy ON cy.id = c.cycle_id";
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " ORDER BY cy.fecha_inicio DESC, c.cycle_id DESC, c.orden, c.id";
    return fetch_all($sql, $params);
}

function categories_map(?int $cycleId = null, bool $onlyActive = false): array
{
    $map = [];
    foreach (all_categories($onlyActive, $cycleId) as $cat) {
        $map[(int) $cat['id']] = $cat;
    }
    return $map;
}

function questions_with_categories(bool $onlyActive = true, ?int $cycleId = null): array
{
    $where = [];
    $params = [];
    if ($onlyActive) {
        $where[] = 'q.activo = 1 AND c.activo = 1';
    }
    if ($cycleId !== null && $cycleId > 0) {
        $where[] = 'c.cycle_id = ?';
        $params[] = $cycleId;
    }

    $sql = "SELECT q.*, c.cycle_id, c.nombre AS categoria, c.orden AS categoria_orden,
                   cy.nombre AS ciclo_nombre
            FROM questions q
            JOIN categories c ON c.id = q.category_id
            LEFT JOIN cycles cy ON cy.id = c.cycle_id";
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " ORDER BY c.orden, c.id, q.orden, q.id";
    return fetch_all($sql, $params);
}

function questions_map(bool $onlyActive = true, ?int $cycleId = null): array
{
    $map = [];
    foreach (questions_with_categories($onlyActive, $cycleId) as $q) {
        $map[(int) $q['id']] = $q;
    }
    return $map;
}

function answers_for_evaluation(int $evaluationId): array
{
    $rows = fetch_all("SELECT * FROM answers WHERE evaluation_id = ?", [$evaluationId]);
    $map = [];
    foreach ($rows as $row) {
        $map[(int) $row['question_id']] = $row;
    }
    return $map;
}

// ---------- Acciones de mejora e indicadores por área ----------
/**
 * Crea las tablas de acciones de mejora e indicadores en instalaciones
 * existentes. En instalaciones nuevas ya vienen en database/schema.sql.
 */
function ensure_schema_extensions(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $hasActions = (bool) db()->query("SHOW TABLES LIKE 'improvement_actions'")->fetchColumn();
        $hasIndicators = (bool) db()->query("SHOW TABLES LIKE 'evaluation_indicators'")->fetchColumn();
        if ($hasActions && $hasIndicators) {
            return;
        }

        db()->exec(
            "CREATE TABLE IF NOT EXISTS improvement_actions (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                evaluation_id INT UNSIGNED NOT NULL,
                origen ENUM('autoevaluacion','jefe') NOT NULL DEFAULT 'autoevaluacion',
                accion TEXT NOT NULL,
                fecha_seguimiento DATE NULL,
                created_by INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_improvement_eval (evaluation_id),
                KEY idx_improvement_origen (origen),
                CONSTRAINT fk_improvement_eval FOREIGN KEY (evaluation_id) REFERENCES evaluations (id) ON DELETE CASCADE,
                CONSTRAINT fk_improvement_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        db()->exec(
            "CREATE TABLE IF NOT EXISTS evaluation_indicators (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                evaluation_id INT UNSIGNED NOT NULL,
                criterio TEXT NOT NULL,
                meta TEXT NULL,
                evaluacion TEXT NULL,
                observacion TEXT NULL,
                orden INT NOT NULL DEFAULT 0,
                created_by INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_indicators_eval (evaluation_id),
                CONSTRAINT fk_indicators_eval FOREIGN KEY (evaluation_id) REFERENCES evaluations (id) ON DELETE CASCADE,
                CONSTRAINT fk_indicators_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
        // Si el usuario de la base de datos no permite DDL, el instalador o
        // database/schema.sql deben haberse ejecutado con anterioridad.
    }
}

/**
 * Migra el cuestionario al modelo de calificación 1-100 sin pesos.
 * Convierte las calificaciones históricas de forma proporcional y es idempotente.
 */
function migrate_scores_to_100(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $precision = (int) db()->query(
            "SELECT COALESCE(MAX(NUMERIC_PRECISION), 0) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'answers'
               AND COLUMN_NAME IN ('self_score', 'boss_score')"
        )->fetchColumn();
        if ($precision > 0 && $precision < 5) {
            db()->exec("ALTER TABLE answers MODIFY self_score DECIMAL(5,2) NULL, MODIFY boss_score DECIMAL(5,2) NULL");
        }

        $pending = (int) db()->query("SELECT COUNT(*) FROM questions WHERE escala_max <> 100 OR peso <> 1.00")->fetchColumn();
        if ($pending === 0) {
            return;
        }

        db()->beginTransaction();
        db()->exec(
            "UPDATE answers a
             JOIN questions q ON q.id = a.question_id
             SET a.self_score = CASE WHEN a.self_score IS NULL THEN NULL ELSE ROUND(a.self_score / q.escala_max * 100) END,
                 a.boss_score = CASE WHEN a.boss_score IS NULL THEN NULL ELSE ROUND(a.boss_score / q.escala_max * 100) END
             WHERE q.escala_max > 0 AND q.escala_max <> 100"
        );
        db()->exec("UPDATE questions SET escala_max = 100, peso = 1.00 WHERE escala_max <> 100 OR peso <> 1.00");
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
    }
}

function improvement_actions_for_evaluation(int $evaluationId, ?string $origen = null): array
{
    if ($origen !== null) {
        return fetch_all(
            "SELECT * FROM improvement_actions WHERE evaluation_id = ? AND origen = ? ORDER BY id",
            [$evaluationId, $origen]
        );
    }
    return fetch_all(
        "SELECT * FROM improvement_actions WHERE evaluation_id = ? ORDER BY origen, id",
        [$evaluationId]
    );
}

/** Lee las filas de acciones de mejora enviadas por el formulario. */
function improvement_actions_from_post(array $post): array
{
    $acciones = is_array($post['mejora_accion'] ?? null) ? $post['mejora_accion'] : [];
    $fechas = is_array($post['mejora_fecha'] ?? null) ? $post['mejora_fecha'] : [];
    $filas = [];
    foreach ($acciones as $i => $accion) {
        $accion = trim((string) $accion);
        if ($accion === '') {
            continue;
        }
        $fechaRaw = trim((string) ($fechas[$i] ?? ''));
        $fecha = null;
        if ($fechaRaw !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $fechaRaw);
            if ($d && $d->format('Y-m-d') === $fechaRaw) {
                $fecha = $fechaRaw;
            }
        }
        $filas[] = ['accion' => $accion, 'fecha_seguimiento' => $fecha];
    }
    return $filas;
}

/** Reemplaza las acciones de mejora de una evaluación para el origen indicado. */
function write_improvement_actions(int $evaluationId, string $origen, array $rows, ?int $userId = null): void
{
    if (!in_array($origen, ['autoevaluacion', 'jefe'], true)) {
        $origen = 'autoevaluacion';
    }
    db_exec(
        "DELETE FROM improvement_actions WHERE evaluation_id = ? AND origen = ?",
        [$evaluationId, $origen]
    );
    $stmt = db()->prepare(
        "INSERT INTO improvement_actions (evaluation_id, origen, accion, fecha_seguimiento, created_by)
         VALUES (?, ?, ?, ?, ?)"
    );
    foreach ($rows as $row) {
        $accion = trim((string) ($row['accion'] ?? ''));
        if ($accion === '') {
            continue;
        }
        $fecha = trim((string) ($row['fecha_seguimiento'] ?? ''));
        $stmt->execute([$evaluationId, $origen, $accion, $fecha !== '' ? $fecha : null, $userId]);
    }
}

function indicators_for_evaluation(int $evaluationId): array
{
    return fetch_all(
        "SELECT * FROM evaluation_indicators WHERE evaluation_id = ? ORDER BY orden, id",
        [$evaluationId]
    );
}

/** Lee las filas de indicadores por área enviadas por el formulario. */
function indicators_from_post(array $post): array
{
    $criterios = is_array($post['ind_criterio'] ?? null) ? $post['ind_criterio'] : [];
    $metas = is_array($post['ind_meta'] ?? null) ? $post['ind_meta'] : [];
    $evaluaciones = is_array($post['ind_evaluacion'] ?? null) ? $post['ind_evaluacion'] : [];
    $observaciones = is_array($post['ind_observacion'] ?? null) ? $post['ind_observacion'] : [];
    $total = max(count($criterios), count($metas), count($evaluaciones), count($observaciones));
    $filas = [];
    for ($i = 0; $i < $total; $i++) {
        $criterio = trim((string) ($criterios[$i] ?? ''));
        $meta = trim((string) ($metas[$i] ?? ''));
        $evaluacion = trim((string) ($evaluaciones[$i] ?? ''));
        $observacion = trim((string) ($observaciones[$i] ?? ''));
        if ($criterio === '' && $meta === '' && $evaluacion === '' && $observacion === '') {
            continue;
        }
        $filas[] = [
            'criterio' => $criterio,
            'meta' => $meta,
            'evaluacion' => $evaluacion,
            'observacion' => $observacion,
        ];
    }
    return $filas;
}

/** Reemplaza los indicadores por área registrados por el evaluador. */
function write_evaluation_indicators(int $evaluationId, array $rows, ?int $userId = null): void
{
    db_exec("DELETE FROM evaluation_indicators WHERE evaluation_id = ?", [$evaluationId]);
    $stmt = db()->prepare(
        "INSERT INTO evaluation_indicators (evaluation_id, criterio, meta, evaluacion, observacion, orden, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $orden = 0;
    foreach ($rows as $row) {
        $criterio = trim((string) ($row['criterio'] ?? ''));
        $meta = trim((string) ($row['meta'] ?? ''));
        $evaluacion = trim((string) ($row['evaluacion'] ?? ''));
        $observacion = trim((string) ($row['observacion'] ?? ''));
        if ($criterio === '' && $meta === '' && $evaluacion === '' && $observacion === '') {
            continue;
        }
        $stmt->execute([
            $evaluationId,
            $criterio,
            $meta !== '' ? $meta : null,
            $evaluacion !== '' ? $evaluacion : null,
            $observacion !== '' ? $observacion : null,
            $orden++,
            $userId,
        ]);
    }
}

function question_areas_map(): array
{
    $rows = fetch_all("SELECT question_id, area_id FROM question_areas");
    $map = [];
    foreach ($rows as $row) {
        $map[(int) $row['question_id']][] = (int) $row['area_id'];
    }
    return $map;
}

// ---------- Cálculo de resultados ----------
function compute_scores(array $answers, array $questions, array $categories): array
{
    $result = [
        'self' => null,
        'boss' => null,
        'final' => null,
        'self_answered' => 0,
        'boss_answered' => 0,
        'applicable' => 0,
        'questions' => 0,
        'categories' => [],
        'completed' => false,
    ];

    $selfSum = $bossSum = 0.0;

    $catAgg = [];
    foreach ($categories as $catId => $cat) {
        $catAgg[$catId] = [
            'id' => $catId,
            'nombre' => $cat['nombre'],
            'orden' => (int) $cat['orden'],
            'self_sum' => 0.0,
            'boss_sum' => 0.0,
            'applicable' => 0,
            'self_answered' => 0,
            'boss_answered' => 0,
        ];
    }

    foreach ($answers as $answer) {
        $qid = (int) $answer['question_id'];
        if (!isset($questions[$qid])) {
            continue;
        }
        $result['questions']++;
        $applicable = (int) $answer['aplica'] === 1;
        if (!$applicable) {
            continue;
        }

        $question = $questions[$qid];
        $max = max(1, (int) $question['escala_max']);
        $catId = (int) $question['category_id'];

        $result['applicable']++;

        if (isset($catAgg[$catId])) {
            $catAgg[$catId]['applicable']++;
        }

        $selfScore = $answer['self_score'];
        if ($selfScore !== null && $selfScore !== '') {
            $pct = ((float) $selfScore / $max) * 100.0;
            $selfSum += $pct;
            $result['self_answered']++;
            if (isset($catAgg[$catId])) {
                $catAgg[$catId]['self_sum'] += $pct;
                $catAgg[$catId]['self_answered']++;
            }
        }

        $bossScore = $answer['boss_score'];
        if ($bossScore !== null && $bossScore !== '') {
            $pct = ((float) $bossScore / $max) * 100.0;
            $bossSum += $pct;
            $result['boss_answered']++;
            if (isset($catAgg[$catId])) {
                $catAgg[$catId]['boss_sum'] += $pct;
                $catAgg[$catId]['boss_answered']++;
            }
        }
    }

    // Promedio simple de los porcentajes: todas las preguntas valen igual.
    $result['self'] = $result['self_answered'] > 0 ? round($selfSum / $result['self_answered'], 1) : null;
    $result['boss'] = $result['boss_answered'] > 0 ? round($bossSum / $result['boss_answered'], 1) : null;

    // El resultado final es únicamente la calificación del jefe/evaluador.
    $result['final'] = $result['boss'];

    $result['completed'] = $result['applicable'] > 0 && $result['boss_answered'] >= $result['applicable'];

    usort($catAgg, fn ($a, $b) => $a['orden'] <=> $b['orden']);
    foreach ($catAgg as $cat) {
        $self = $cat['self_answered'] > 0 ? round($cat['self_sum'] / $cat['self_answered'], 1) : null;
        $boss = $cat['boss_answered'] > 0 ? round($cat['boss_sum'] / $cat['boss_answered'], 1) : null;
        $final = $boss;
        $result['categories'][] = [
            'id' => $cat['id'],
            'nombre' => $cat['nombre'],
            'self' => $self,
            'boss' => $boss,
            'final' => $final,
            'applicable' => $cat['applicable'],
            'self_answered' => $cat['self_answered'],
            'boss_answered' => $cat['boss_answered'],
        ];
    }

    return $result;
}

/**
 * Calcula los puntajes de varias evaluaciones de una sola vez.
 * @param int[] $evaluationIds
 * @return array<int,array>
 */
function scores_for_evaluations(array $evaluationIds): array
{
    $evaluationIds = array_values(array_unique(array_map('intval', $evaluationIds)));
    if (!$evaluationIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($evaluationIds), '?'));
    $evalRows = fetch_all(
        "SELECT id, cycle_id FROM evaluations WHERE id IN ($placeholders)",
        $evaluationIds
    );

    $evalCycle = [];
    $cycleIds = [];
    foreach ($evalRows as $er) {
        $eid = (int) $er['id'];
        $cid = (int) $er['cycle_id'];
        $evalCycle[$eid] = $cid;
        $cycleIds[$cid] = true;
    }

    $questionsByCycle = [];
    $categoriesByCycle = [];
    foreach (array_keys($cycleIds) as $cid) {
        $questionsByCycle[$cid] = questions_map(false, $cid);
        $categoriesByCycle[$cid] = categories_map($cid, true);
    }

    $rows = fetch_all(
        "SELECT * FROM answers WHERE evaluation_id IN ($placeholders)",
        $evaluationIds
    );

    $grouped = [];
    foreach ($evaluationIds as $id) {
        $grouped[$id] = [];
    }
    foreach ($rows as $row) {
        $grouped[(int) $row['evaluation_id']][] = $row;
    }

    $scores = [];
    foreach ($grouped as $id => $answers) {
        $cid = $evalCycle[$id] ?? 0;
        $scores[$id] = compute_scores(
            $answers,
            $questionsByCycle[$cid] ?? [],
            $categoriesByCycle[$cid] ?? []
        );
    }

    return $scores;
}

function evaluation_scores(int $evaluationId): array
{
    $scores = scores_for_evaluations([$evaluationId]);
    if (isset($scores[$evaluationId])) {
        return $scores[$evaluationId];
    }
    $eval = fetch_one("SELECT cycle_id FROM evaluations WHERE id = ?", [$evaluationId]);
    $cid = $eval ? (int) $eval['cycle_id'] : null;
    return compute_scores([], questions_map(false, $cid), categories_map($cid, true));
}

// ---------- Permisos sobre evaluaciones / resultados ----------
function can_evaluate_evaluation(array $evaluation): bool
{
    $me = auth_user();
    if (!$me) {
        return false;
    }

    $meId = (int) $me['id'];
    if ((int) $evaluation['evaluado_id'] === $meId) {
        return false;
    }

    if ($me['rol'] === 'admin') {
        return true;
    }

    if ((int) ($evaluation['evaluador_id'] ?? 0) === $meId) {
        return true;
    }

    // Cobertura por área: el jefe inmediato puede apoyar la evaluación de su área
    // y el jefe de área puede evaluar a los colaboradores de su área.
    $target = fetch_one(
        "SELECT u.rol, u.area_id, a.jefe_area_id, a.jefe_inmediato_id
         FROM users u
         LEFT JOIN areas a ON a.id = u.area_id
         WHERE u.id = ?",
        [(int) $evaluation['evaluado_id']]
    );
    if (!$target) {
        return false;
    }

    if ($me['rol'] === 'jefe_inmediato' && (int) ($target['jefe_inmediato_id'] ?? 0) === $meId) {
        return in_array($target['rol'], ['jefe_area', 'usuario'], true);
    }

    if ($me['rol'] === 'jefe_area' && (int) ($target['jefe_area_id'] ?? 0) === $meId) {
        return $target['rol'] === 'usuario';
    }

    return false;
}

function can_view_evaluation(array $evaluation): bool
{
    $me = auth_user();
    if (!$me) {
        return false;
    }
    if ($me['rol'] === 'admin') {
        return true;
    }

    $meId = (int) $me['id'];
    if ((int) $evaluation['evaluado_id'] === $meId || (int) ($evaluation['evaluador_id'] ?? 0) === $meId) {
        return true;
    }

    return can_view_user((int) $evaluation['evaluado_id']);
}

/**
 * ¿Puede el usuario actual ver los resultados de esta persona?
 */
function can_view_user(int $targetId): bool
{
    $me = auth_user();
    if (!$me) {
        return false;
    }
    $meId = (int) $me['id'];
    if ($me['rol'] === 'admin' || $targetId === $meId) {
        return true;
    }

    $target = fetch_one(
        "SELECT u.id, u.manager_id, u.area_id, a.jefe_area_id, a.jefe_inmediato_id
         FROM users u
         LEFT JOIN areas a ON a.id = u.area_id
         WHERE u.id = ?",
        [$targetId]
    );
    if (!$target) {
        return false;
    }

    if ((int) ($target['manager_id'] ?? 0) === $meId) {
        return true;
    }

    if ($me['rol'] === 'jefe_inmediato') {
        return (int) ($target['jefe_inmediato_id'] ?? 0) === $meId
            || (int) ($target['jefe_area_id'] ?? 0) === $meId;
    }

    if ($me['rol'] === 'jefe_area') {
        return (int) ($target['jefe_area_id'] ?? 0) === $meId;
    }

    return false;
}

/**
 * Restricción SQL de visibilidad de resultados para el usuario actual.
 * Devuelve [sql, params].
 */
function results_permission_clause(?array $me): array
{
    if (!$me || $me['rol'] === 'admin') {
        return ['1=1', []];
    }

    $meId = (int) $me['id'];
    $parts = ['u.id = ?', 'e.evaluador_id = ?', 'u.manager_id = ?'];
    $params = [$meId, $meId, $meId];

    if ($me['rol'] === 'jefe_inmediato') {
        $parts[] = 'a.jefe_inmediato_id = ?';
        $params[] = $meId;
    }
    if ($me['rol'] === 'jefe_area') {
        $parts[] = 'a.jefe_area_id = ?';
        $params[] = $meId;
    }

    return ['(' . implode(' OR ', $parts) . ')', $params];
}

/**
 * Lista de resultados según filtros y permisos.
 * Filtros admitidos: cycle_id, area_id, user_id, estado, search.
 */
function fetch_results(array $filters = [], ?array $me = null): array
{
    $me = $me ?? auth_user();

    $where = [];
    $params = [];

    [$permSql, $permParams] = results_permission_clause($me);
    $where[] = $permSql;
    $params = array_merge($params, $permParams);

    if (!empty($filters['cycle_id'])) {
        $where[] = 'e.cycle_id = ?';
        $params[] = (int) $filters['cycle_id'];
    }
    $areaIds = id_list($filters['area_id'] ?? []);
    if ($areaIds) {
        $where[] = 'u.area_id IN (' . sql_placeholders($areaIds) . ')';
        array_push($params, ...$areaIds);
    }
    $userIds = id_list($filters['user_id'] ?? []);
    if ($userIds) {
        $where[] = 'u.id IN (' . sql_placeholders($userIds) . ')';
        array_push($params, ...$userIds);
    }
    if (!empty($filters['estado'])) {
        $where[] = 'e.estado = ?';
        $params[] = $filters['estado'];
    }
    if (!empty($filters['search'])) {
        $where[] = '(u.nombre LIKE ? OR u.documento LIKE ? OR u.cargo LIKE ?)';
        $like = '%' . $filters['search'] . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql = "SELECT e.*, c.nombre AS ciclo_nombre, c.estado AS ciclo_estado,
                   u.nombre AS evaluado_nombre, u.documento, u.cargo, u.rol AS evaluado_rol, u.area_id,
                   a.nombre AS area_nombre,
                   ev.nombre AS evaluador_nombre
            FROM evaluations e
            JOIN cycles c ON c.id = e.cycle_id
            JOIN users u ON u.id = e.evaluado_id
            LEFT JOIN areas a ON a.id = u.area_id
            LEFT JOIN users ev ON ev.id = e.evaluador_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY a.nombre IS NULL, a.nombre, u.nombre";

    $rows = fetch_all($sql, $params);

    $scores = scores_for_evaluations(array_map(fn ($r) => (int) $r['id'], $rows));
    foreach ($rows as &$row) {
        $row['scores'] = $scores[(int) $row['id']] ?? null;
    }
    unset($row);

    return $rows;
}

/** Personas visibles para el usuario actual (para filtros y asignaciones). */
function visible_users(?array $me = null, bool $onlyActive = true): array
{
    $me = $me ?? auth_user();
    if (!$me) {
        return [];
    }

    $where = [];
    $params = [];

    if ($onlyActive) {
        $where[] = 'u.activo = 1';
    }

    if ($me['rol'] !== 'admin') {
        $meId = (int) $me['id'];
        $parts = ['u.id = ?', 'u.manager_id = ?'];
        $params[] = $meId;
        $params[] = $meId;
        if ($me['rol'] === 'jefe_inmediato') {
            $parts[] = 'a.jefe_inmediato_id = ?';
            $params[] = $meId;
        }
        if ($me['rol'] === 'jefe_area') {
            $parts[] = 'a.jefe_area_id = ?';
            $params[] = $meId;
        }
        $where[] = '(' . implode(' OR ', $parts) . ')';
    }

    $sql = "SELECT u.*, a.nombre AS area_nombre
            FROM users u
            LEFT JOIN areas a ON a.id = u.area_id";
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY a.nombre IS NULL, a.nombre, u.nombre';

    return fetch_all($sql, $params);
}

/** Estadísticas rápidas de un ciclo. */
function cycle_stats(int $cycleId, ?int $areaId = null, ?array $me = null): array
{
    $me = $me ?? auth_user();
    [$permSql, $params] = results_permission_clause($me);

    $where = ['e.cycle_id = ?', $permSql];
    $params = array_merge([$cycleId], $params);

    if ($areaId) {
        $where[] = 'u.area_id = ?';
        $params[] = $areaId;
    }

    $sql = "SELECT
                COUNT(*) AS total,
                SUM(e.estado = 'pendiente') AS pendientes,
                SUM(e.estado = 'autoevaluado') AS autoevaluados,
                SUM(e.estado = 'completado') AS completados
            FROM evaluations e
            JOIN users u ON u.id = e.evaluado_id
            LEFT JOIN areas a ON a.id = u.area_id
            WHERE " . implode(' AND ', $where);

    $row = fetch_one($sql, $params) ?? [];
    return [
        'total' => (int) ($row['total'] ?? 0),
        'pendientes' => (int) ($row['pendientes'] ?? 0),
        'autoevaluados' => (int) ($row['autoevaluados'] ?? 0),
        'completados' => (int) ($row['completados'] ?? 0),
    ];
}

/** Promedio final por área en un ciclo. */
function averages_by_area(int $cycleId, ?array $me = null): array
{
    $rows = fetch_results(['cycle_id' => $cycleId], $me);
    $byArea = [];
    foreach ($rows as $row) {
        if (($row['scores']['final'] ?? null) === null) {
            continue;
        }
        $area = $row['area_nombre'] ?: 'Sin área';
        if (!isset($byArea[$area])) {
            $byArea[$area] = ['suma' => 0.0, 'n' => 0];
        }
        $byArea[$area]['suma'] += (float) $row['scores']['final'];
        $byArea[$area]['n']++;
    }

    $out = [];
    foreach ($byArea as $name => $data) {
        $out[] = ['area' => $name, 'promedio' => round($data['suma'] / max(1, $data['n']), 1), 'n' => $data['n']];
    }
    usort($out, fn ($a, $b) => $b['promedio'] <=> $a['promedio']);
    return $out;
}
