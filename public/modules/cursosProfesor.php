<?php
session_start();
require_once __DIR__ . '/../../app/core/auth/auth.php';
Auth::checkRole(3);

require_once __DIR__ . '/../../app/modules/dashboard/dashboardRepository.php';

$repository = new DashboardRepository();
$courses = $repository->getCoursePerformanceByProfessor($_SESSION['cedula']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loodle | Monitoreo y Control de Asistencia</title>
    <style>
        :root {
            color-scheme: light;
            --text: #263238;
            --muted: #59666f;
            --line: #dfe3e8;
            --good: var(--attendance-good);
            --average: var(--attendance-average);
            --low: var(--attendance-low);
        }

        * { box-sizing: border-box; }
        body {
            margin: 0;
            color: var(--text);
            font-family: "Segoe UI", system-ui, -apple-system, sans-serif;
        }
        main { padding: 24px; }
        h1 { margin: 0; font-size: 1.35rem; font-weight: 600; }
        .course-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 20px;
            padding: 20px 24px;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        .eyebrow { margin: 0 0 5px; color: #28758a; font-size: 0.78rem; font-weight: 700; text-transform: uppercase; }
        .subtitle { margin: 6px 0 0; color: var(--muted); font-size: 0.95rem; }
        .course-count {
            display: flex;
            min-width: 100px;
            flex-direction: column;
            align-items: center;
            padding: 9px 16px;
            border: 1px solid #d8e8ed;
            border-radius: 10px;
            background: #edf5f8;
            color: #28758a;
        }
        .course-count-number { font-size: 1.35rem; font-weight: 700; line-height: 1.2; }
        .course-count-label { color: var(--muted); font-size: 0.78rem; }
        .table-wrap {
            overflow-x: auto;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        table { width: 100%; min-width: 820px; border-collapse: collapse; }
        th, td { padding: 16px 20px; border-bottom: 1px solid var(--line); text-align: left; }
        th { background: #fff; color: var(--text); font-size: 0.95rem; font-weight: 600; }
        td { background: #fff; font-size: 0.95rem; }
        tbody tr:last-child td { border-bottom: 0; }
        tbody tr:hover td { background: #f7fafb; }
        .course-name { font-weight: 600; }
        .muted { color: var(--muted); }
        .attendance { min-width: 150px; }
        .attendance-value, .status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .attendance-value { color: #fff; font-variant-numeric: tabular-nums; }
        .status-good { color: #fff; background: var(--good); }
        .status-average { color: #fff; background: #d39e00; }
        .status-low { color: #fff; background: var(--low); }
        .status-empty { color: #fff; background: #7b858d; }
        .empty-row { padding: 28px; color: var(--muted); text-align: center; }

        @media (max-width: 640px) {
            main { padding: 16px; }
            h1 { font-size: 1.25rem; }
            .course-heading { padding: 16px; }
            .course-count { min-width: auto; padding: 8px 12px; }
        }
    </style>
    <link rel="stylesheet" href="/AsistenciaVirtual-UTP/public/assets/css/module-layout.css?v=<?= filemtime(__DIR__ . '/../assets/css/module-layout.css') ?>">
</head>
<body>
<main>
    <header class="course-heading">
        <div>
            <p class="eyebrow">Resumen docente</p>
            <h1>Cursos asignados</h1>
            <p class="subtitle">Estudiantes, clases y asistencia por curso</p>
        </div>
        <div class="course-count" aria-label="<?= count($courses) ?> cursos asignados">
            <span class="course-count-number"><?= count($courses) ?></span>
            <span class="course-count-label">cursos</span>
        </div>
    </header>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Curso</th>
                    <th>Grupo</th>
                    <th>Estudiantes</th>
                    <th>Clases</th>
                    <th>Asistencia</th>
                    <th>Desempeño</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($courses)): ?>
                    <tr>
                        <td class="empty-row" colspan="7">No tienes cursos asignados.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($courses as $course): ?>
                        <?php
                        $percentage = (float) $course['porcentaje_asistencia'];
                        $hasRecords = (int) $course['total_registros'] > 0;
                        if (!$hasRecords) {
                            $performance = 'Sin datos';
                            $performanceClass = 'status-empty';
                        } elseif ($percentage > 80) {
                            $performance = 'Excelente';
                            $performanceClass = 'status-good';
                        } elseif ($percentage >= 50) {
                            $performance = 'Regular';
                            $performanceClass = 'status-average';
                        } else {
                            $performance = 'Bajo';
                            $performanceClass = 'status-low';
                        }
                        ?>
                        <tr>
                            <td><?= (int) $course['id_curso'] ?></td>
                            <td class="course-name"><?= htmlspecialchars($course['nombre_curso'], ENT_QUOTES) ?></td>
                            <td><?= $course['id_grupo'] !== null ? htmlspecialchars($course['id_grupo'], ENT_QUOTES) : '<span class="muted">Sin grupo</span>' ?></td>
                            <td><?= (int) $course['total_estudiantes'] ?></td>
                            <td><?= (int) $course['total_clases'] ?></td>
                            <td class="attendance">
                                <?php if ($hasRecords): ?>
                                    <span class="attendance-value <?= $performanceClass ?>"><?= number_format($percentage, 2) ?>%</span>
                                <?php else: ?>
                                    <span class="muted">Sin registros</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="status <?= $performanceClass ?>"><?= $performance ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>