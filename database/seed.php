<?php
/**
 * Datos iniciales: cuestionario base, administrador y datos de demostración.
 * Se ejecuta desde install.php.
 */
declare(strict_types=1);

function seed_questionnaire(PDO $pdo, ?int $cycleId = null): int
{
    $count = (int) $pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
    if ($count > 0) {
        return 0;
    }

    if ($cycleId === null) {
        $existingCycle = $pdo->query("SELECT id FROM cycles ORDER BY id ASC LIMIT 1")->fetchColumn();
        if ($existingCycle) {
            $cycleId = (int) $existingCycle;
        } else {
            $stmtInitCycle = $pdo->prepare(
                "INSERT INTO cycles (nombre, descripcion, fecha_inicio, fecha_fin, estado) VALUES (?, ?, ?, ?, 'borrador')"
            );
            $stmtInitCycle->execute([
                'Ciclo inicial ' . date('Y'),
                'Ciclo base creado durante la instalación.',
                date('Y') . '-01-01',
                date('Y') . '-12-31',
            ]);
            $cycleId = (int) $pdo->lastInsertId();
        }
    }

    $categories = [
        [
            'nombre' => 'Conocimientos y competencias técnicas',
            'descripcion' => 'Dominio del conocimiento y las habilidades requeridas para el cargo.',
            'preguntas' => [
                ['Demuestra el conocimiento técnico necesario para desarrollar las funciones de su cargo.', 'Evalúa la preparación y el dominio técnico aplicado al trabajo diario.'],
                ['Aplica correctamente los procedimientos, políticas y normas de la empresa.', 'Cumplimiento de instructivos y lineamientos internos.'],
                ['Se mantiene actualizado(a) en los temas relacionados con su cargo.', 'Interés por la formación continua y actualización.'],
                ['Resuelve con eficacia los problemas propios de su trabajo.', 'Capacidad de análisis y solución de situaciones.'],
                ['Utiliza adecuadamente las herramientas y recursos disponibles para su labor.', 'Uso responsable de equipos, sistemas y recursos.'],
                ['Cumple con las normas de seguridad y salud en el trabajo.', 'Aplica los protocolos de seguridad de su área.'],
            ],
        ],
        [
            'nombre' => 'Calidad y orientación a resultados',
            'descripcion' => 'Precisión, cumplimiento de estándares y logro de objetivos.',
            'preguntas' => [
                ['Cumple con los estándares de calidad establecidos en sus actividades.', 'Calidad esperada según el proceso o cargo.'],
                ['Entrega su trabajo de forma completa, ordenada y sin errores.', 'Revisión y cuidado de los entregables.'],
                ['Cumple los objetivos y metas asignadas dentro de los plazos previstos.', 'Orientación al resultado y puntualidad.'],
                ['Prioriza las actividades de mayor impacto para el área.', 'Capacidad de enfoque y priorización.'],
                ['Propone mejoras para optimizar los procesos y resultados.', 'Iniciativa y aporte de valor.'],
                ['Cumple con las metas comerciales asignadas.', 'Aplica a cargos con responsabilidad comercial.'],
            ],
        ],
        [
            'nombre' => 'Productividad y gestión del tiempo',
            'descripcion' => 'Organización, aprovechamiento del tiempo y constancia.',
            'preguntas' => [
                ['Gestiona de manera eficiente el tiempo dedicado a sus actividades.', 'Equilibrio entre calidad y oportunidad.'],
                ['Cumple con los horarios y jornadas establecidas.', 'Puntualidad y asistencia.'],
                ['Mantiene un ritmo de trabajo constante y productivo.', 'Constancia durante la jornada.'],
                ['Planifica y organiza sus tareas antes de ejecutarlas.', 'Uso de planes, listas o cronogramas.'],
                ['Atiende oportunamente los requerimientos de su cargo.', 'Tiempo de respuesta a solicitudes.'],
            ],
        ],
        [
            'nombre' => 'Trabajo en equipo y comunicación',
            'descripcion' => 'Colaboración, comunicación y relaciones laborales.',
            'preguntas' => [
                ['Colabora activamente con sus compañeros para alcanzar los objetivos.', 'Disposición al trabajo conjunto.'],
                ['Comparte información de manera clara, oportuna y respetuosa.', 'Calidad y oportunidad de la información.'],
                ['Escucha y respeta las opiniones de los demás.', 'Apertura y respeto por la diferencia.'],
                ['Mantiene una comunicación asertiva con jefes, compañeros y clientes.', 'Claridad, respeto y oportunidad al comunicarse.'],
                ['Contribuye a un clima laboral positivo y de confianza.', 'Relaciones interpersonales sanas.'],
            ],
        ],
        [
            'nombre' => 'Compromiso, actitud y valores',
            'descripcion' => 'Responsabilidad, ética y sentido de pertenencia.',
            'preguntas' => [
                ['Cumple con los valores y el código de ética de la empresa.', 'Coherencia entre conducta y valores corporativos.'],
                ['Demuestra responsabilidad y compromiso con sus funciones.', 'Cumplimiento y dedicación.'],
                ['Actúa con honestidad, respeto e integridad en todas sus actuaciones.', 'Transparencia y ética.'],
                ['Tiene disposición para aprender y asumir nuevos retos.', 'Actitud frente al cambio y al aprendizaje.'],
                ['Cuida los recursos e instalaciones de la empresa.', 'Uso adecuado de bienes y recursos.'],
            ],
        ],
        [
            'nombre' => 'Liderazgo y gestión de equipos',
            'descripcion' => 'Habilidades de conducción, delegación y desarrollo del equipo.',
            'preguntas' => [
                ['Orienta y acompaña a su equipo en el logro de los objetivos.', 'Acompañamiento y direccionamiento.'],
                ['Delega responsabilidades de forma clara y adecuada.', 'Distribución de tareas según capacidades.'],
                ['Toma decisiones oportunas y fundamentadas.', 'Criterio y oportunidad para decidir.'],
                ['Motiva y reconoce el desempeño de su equipo.', 'Reconocimiento y motivación.'],
                ['Gestiona los conflictos de manera constructiva.', 'Manejo de desacuerdos y tensiones.'],
            ],
        ],
    ];

    $stmtCat = $pdo->prepare("INSERT INTO categories (cycle_id, nombre, descripcion, orden, activo) VALUES (?, ?, ?, ?, 1)");
    $stmtQ = $pdo->prepare("INSERT INTO questions (category_id, texto, ayuda, peso, escala_max, orden, activo) VALUES (?, ?, ?, 1.00, 100, ?, 1)");

    $total = 0;
    foreach ($categories as $catIndex => $cat) {
        $stmtCat->execute([$cycleId, $cat['nombre'], $cat['descripcion'], $catIndex + 1]);
        $catId = (int) $pdo->lastInsertId();
        foreach ($cat['preguntas'] as $qIndex => $q) {
            $stmtQ->execute([$catId, $q[0], $q[1], $qIndex + 1]);
            $total++;
        }
    }

    return $total;
}

function seed_admin(PDO $pdo, string $nombre, string $documento, string $password, ?string $email): int
{
    $exists = $pdo->prepare("SELECT id FROM users WHERE documento = ? OR rol = 'admin' LIMIT 1");
    $exists->execute([$documento]);
    $row = $exists->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        return (int) $row['id'];
    }

    $stmt = $pdo->prepare(
        "INSERT INTO users (nombre, documento, email, password_hash, cargo, area_id, rol, manager_id, activo, must_change_password)
         VALUES (?, ?, ?, ?, 'Administrador del sistema', NULL, 'admin', NULL, 1, 0)"
    );
    $stmt->execute([
        $nombre,
        $documento,
        $email ?: null,
        password_hash($password, PASSWORD_DEFAULT),
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Crea áreas, usuarios, ciclo y evaluaciones de demostración.
 * Devuelve un resumen.
 */
function seed_demo(PDO $pdo, int $adminId): array
{
    $resumen = ['areas' => 0, 'usuarios' => 0, 'evaluaciones' => 0, 'creado' => false];

    $existing = $pdo->prepare("SELECT id FROM cycles WHERE nombre = ? LIMIT 1");
    $existing->execute(['Ciclo de demostración 2026']);
    if ($existing->fetchColumn()) {
        return $resumen;
    }

    $resumen['creado'] = true;

    $areas = [
        ['Gerencia', 'Dirección general de la organización.'],
        ['Comercial', 'Gestión comercial, ventas y mercadeo.'],
        ['Operaciones', 'Ejecución y soporte de los servicios.'],
        ['Talento Humano', 'Gestión del talento y bienestar laboral.'],
        ['Tecnología', 'Desarrollo, infraestructura y soporte TI.'],
    ];

    $stmtArea = $pdo->prepare("INSERT INTO areas (nombre, descripcion, activo) VALUES (?, ?, 1)");
    $areaIds = [];
    foreach ($areas as $area) {
        $stmtArea->execute($area);
        $areaIds[$area[0]] = (int) $pdo->lastInsertId();
        $resumen['areas']++;
    }

    $demoPassword = password_hash('Demo123*', PASSWORD_DEFAULT);

    $users = [
        // key, nombre, documento, cargo, area, rol, manager key, email
        ['laura', 'Laura Gómez', '2001', 'Directora Comercial y de Mercadeo', 'Comercial', 'jefe_inmediato', 'admin', 'laura.gomez@empresa.com'],
        ['carlos', 'Carlos Ramírez', '2002', 'Director de Operaciones', 'Operaciones', 'jefe_inmediato', 'admin', 'carlos.ramirez@empresa.com'],
        ['maria', 'María Fernanda Ríos', '3001', 'Jefe de Área Comercial', 'Comercial', 'jefe_area', 'laura', 'maria.rios@empresa.com'],
        ['sofia', 'Sofía Herrera', '3002', 'Coordinadora de Talento Humano', 'Talento Humano', 'jefe_area', 'laura', 'sofia.herrera@empresa.com'],
        ['daniel', 'Daniel Suárez', '3003', 'Jefe de Tecnología', 'Tecnología', 'jefe_area', 'laura', 'daniel.suarez@empresa.com'],
        ['andres', 'Andrés Torres', '3004', 'Jefe de Operaciones', 'Operaciones', 'jefe_area', 'carlos', 'andres.torres@empresa.com'],
        ['pedro', 'Pedro Salazar', '4001', 'Asesor Comercial', 'Comercial', 'usuario', 'maria', 'pedro.salazar@empresa.com'],
        ['diana', 'Diana Castro', '4002', 'Asesora Comercial', 'Comercial', 'usuario', 'maria', 'diana.castro@empresa.com'],
        ['jorge', 'Jorge Medina', '4003', 'Técnico de Operaciones', 'Operaciones', 'usuario', 'andres', 'jorge.medina@empresa.com'],
        ['camila', 'Camila Ortiz', '4004', 'Auxiliar de Operaciones', 'Operaciones', 'usuario', 'andres', 'camila.ortiz@empresa.com'],
        ['felipe', 'Felipe Vargas', '4005', 'Analista de Gestión Humana', 'Talento Humano', 'usuario', 'sofia', 'felipe.vargas@empresa.com'],
        ['luisa', 'Luisa Moreno', '4006', 'Auxiliar de Talento Humano', 'Talento Humano', 'usuario', 'sofia', 'luisa.moreno@empresa.com'],
        ['valentina', 'Valentina Cruz', '4007', 'Desarrolladora de Software', 'Tecnología', 'usuario', 'daniel', 'valentina.cruz@empresa.com'],
        ['sebastian', 'Sebastián Rojas', '4008', 'Analista de Soporte TI', 'Tecnología', 'usuario', 'daniel', 'sebastian.rojas@empresa.com'],
    ];

    $stmtUser = $pdo->prepare(
        "INSERT INTO users (nombre, documento, email, password_hash, cargo, area_id, rol, manager_id, activo, must_change_password)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 0)"
    );

    $ids = ['admin' => $adminId];
    foreach ($users as $u) {
        [$key, $nombre, $documento, $cargo, $area, $rol, $managerKey, $email] = $u;
        $managerId = $ids[$managerKey] ?? $adminId;
        $stmtUser->execute([
            $nombre,
            $documento,
            $email,
            $demoPassword,
            $cargo,
            $areaIds[$area],
            $rol,
            $managerId,
        ]);
        $ids[$key] = (int) $pdo->lastInsertId();
        $resumen['usuarios']++;
    }

    // Jefes responsables de cada área
    $bossUpdates = [
        'Comercial' => ['laura', 'maria'],
        'Operaciones' => ['carlos', 'andres'],
        'Talento Humano' => ['laura', 'sofia'],
        'Tecnología' => ['laura', 'daniel'],
    ];
    $stmtBoss = $pdo->prepare("UPDATE areas SET jefe_inmediato_id = ?, jefe_area_id = ? WHERE id = ?");
    foreach ($bossUpdates as $areaName => [$inmediato, $areaBoss]) {
        $stmtBoss->execute([$ids[$inmediato], $ids[$areaBoss], $areaIds[$areaName]]);
    }

    // Ciclo de demostración
    $stmtCycle = $pdo->prepare(
        "INSERT INTO cycles (nombre, descripcion, fecha_inicio, fecha_fin, estado) VALUES (?, ?, ?, ?, 'activo')"
    );
    $stmtCycle->execute([
        'Ciclo de demostración 2026',
        'Ciclo creado automáticamente con información de ejemplo.',
        date('Y') . '-01-01',
        date('Y') . '-12-31',
    ]);
    $cycleId = (int) $pdo->lastInsertId();

    // Vincular las categorías iniciales al ciclo demo si el ciclo inicial no tiene evaluaciones
    $initCycle = $pdo->prepare("SELECT id FROM cycles WHERE nombre = ? AND id <> ? LIMIT 1");
    $initCycle->execute(['Ciclo inicial ' . date('Y'), $cycleId]);
    $initCycleId = $initCycle->fetchColumn();
    if ($initCycleId) {
        $pdo->prepare("UPDATE categories SET cycle_id = ? WHERE cycle_id = ?")->execute([$cycleId, (int) $initCycleId]);
        $pdo->prepare("DELETE FROM cycles WHERE id = ?")->execute([(int) $initCycleId]);
    }

    // Preguntas y categorías del ciclo
    $stmtQuestions = $pdo->prepare(
        "SELECT q.id, q.category_id, q.texto, c.nombre AS categoria
         FROM questions q JOIN categories c ON c.id = q.category_id
         WHERE q.activo = 1 AND c.activo = 1 AND c.cycle_id = ? ORDER BY c.orden, q.orden"
    );
    $stmtQuestions->execute([$cycleId]);
    $questions = $stmtQuestions->fetchAll(PDO::FETCH_ASSOC);

    $areasById = array_flip($areaIds);

    // Personas evaluadas (todas menos admin)
    $evaluatedKeys = array_keys(array_filter($ids, fn ($k) => $k !== 'admin', ARRAY_FILTER_USE_KEY));
    $evaluatedKeys = array_values(array_diff($evaluatedKeys, ['admin']));

    mt_srand(20260101);

    $observaciones = [
        'Cumple de manera satisfactoria con lo esperado para el cargo.',
        'Se destaca por su compromiso y disposición.',
        'Presenta oportunidades de mejora en la gestión del tiempo.',
        'Buen desempeño; se recomienda fortalecer la comunicación con el equipo.',
        'Requiere acompañamiento y seguimiento en las próximas semanas.',
        'Demuestra iniciativa y aporta ideas de mejora para el área.',
        'Mantiene un desempeño estable y confiable.',
        'Debe fortalecer el cumplimiento de los plazos acordados.',
    ];

    $stmtEval = $pdo->prepare(
        "INSERT INTO evaluations (cycle_id, evaluado_id, evaluador_id, estado, observaciones_generales, self_completed_at, boss_completed_at, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
    );
    $stmtAnswer = $pdo->prepare(
        "INSERT INTO answers (evaluation_id, question_id, aplica, self_score, boss_score, observacion)
         VALUES (?, ?, ?, ?, ?, ?)"
    );

    $employeeIndex = 0;

    foreach ($evaluatedKeys as $key) {
        if ($key === 'admin') {
            continue;
        }

        $userRow = $pdo->prepare("SELECT u.*, a.nombre AS area_nombre FROM users u LEFT JOIN areas a ON a.id = u.area_id WHERE u.id = ?");
        $userRow->execute([$ids[$key]]);
        $user = $userRow->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            continue;
        }

        // Estado de la demostración
        if (in_array($user['rol'], ['jefe_inmediato', 'jefe_area'], true)) {
            $estado = 'completado';
        } else {
            $mod = $employeeIndex % 8;
            $estado = $mod < 5 ? 'completado' : ($mod < 7 ? 'autoevaluado' : 'pendiente');
            $employeeIndex++;
        }

        $selfDate = $estado !== 'pendiente' ? date('Y-m-d H:i:s', strtotime('-' . mt_rand(2, 15) . ' days')) : null;
        $bossDate = $estado === 'completado' ? date('Y-m-d H:i:s', strtotime('-' . mt_rand(0, 2) . ' days')) : null;
        $general = $estado === 'completado' ? $observaciones[array_rand($observaciones)] : null;

        $stmtEval->execute([
            $cycleId,
            $user['id'],
            $user['manager_id'],
            $estado,
            $general,
            $selfDate,
            $bossDate,
        ]);
        $evalId = (int) $pdo->lastInsertId();
        $resumen['evaluaciones']++;

        $baseScore = mt_rand(60, 95);
        $questionIndex = 0;

        foreach ($questions as $q) {
            $questionIndex++;
            $aplica = 1;
            $isLeadership = $q['categoria'] === 'Liderazgo y gestión de equipos';
            $isCommercial = str_contains((string) $q['texto'], 'metas comerciales');
            $isSafety = str_contains((string) $q['texto'], 'seguridad y salud');

            if ($isLeadership && $user['rol'] === 'usuario') {
                $aplica = 0;
            }
            if ($isCommercial && $user['area_nombre'] !== 'Comercial') {
                $aplica = 0;
            }
            if ($isSafety && $user['area_nombre'] !== 'Operaciones') {
                $aplica = 0;
            }
            if ($aplica === 1 && $questionIndex <= 3 && mt_rand(1, 100) <= 4) {
                $aplica = 0;
            }

            $selfScore = null;
            $bossScore = null;
            $obs = null;

            if ($aplica === 1 && $estado !== 'pendiente') {
                $score = max(1, min(100, $baseScore + mt_rand(-10, 10)));
                $selfScore = $score;

                if ($estado === 'completado') {
                    $bossScore = max(1, min(100, $score + (mt_rand(1, 100) <= 35 ? -10 : 0) + (mt_rand(1, 100) <= 10 ? 10 : 0)));
                    if (mt_rand(1, 100) <= 22) {
                        $obs = $observaciones[array_rand($observaciones)];
                    }
                }
            }

            $stmtAnswer->execute([$evalId, (int) $q['id'], $aplica, $selfScore, $bossScore, $obs]);
        }
    }

    return $resumen;
}
