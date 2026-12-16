<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$me = auth_user();
$tipo = get_str('tipo', 'resumen');

$cycleFilter = get_str('ciclo') === 'all' ? 0 : int_val($_GET['ciclo'] ?? 0);

$areaFilters = id_list($_GET['areas'] ?? []);
$legacyArea = int_val($_GET['area'] ?? 0);
if ($legacyArea > 0) {
    $areaFilters = id_list(array_merge($areaFilters, [$legacyArea]));
}

$personFilters = id_list($_GET['personas'] ?? []);
$legacyPerson = int_val($_GET['persona'] ?? 0);
if ($legacyPerson > 0) {
    $personFilters = id_list(array_merge($personFilters, [$legacyPerson]));
}

$estadoFilter = get_str('estado');
$search = get_str('buscar');

$filters = [
    'cycle_id' => $cycleFilter,
    'area_id' => $areaFilters,
    'user_id' => $personFilters,
    'estado' => $estadoFilter,
    'search' => $search,
];

$rows = fetch_results($filters, $me);

$exportAreaNames = $areaFilters
    ? array_column(fetch_all(
        "SELECT nombre FROM areas WHERE id IN (" . sql_placeholders($areaFilters) . ") ORDER BY nombre",
        $areaFilters
    ), 'nombre')
    : [];
$exportPersonNames = $personFilters
    ? array_column(fetch_all(
        "SELECT nombre FROM users WHERE id IN (" . sql_placeholders($personFilters) . ") ORDER BY nombre",
        $personFilters
    ), 'nombre')
    : [];

$filename = 'resultados_' . date('Ymd_His') . '.xls';
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');
echo "\xEF\xBB\xBF";

function xls_cell($value): string
{
    return '<td style="vertical-align:middle;">' . nl2br(htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</td>';
}

$questionsByCycle = [];

?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <style>
        body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; color: #1e293b; }
        h1 { font-size: 16pt; color: #1e1b4b; margin: 0 0 4px; }
        h2 { font-size: 12pt; color: #4338ca; margin: 18px 0 6px; }
        p.meta { font-size: 9pt; color: #64748b; margin: 0 0 12px; }
        table { border-collapse: collapse; margin-bottom: 16px; }
        th { background: #312e81; color: #ffffff; font-weight: bold; padding: 6px 9px; border: 1px solid #cbd5e1; font-size: 10pt; text-align: left; }
        td { padding: 5px 9px; border: 1px solid #d7dce8; font-size: 10pt; }
        tr:nth-child(even) td { background: #f8fafc; }
        .section-title { background: #eef2ff; font-weight: bold; color: #3730a3; }
        .right { text-align: right; }
        .center { text-align: center; }
    </style>
</head>
<body>

<h1><?= htmlspecialchars(APP_COMPANY) ?> · Resultados de evaluación de desempeño</h1>
<p class="meta">
    Generado el <?= date('d/m/Y H:i') ?> por <?= htmlspecialchars($me['nombre']) ?>.
    Filtros:
    ciclo <?= $cycleFilter ? htmlspecialchars((string) (cycle_by_id($cycleFilter)['nombre'] ?? '—')) : 'todos' ?>,
    áreas <?= $exportAreaNames ? htmlspecialchars(implode(', ', $exportAreaNames)) : 'todas' ?>,
    personas <?= $exportPersonNames ? htmlspecialchars(implode(', ', $exportPersonNames)) : 'todas' ?>
</p>

<?php if ($tipo === 'detalle' && $rows): ?>
    <?php $reportIndex = 0; ?>
    <?php foreach ($rows as $row): ?>
        <?php
        
        $reportIndex++;
        $scores = $row['scores'] ?? evaluation_scores((int) $row['id']);
        $answers = answers_for_evaluation((int) $row['id']);
        $indicatorRows = indicators_for_evaluation((int) $row['id']);
        $selfActions = improvement_actions_for_evaluation((int) $row['id'], 'autoevaluacion');
        $bossActions = improvement_actions_for_evaluation((int) $row['id'], 'jefe');
$rowCycleId = (int) $row['cycle_id'];
if (!isset($questionsByCycle[$rowCycleId])) {
    $questionsByCycle[$rowCycleId] = questions_with_categories(false, $rowCycleId);
}
        $questionsAll = $questionsByCycle[$rowCycleId];
        $grouped = [];
        foreach ($questionsAll as $q) {
            $qid = (int) $q['id'];
            if (!isset($answers[$qid])) {
                continue;
            }
            $grouped[(int) $q['category_id']]['nombre'] = $q['categoria'];
            $grouped[(int) $q['category_id']]['questions'][] = $q;
        }
        ?>
        <?php if ($reportIndex > 1): ?>
            <hr style="border:0;border-top:1px solid #cbd5e1;margin:26px 0 6px;">
        <?php endif; ?>
        <h2>Informe individual · <?= htmlspecialchars($row['evaluado_nombre']) ?></h2>
        <table>
            <tr><th style="width:180px">Documento</th><?= xls_cell($row['documento']) ?><th style="width:140px">Cargo</th><?= xls_cell($row['cargo'] ?: '—') ?></tr>
            <tr><th>Área</th><?= xls_cell($row['area_nombre'] ?: '—') ?><th>Rol</th><?= xls_cell(role_label($row['evaluado_rol'])) ?></tr>
            <tr><th>Ciclo</th><?= xls_cell($row['ciclo_nombre']) ?><th>Evaluador</th><?= xls_cell($row['evaluador_nombre'] ?: 'Sin asignar') ?></tr>
            <tr><th>Estado</th><?= xls_cell(evaluation_status_label($row['estado'])) ?><th>Fecha evaluación</th><?= xls_cell(fecha_hora($row['boss_completed_at'])) ?></tr>
            <tr>
                <th>Autoevaluación (referencia)</th><?= xls_cell($scores['self'] !== null ? number_format((float) $scores['self'], 1) . '%' : '—') ?>
                <th>Evaluación del jefe</th><?= xls_cell($scores['boss'] !== null ? number_format((float) $scores['boss'], 1) . '%' : '—') ?>
            </tr>
            <tr>
                <th>Resultado final (solo jefe/evaluador)</th>
                <td colspan="3" style="font-weight:bold;font-size:12pt;color:#4338ca"><?= $scores['final'] !== null ? number_format((float) $scores['final'], 1) . '% · ' . score_label((float) $scores['final']) : '—' ?></td>
            </tr>
        </table>

        <?php if ($scores['categories']): ?>
            <h2>Resultado por categoría</h2>
            <table>
                <tr><th>Categoría</th><th>Autoevaluación</th><th>Jefe</th><th>Final</th><th>Preguntas</th></tr>
                <?php foreach ($scores['categories'] as $cat): ?>
                    <tr>
                        <?= xls_cell($cat['nombre']) ?>
                        <?= xls_cell($cat['self'] !== null ? number_format((float) $cat['self'], 1) . '%' : '—') ?>
                        <?= xls_cell($cat['boss'] !== null ? number_format((float) $cat['boss'], 1) . '%' : '—') ?>
                        <?= xls_cell($cat['final'] !== null ? number_format((float) $cat['final'], 1) . '%' : '—') ?>
                        <?= xls_cell($cat['applicable']) ?>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h2>Detalle por pregunta</h2>
        <table>
            <tr>
                <th>Categoría</th><th>Pregunta</th><th>Aplica</th>
                <th>Auto (%)</th><th>Jefe (%)</th><th>Observación</th>
            </tr>
            <?php foreach ($grouped as $group): ?>
                <?php foreach ($group['questions'] as $q): ?>
                    <?php
                    $a = $answers[(int) $q['id']];
                    $max = max(1, (int) $q['escala_max']);
                    $aplica = (int) $a['aplica'] === 1;
                    $selfPct = $aplica && $a['self_score'] !== null ? ((float) $a['self_score'] / $max) * 100 : null;
                    $bossPct = $aplica && $a['boss_score'] !== null ? ((float) $a['boss_score'] / $max) * 100 : null;
                    ?>
                    <tr>
                        <?= xls_cell($group['nombre']) ?>
                        <?= xls_cell($q['texto']) ?>
                        <?= xls_cell($aplica ? 'Sí' : 'No') ?>
                        <?= xls_cell($selfPct !== null ? number_format($selfPct, 1) . '%' : '—') ?>
                        <?= xls_cell($bossPct !== null ? number_format($bossPct, 1) . '%' : '—') ?>
                        <?= xls_cell($a['observacion'] ?: '—') ?>
                    </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </table>

        <h2>CRITERIO V: INDICADORES POR AREA (<?= htmlspecialchars($row['area_nombre'] ?: 'Sin área') ?>)</h2>
        <table>
            <tr>
                <th>CRITERIO V: INDICADORES POR AREA</th>
                <th>META</th>
                <th>EVALUACION</th>
                <th>OBSERVACION</th>
            </tr>
            <?php if (!$indicatorRows): ?>
                <tr><td colspan="4">Sin indicadores por área registrados.</td></tr>
            <?php else: ?>
                <?php foreach ($indicatorRows as $ind): ?>
                    <tr>
                        <?= xls_cell($ind['criterio'] ?: '—') ?>
                        <?= xls_cell($ind['meta'] ?: '—') ?>
                        <?= xls_cell($ind['evaluacion'] ?: '—') ?>
                        <?= xls_cell($ind['observacion'] ?: '—') ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </table>

        <h2>Acciones para mejorar el desempeño</h2>
        <table>
            <tr>
                <th>Origen</th>
                <th>Acción para mejorar el desempeño</th>
                <th>Fecha de seguimiento / cumplimiento</th>
            </tr>
            <?php if (!$selfActions && !$bossActions): ?>
                <tr><td colspan="3">Sin acciones de mejora registradas.</td></tr>
            <?php else: ?>
                <?php foreach ($selfActions as $action): ?>
                    <tr>
                        <?= xls_cell('Evaluado') ?>
                        <?= xls_cell($action['accion']) ?>
                        <?= xls_cell($action['fecha_seguimiento'] ? fecha($action['fecha_seguimiento']) : '—') ?>
                    </tr>
                <?php endforeach; ?>
                <?php foreach ($bossActions as $action): ?>
                    <tr>
                        <?= xls_cell('Evaluador') ?>
                        <?= xls_cell($action['accion']) ?>
                        <?= xls_cell($action['fecha_seguimiento'] ? fecha($action['fecha_seguimiento']) : '—') ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </table>

        <h2>Observaciones generales</h2>
        <table><tr><td><?= xls_cell($row['observaciones_generales'] ?: 'Sin observaciones generales.') ?></td></tr></table>

        <h2>Firmas</h2>
        <table>
            <tr>
                <th style="width:140px">Evaluado</th>
                <?= xls_cell($row['evaluado_nombre']) ?>
                <th style="width:110px">Firma</th>
                <td style="height:44px">&nbsp;</td>
            </tr>
            <tr>
                <th>Evaluador</th>
                <?= xls_cell($row['evaluador_nombre'] ?: 'Sin asignar') ?>
                <th>Firma</th>
                <td style="height:44px">&nbsp;</td>
            </tr>
        </table>
    <?php endforeach; ?>
<?php else: ?>
    <h2>Resumen de resultados (<?= count($rows) ?> registros)</h2>
    <table>
        <tr>
            <th>Ciclo</th>
            <th>Área</th>
            <th>Nombre</th>
            <th>Documento</th>
            <th>Cargo</th>
            <th>Rol</th>
            <th>Evaluador</th>
            <th>Auto (%) · referencia</th>
            <th>Jefe / Evaluador (%)</th>
            <th>Final (%)</th>
            <th>Nivel</th>
            <th>Estado</th>
            <th>Fecha evaluación</th>
        </tr>
        <?php $finalSum = 0.0; $finalCount = 0; ?>
        <?php foreach ($rows as $row): ?>
            <?php
            $s = $row['scores'] ?? [];
            $final = $s['final'] ?? null;
            if ($final !== null) {
                $finalSum += (float) $final;
                $finalCount++;
            }
            ?>
            <tr>
                <?= xls_cell($row['ciclo_nombre']) ?>
                <?= xls_cell($row['area_nombre'] ?: 'Sin área') ?>
                <?= xls_cell($row['evaluado_nombre']) ?>
                <?= xls_cell($row['documento']) ?>
                <?= xls_cell($row['cargo'] ?: '—') ?>
                <?= xls_cell(role_label($row['evaluado_rol'])) ?>
                <?= xls_cell($row['evaluador_nombre'] ?: 'Sin asignar') ?>
                <?= xls_cell(($s['self'] ?? null) !== null ? number_format((float) $s['self'], 1) : '—') ?>
                <?= xls_cell(($s['boss'] ?? null) !== null ? number_format((float) $s['boss'], 1) : '—') ?>
                <?= xls_cell($final !== null ? number_format((float) $final, 1) : '—') ?>
                <?= xls_cell($final !== null ? score_label((float) $final) : 'Pendiente') ?>
                <?= xls_cell(evaluation_status_label($row['estado'])) ?>
                <?= xls_cell(fecha_hora($row['boss_completed_at'])) ?>
            </tr>
        <?php endforeach; ?>
        <tr>
            <td colspan="9" style="text-align:right;font-weight:bold">Promedio final</td>
            <td style="font-weight:bold;color:#4338ca"><?= $finalCount ? number_format($finalSum / $finalCount, 1) . '%' : '—' ?></td>
            <td colspan="3"></td>
        </tr>
    </table>
<?php endif; ?>

<p class="meta">
    Resultado final = 100% evaluación del jefe / evaluador. La autoevaluación se muestra únicamente como referencia.
    Documento generado automáticamente por <?= htmlspecialchars(APP_NAME) ?>.
</p>

</body>
</html>
