<?php
session_start();
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../app/core/auth/auth.php';
Auth::checkRole(2);
if (!isset($_SESSION['cedula'])) {
    header("Location: /AsistenciaVirtual-UTP/View/login.php");
    exit();
}

require_once __DIR__ . '/../../app/modules/students/studentsRepository.php';

$repo   = new StudentsRepository();
$cedula = $_SESSION['cedula'];

$resumenCursos = $repo->getResumenCursosByEstudiante($cedula);
$numCursos     = count($resumenCursos);

// Preparar datos y totales antes de pintar la página
$cursos = [];
$totAsistencias = 0;
$totCantidad    = 0;

foreach ($resumenCursos as $row) {
    $asis  = (int) $row['asistencias'];
    $total = (int) $row['cantidad_asistencias'];
    $pct   = (float) ($row['porcentaje_asistencia'] ?? 0);

    if ($total === 0) {
        $estado = 'none';
        $nota   = 'Aún no hay clases registradas';
    } elseif ($pct > 80) {
        $estado = 'good';
        $nota   = '¡Vas muy bien!';
    } else {
        $estado = $pct >= 50 ? 'average' : 'low';
        // Asistencias seguidas necesarias para superar el 80%
        $faltan = max(1, 4 * $total - 5 * $asis + 1);
        $nota   = $faltan === 1
            ? 'Asiste a la próxima clase para superar el 80%'
            : "Asiste a las próximas $faltan clases para superar el 80%";
    }

    $cursos[] = compact('asis', 'total', 'pct', 'estado', 'nota') + ['nombre' => $row['nombre_curso']];
    $totAsistencias += $asis;
    $totCantidad    += $total;
}

// Porcentaje real: igual que el "Progreso general" del inicio
$general = $totCantidad > 0 ? $totAsistencias * 100 / $totCantidad : 0;

// Datos propios de esta vista (solo cursos que ya tienen clases)
$conClases = array_values(array_filter($cursos, fn($c) => $c['total'] > 0));
// De mayor a menor porcentaje; en empate, primero el que tiene menos ausencias
usort($conClases, fn($a, $b) => [$b['pct'], $a['total'] - $a['asis']] <=> [$a['pct'], $b['total'] - $b['asis']]);
$mejor    = $conClases[0] ?? null;
$reforzar = $conClases ? $conClases[count($conClases) - 1] : null;
if ($reforzar && $reforzar['estado'] === 'good') {
    $reforzar = null;
}
$ausencias = $totCantidad - $totAsistencias;

$conteo = array_count_values(array_column($cursos, 'estado'));
$filtros = [
    'all'     => 'Todos',
    'good'    => 'Más de 80%',
    'average' => '50% a 80%',
    'low'     => 'Menos de 50%',
    'none'    => 'Sin clases',
];
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loodle | Mi rendimiento</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        :root {
            --navy: #283442;
            --teal: #3b6f82;
            --text: #23303d;
            --muted: #6b7885;
            --bg: #edf0f1;
            --soft: #f4f6f7;
            --line: #e6eaec;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: "Segoe UI", system-ui, sans-serif;
            color: var(--text);
            background-color: var(--bg);
            background-image: linear-gradient(#e6eaeb 1px, transparent 1px), linear-gradient(90deg, #e6eaeb 1px, transparent 1px);
            background-size: 42px 42px;
            padding: 30px 20px;
        }
        .rend { max-width: 1440px; margin: auto; display: grid; gap: 24px; }
        .card { background: #fff; border-radius: 14px; box-shadow: 0 4px 16px rgba(30, 45, 60, .07); padding: 24px; }

        /* Resumen */
        .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
        .stat span { color: var(--muted); font-weight: 600; font-size: .95rem; }
        .stat i { float: right; color: var(--teal); font-size: 1.2rem; }
        .stat strong { display: block; font-size: 1.35rem; margin: 10px 0 4px; }
        .stat small { color: var(--muted); }
        .stat.good, .stat.average, .stat.low { border-left: 5px solid var(--state); }

        /* Buscador y filtros */
        h2 { font-size: 1.3rem; }
        .sub { color: var(--muted); }
        .toolbar { display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; margin: 20px 0 12px; }
        .search { display: flex; align-items: center; gap: 10px; background: var(--soft); border: 2px solid transparent; border-radius: 10px; padding: 0 14px; min-width: 260px; color: var(--teal); }
        .search:focus-within { border-color: var(--teal); }
        .search input { border: 0; background: none; outline: 0; font: inherit; color: var(--text); padding: 9px 0; width: 100%; }
        .chips { display: flex; flex-wrap: wrap; gap: 8px; }
        .chip { border: 0; background: var(--soft); color: var(--text); font: inherit; font-size: .9rem; border-radius: 30px; padding: 8px 14px; cursor: pointer; }
        .chip:hover { background: #e5eef1; }
        .chip[aria-pressed="true"] { background: var(--navy); color: #fff; }
        .chip b { margin-left: 4px; opacity: .7; }
        button:focus-visible { outline: 3px solid var(--teal); outline-offset: 2px; }

        /* Tabla */
        table { width: 100%; border-collapse: collapse; }
        th { border-bottom: 1px solid var(--line); text-align: left; }
        th button { border: 0; background: none; font: inherit; font-size: .9rem; font-weight: 700; color: var(--muted); padding: 12px 14px; cursor: pointer; }
        th button:hover { color: var(--teal); }
        td { padding: 14px; border-bottom: 1px solid var(--line); }
        .num { text-align: center; }
        tbody tr { transition: background .15s; }
        tbody tr:hover { background: #f1f6f8; }
        tfoot td { font-weight: 700; border: 0; background: var(--soft); }

        .course { display: flex; align-items: center; gap: 14px; }
        .icon { flex: none; width: 42px; height: 42px; border-radius: 10px; display: grid; place-items: center; background: #e5eef1; color: var(--teal); }
        .course strong { display: block; font-weight: 600; }
        .course small { color: var(--muted); }

        .good { --state: #27ae60; }
        .average { --state: #d39e00; }
        .low { --state: #e74c3c; }
        .none { --state: #a7b1ba; }
        .progress { display: flex; align-items: center; gap: 12px; min-width: 210px; }
        .track { flex: 1; height: 8px; border-radius: 8px; background: var(--line); overflow: hidden; }
        .fill { display: block; height: 100%; background: var(--state); border-radius: 8px; animation: grow .8s ease-out; }
        .value { width: 72px; text-align: right; font-weight: 700; font-size: .92rem; }
        @keyframes grow { from { width: 0; } }

        .empty { text-align: center; color: var(--muted); padding: 30px; }
        [hidden] { display: none !important; }

        /* Tablet */
        .stat strong, .course strong { overflow-wrap: anywhere; }
        @media (max-width: 1000px) {
            .stats { grid-template-columns: 1fr 1fr; }
            .stat:last-child { grid-column: 1 / -1; }
            th button, td { padding-left: 8px; padding-right: 8px; }
            .icon { display: none; }
            .progress { min-width: 150px; }
        }

        /* Celular y tablet vertical */
        @media (max-width: 760px) {
            body { padding: 14px 10px; }
            .rend { gap: 14px; grid-template-columns: minmax(0, 1fr); }
            .card { padding: 16px; }
            .stats { grid-template-columns: minmax(0, 1fr); gap: 10px; }
            .search { width: 100%; min-width: 0; }
            .search input { font-size: 16px; padding: 11px 0; }
            .chips { flex-wrap: nowrap; overflow-x: auto; width: 100%; padding: 4px; }
            .chip { flex: none; min-height: 42px; }

            table, tbody, thead { display: block; }
            tfoot { display: none; }
            thead tr { display: flex; overflow-x: auto; gap: 6px; padding: 4px 4px 10px; }
            th { flex: none; border: 1px solid var(--line); border-radius: 10px; }
            th button { min-height: 40px; padding: 8px 12px; }

            tbody tr { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; padding: 14px; margin-bottom: 12px; border: 1px solid var(--line); border-left: 5px solid var(--state); border-radius: 12px; }
            td { border: 0; padding: 0; }
            td:first-child, td:last-child { grid-column: 1 / -1; }
            .icon { display: grid; width: 38px; height: 38px; }
            .course { align-items: flex-start; }
            td.num { background: var(--soft); border-radius: 8px; padding: 8px; font-size: 1.25rem; font-weight: 700; }
            td.num::before { content: attr(data-label); display: block; font-size: .8rem; font-weight: 400; color: var(--muted); }
            .progress { min-width: 0; }
        }
        @media (prefers-reduced-motion: reduce) { * { animation: none !important; transition: none !important; } }
    </style>
</head>

<body>
    <main class="rend">
        <?php if ($numCursos === 0): ?>
            <div class="card empty">Todavía no tienes cursos con asistencia registrada.</div>
        <?php else: ?>
            <section class="stats">
                <div class="card stat good">
                    <i class="fa-solid fa-trophy"></i><span>Tu mejor curso</span>
                    <strong><?= $mejor ? htmlspecialchars($mejor['nombre'], ENT_QUOTES) : 'Sin datos' ?></strong>
                    <small><?= $mejor ? number_format($mejor['pct'], 2) . '% de asistencia' : 'Aún no hay clases' ?></small>
                </div>
                <div class="card stat <?= $reforzar ? $reforzar['estado'] : 'none' ?>">
                    <i class="fa-solid fa-bullseye"></i><span>Curso a reforzar</span>
                    <strong><?= $reforzar ? htmlspecialchars($reforzar['nombre'], ENT_QUOTES) : 'Ninguno' ?></strong>
                    <small><?= $reforzar ? $reforzar['nota'] : 'No tienes cursos por reforzar' ?></small>
                </div>
                <div class="card stat">
                    <i class="fa-solid fa-user-clock"></i><span>Ausencias acumuladas</span>
                    <strong><?= $ausencias ?></strong>
                    <small><?= count($conClases) ?> de <?= $numCursos ?> cursos ya tienen clases</small>
                </div>
            </section>

            <section class="card">
                <h2>Resumen de tus cursos</h2>
                <p class="sub">Busca, filtra u ordena tus cursos</p>

                <div class="toolbar">
                    <label class="search">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="search" id="buscar" placeholder="Buscar curso" aria-label="Buscar curso">
                    </label>
                    <div class="chips">
                        <?php foreach ($filtros as $key => $label): ?>
                            <button type="button" class="chip" data-filter="<?= $key ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>">
                                <?= $label ?> <b><?= $key === 'all' ? $numCursos : ($conteo[$key] ?? 0) ?></b>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th><button type="button" data-sort="nombre">Curso <i class="fa-solid fa-sort"></i></button></th>
                            <th class="num"><button type="button" data-sort="asis">Asistencias <i class="fa-solid fa-sort"></i></button></th>
                            <th class="num"><button type="button" data-sort="total">Clases <i class="fa-solid fa-sort"></i></button></th>
                            <th><button type="button" data-sort="pct">Porcentaje <i class="fa-solid fa-sort"></i></button></th>
                        </tr>
                    </thead>
                    <tbody id="filas">
                        <?php foreach ($cursos as $c): ?>
                            <tr class="<?= $c['estado'] ?>" data-estado="<?= $c['estado'] ?>" data-nombre="<?= htmlspecialchars($c['nombre'], ENT_QUOTES) ?>" data-asis="<?= $c['asis'] ?>" data-total="<?= $c['total'] ?>" data-pct="<?= $c['pct'] ?>">
                                <td>
                                    <div class="course">
                                        <span class="icon"><i class="fa-solid fa-book-open"></i></span>
                                        <div>
                                            <strong><?= htmlspecialchars($c['nombre'], ENT_QUOTES) ?></strong>
                                            <small><?= $c['nota'] ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td class="num" data-label="Asistencias"><?= $c['asis'] ?></td>
                                <td class="num" data-label="Clases"><?= $c['total'] ?></td>
                                <td>
                                    <div class="progress">
                                        <span class="track"><span class="fill" style="width: <?= min(100, max(0, $c['pct'])) ?>%"></span></span>
                                        <span class="value"><?= $c['total'] === 0 ? '—' : number_format($c['pct'], 2) . '%' ?></span>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Total general</td>
                            <td class="num"><?= $totAsistencias ?></td>
                            <td class="num"><?= $totCantidad ?></td>
                            <td><?= number_format($general, 2) ?>%</td>
                        </tr>
                    </tfoot>
                </table>
                <p class="empty" id="sinResultados" hidden>Ningún curso coincide. Prueba otro nombre o elige "Todos".</p>
            </section>
        <?php endif; ?>
    </main>

    <script>
        (() => {
            const tbody = document.getElementById('filas');
            if (!tbody) return;

            const rows = [...tbody.rows];
            const buscar = document.getElementById('buscar');
            const chips = document.querySelectorAll('[data-filter]');
            const sorters = document.querySelectorAll('[data-sort]');
            const limpiar = t => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
            let filtro = 'all';
            let orden = { key: null, dir: 1 };

            function filtrar() {
                const q = limpiar(buscar.value.trim());
                let visibles = 0;
                rows.forEach(tr => {
                    const ok = (filtro === 'all' || tr.dataset.estado === filtro) &&
                        limpiar(tr.dataset.nombre).includes(q);
                    tr.hidden = !ok;
                    if (ok) visibles++;
                });
                document.getElementById('sinResultados').hidden = visibles > 0;
            }

            buscar.addEventListener('input', filtrar);

            chips.forEach(chip => chip.addEventListener('click', () => {
                filtro = chip.dataset.filter;
                chips.forEach(c => c.setAttribute('aria-pressed', c === chip));
                filtrar();
            }));

            sorters.forEach(btn => btn.addEventListener('click', () => {
                const key = btn.dataset.sort;
                orden = { key, dir: orden.key === key ? -orden.dir : 1 };
                rows.sort((a, b) => orden.dir * (key === 'nombre'
                    ? a.dataset.nombre.localeCompare(b.dataset.nombre, 'es')
                    : a.dataset[key] - b.dataset[key]));
                tbody.append(...rows);
                sorters.forEach(s => {
                    s.querySelector('i').className = 'fa-solid ' +
                        (s !== btn ? 'fa-sort' : orden.dir === 1 ? 'fa-sort-up' : 'fa-sort-down');
                });
            }));
        })();
    </script>
</body>

</html>