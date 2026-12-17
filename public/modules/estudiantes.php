<?php
session_start();
require_once __DIR__ . '/../../app/core/auth/auth.php';
Auth::checkRole(3);
if (!isset($_SESSION['cedula'])) {
    header("Location: /AsistenciaVirtual-UTP/View/login.php");
    exit();
}

require_once __DIR__ . '/../../app/modules/students/studentsRepository.php';
require_once __DIR__ . '/../../app/modules/user/userRepository.php';

$self            = basename(__FILE__);
$repo            = new StudentsRepository();
$cedulaProfesor  = $_SESSION['cedula'];

/* ---------- Conexión mysqli ---------- */

function obtenerConexion(): ?mysqli
{
    // 1) La conexión $conn que ya crea tu config
    if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
        return $GLOBALS['conn'];
    }

    // 2) Si no está cargada en esta petición, se abre con las mismas variables del .env
    if (!isset($_ENV['DB_HOST'])) {
        for ($dir = __DIR__, $i = 0; $i < 6; $i++, $dir = dirname($dir)) {
            if (is_file($dir . '/vendor/autoload.php')) {
                require_once $dir . '/vendor/autoload.php';
                Dotenv\Dotenv::createImmutable($dir)->safeLoad();
                break;
            }
        }
    }
    if (empty($_ENV['DB_HOST'])) {
        return null;
    }

    try {
        $db = new mysqli($_ENV['DB_HOST'], $_ENV['DB_USER'], $_ENV['DB_PASS'], $_ENV['DB_NAME'], (int) ($_ENV['DB_PORT'] ?? 3306));
        if ($db->connect_error) {
            return null;
        }
        $db->set_charset('utf8mb4');
        return $db;
    } catch (Throwable $e) {
        return null;
    }
}

// SELECT preparado -> array de filas asociativas
function consultar(mysqli $db, string $sql, string $tipos = '', array $params = []): array
{
    $st = $db->prepare($sql);
    if (!$st) {
        throw new RuntimeException($db->error);
    }
    if ($params) {
        $st->bind_param($tipos, ...$params);
    }
    if (!$st->execute()) {
        throw new RuntimeException($st->error);
    }
    $res   = $st->get_result();
    $filas = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $st->close();
    return $filas;
}

// getStudents() no trae la cédula: se resuelve por correo con una sola consulta
function cedulasPorCorreo(mysqli $db, array $students): array
{
    $correos = array_values(array_unique(array_filter(array_column($students, 'correo'))));
    if (!$correos) {
        return [];
    }
    try {
        $in    = implode(',', array_fill(0, count($correos), '?'));
        $filas = consultar($db, "SELECT correo, cedula FROM usuarios WHERE correo IN ($in)", str_repeat('s', count($correos)), $correos);
        return array_column($filas, 'cedula', 'correo');
    } catch (Throwable $e) {
        return [];
    }
}

// Cédulas por correo usando UserRepository::getUsers() (devuelve cedula y correo), por bloques
function cedulasPorCorreoUsuarios(UserRepository $usuarios, array $correosPendientes): array
{
    $mapa   = [];
    $limite = 500;
    for ($offset = 0; $correosPendientes && $offset < 20000; $offset += $limite) {
        $bloque = $usuarios->getUsers($limite, $offset);
        if (!$bloque) {
            break;
        }
        foreach ($bloque as $u) {
            if (in_array($u['correo'], $correosPendientes, true)) {
                $mapa[$u['correo']] = $u['cedula'];
                $correosPendientes  = array_diff($correosPendientes, [$u['correo']]);
            }
        }
        if (count($bloque) < $limite) {
            break;
        }
    }
    return $mapa;
}

// Asistencia del estudiante curso por curso, solo en los cursos de este docente.
// % = presentes / registros (si la tardanza debe contar como asistencia, se cambia aquí).
function rendimientoPorCurso(mysqli $db, string $cedulaEstudiante, string $cedulaProfesor): array
{
    $sql = "SELECT c.id_curso, c.nombre_curso,
                   COUNT(ad.id_asistencia_detalle)  AS total,
                   SUM(ad.asistencia = 'Presente')  AS presentes,
                   SUM(ad.asistencia = 'Ausente')   AS ausentes,
                   SUM(ad.asistencia = 'Tardanza')  AS tardanzas
            FROM estudiantes_cursos ec
            JOIN profesor_curso pc ON pc.id_curso = ec.id_curso AND pc.cedula_profesor = ?
            JOIN cursos c          ON c.id_curso = ec.id_curso
            LEFT JOIN asistencia a ON a.id_curso = c.id_curso AND a.cedula_profesor = ?
            LEFT JOIN asistencia_detalle ad
                   ON ad.id_asistencia = a.id_asistencia AND ad.cedula = ec.cedula
            WHERE ec.cedula = ?
            GROUP BY c.id_curso, c.nombre_curso
            ORDER BY c.nombre_curso";

    $cursos = [];
    foreach (consultar($db, $sql, 'sss', [$cedulaProfesor, $cedulaProfesor, $cedulaEstudiante]) as $r) {
        $total     = (int) $r['total'];
        $presentes = (int) $r['presentes'];
        $cursos[] = [
            'id_curso'     => (int) $r['id_curso'],
            'nombre_curso' => $r['nombre_curso'],
            'total'        => $total,
            'presentes'    => $presentes,
            'ausentes'     => (int) $r['ausentes'],
            'tardanzas'    => (int) $r['tardanzas'],
            'pct'          => $total > 0 ? round($presentes / $total * 100, 2) : null,
        ];
    }
    return $cursos;
}

// Perfil + rendimiento + últimas notificaciones. null si el estudiante no es de este docente.
function detalleEstudiante(mysqli $db, string $cedulaEstudiante, string $cedulaProfesor): ?array
{
    $sql = "SELECT u.cedula, u.nombre, u.apellido, u.correo,
                   e.estado_academico, ca.nombre_carrera, g.id_grupo, g.nombre_grupo
            FROM usuarios u
            JOIN estudiantes e      ON e.cedula = u.cedula
            LEFT JOIN carreras ca   ON ca.id_carrera = e.id_carrera
            LEFT JOIN grupos g      ON g.id_grupo = e.id_grupo
            WHERE u.cedula = ?
              AND EXISTS (SELECT 1
                          FROM estudiantes_cursos ec
                          JOIN profesor_curso pc ON pc.id_curso = ec.id_curso
                          WHERE ec.cedula = u.cedula AND pc.cedula_profesor = ?)";
    $filas = consultar($db, $sql, 'ss', [$cedulaEstudiante, $cedulaProfesor]);
    if (!$filas) {
        return null;
    }
    $perfil = $filas[0];

    $cursos = rendimientoPorCurso($db, $cedulaEstudiante, $cedulaProfesor);

    $total = $presentes = $ausentes = $tardanzas = 0;
    foreach ($cursos as $c) {
        $total     += $c['total'];
        $presentes += $c['presentes'];
        $ausentes  += $c['ausentes'];
        $tardanzas += $c['tardanzas'];
    }

    $notificaciones = consultar(
        $db,
        "SELECT n.asunto, n.tipo, n.es_urgente, n.estado, n.fecha_envio
         FROM notificaciones_usuarios nu
         JOIN notificaciones n ON n.id = nu.id_notificacion
         WHERE nu.cedula_estudiante = ? AND nu.cedula_profesor = ?
         ORDER BY n.fecha_envio DESC
         LIMIT 5",
        'ss',
        [$cedulaEstudiante, $cedulaProfesor]
    );

    return [
        'perfil'         => $perfil,
        'cursos'         => $cursos,
        'resumen'        => [
            'total'     => $total,
            'presentes' => $presentes,
            'ausentes'  => $ausentes,
            'tardanzas' => $tardanzas,
            'pct'       => $total > 0 ? round($presentes / $total * 100, 2) : null,
        ],
        'notificaciones' => $notificaciones,
    ];
}

// Nivel según el % de asistencia (mismos umbrales que la tabla)
function nivelAsistencia(?float $pct): string
{
    if ($pct === null) {
        return 'riesgo';
    }
    return $pct > 80 ? 'aldia' : ($pct < 50 ? 'critico' : 'riesgo');
}

// Registra una notificación por estudiante (tablas notificaciones y notificaciones_usuarios).
// $plantillas trae un mensaje por nivel (critico, riesgo, aldia); cada estudiante recibe el de su nivel.
// Si no hay plantilla para su nivel se usa $mensajeGeneral.
// {nombre} y {asistencia} se reemplazan con los datos de cada estudiante.
function notificarRendimiento(
    mysqli $db,
    string $cedulaProfesor,
    array $cedulas,
    string $asunto,
    array $plantillas,
    string $mensajeGeneral,
    array $niveles,
    bool $urgente,
    bool $urgenteSoloCriticos
): int {
    $enviados = 0;

    $db->begin_transaction();
    try {
        $insNot = $db->prepare(
            "INSERT INTO notificaciones
                (tipo, asunto, mensaje, es_urgente, estado, cedula_profesor, correo_destinatario)
             VALUES ('rendimiento', ?, ?, ?, 'no_leida', ?, ?)"
        );
        $insUsr = $db->prepare(
            "INSERT INTO notificaciones_usuarios
                (id_notificacion, cedula_profesor, cedula_estudiante, fecha_recibido)
             VALUES (?, ?, ?, NOW())"
        );
        if (!$insNot || !$insUsr) {
            throw new RuntimeException($db->error);
        }

        $mensaje = $correo = $ced = '';
        $esUrgente = 0;
        $idNot = 0;
        $insNot->bind_param('ssiss', $asunto, $mensaje, $esUrgente, $cedulaProfesor, $correo);
        $insUsr->bind_param('iss', $idNot, $cedulaProfesor, $ced);

        foreach (array_unique($cedulas) as $ced) {
            $detalle = detalleEstudiante($db, $ced, $cedulaProfesor);
            if (!$detalle) {
                continue; // no es estudiante de este docente
            }

            $p   = $detalle['perfil'];
            $pct = $detalle['resumen']['pct'];

            // Nivel que vio el docente en la tabla; si falta o es inválido, se calcula
            $nivel = $niveles[$ced] ?? '';
            if (!in_array($nivel, ['critico', 'riesgo', 'aldia'], true)) {
                $nivel = nivelAsistencia($pct);
            }

            $base = $plantillas[$nivel] ?? $mensajeGeneral;
            if ($base === '') {
                continue;
            }

            $correo    = $p['correo'];
            $esUrgente = ($urgente && (!$urgenteSoloCriticos || $nivel === 'critico')) ? 1 : 0;
            $mensaje   = strtr($base, [
                '{nombre}'     => $p['nombre'] . ' ' . $p['apellido'],
                '{asistencia}' => number_format((float) ($pct ?? 0), 2),
            ]);

            if (!$insNot->execute()) {
                throw new RuntimeException($insNot->error);
            }
            $idNot = $db->insert_id;
            if (!$insUsr->execute()) {
                throw new RuntimeException($insUsr->error);
            }

            // TODO: si ya tienes un servicio de correo, llámalo aquí con $correo, $asunto y $mensaje.

            $enviados++;
        }

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        return 0;
    }

    return $enviados;
}

$userRepo = new UserRepository();
$db = obtenerConexion();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    header('Content-Type: application/json; charset=utf-8');

    if (!hash_equals(Auth::csrfToken(), $_POST['csrf_token'] ?? '')) {
        echo json_encode(['status' => 'error', 'message' => 'Token CSRF inválido.']);
        exit();
    }

    $accion = $_POST['accion'] ?? '';

    if ($accion === 'detalle_estudiante') {

        $cedulaEst = trim($_POST['cedula'] ?? '');

        if ($cedulaEst === '') {
            echo json_encode(['status' => 'error', 'message' => 'Falta la cédula del estudiante.']);
            exit();
        }

        if (!$db) {
            echo json_encode(['status' => 'error', 'message' => 'No se pudo obtener la conexión a la base de datos.']);
            exit();
        }

        try {
            $detalle = detalleEstudiante($db, $cedulaEst, $cedulaProfesor);
        } catch (Throwable $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error al consultar la base de datos.']);
            exit();
        }

        if (!$detalle) {
            echo json_encode(['status' => 'error', 'message' => 'El estudiante no pertenece a tus cursos.']);
            exit();
        }

        echo json_encode(['status' => 'success', 'data' => $detalle]);
        exit();
    }

    if ($accion === 'notificar_rendimiento') {

        $cedulasSel = $_POST['cedulas'] ?? [];
        $mensaje    = trim($_POST['mensaje'] ?? '');
        $asunto     = trim($_POST['asunto'] ?? '') ?: 'Seguimiento de asistencia';
        $urgente    = !empty($_POST['urgente']);
        $soloCrit   = ($_POST['urgente_modo'] ?? '') === 'criticos';

        // Un mensaje por nivel (cuando se notifica a varios)
        $plantillas = [];
        $recibidas  = is_array($_POST['mensajes'] ?? null) ? $_POST['mensajes'] : [];
        foreach (['critico', 'riesgo', 'aldia'] as $nivel) {
            $t = trim((string) ($recibidas[$nivel] ?? ''));
            if ($t !== '') {
                $plantillas[$nivel] = $t;
            }
        }

        // Nivel de cada estudiante tal como lo vio el docente en la tabla
        $niveles = [];
        if (is_array($_POST['niveles'] ?? null)) {
            foreach ($_POST['niveles'] as $c => $n) {
                $niveles[(string) $c] = is_string($n) ? $n : '';
            }
        }

        if (!is_array($cedulasSel) || count($cedulasSel) === 0 || ($mensaje === '' && !$plantillas)) {
            echo json_encode(['status' => 'error', 'message' => 'Selecciona al menos un estudiante y escribe el mensaje.']);
            exit();
        }

        if (!$db) {
            echo json_encode(['status' => 'error', 'message' => 'No se pudo obtener la conexión a la base de datos.']);
            exit();
        }

        $enviados = notificarRendimiento(
            $db,
            $cedulaProfesor,
            array_map('trim', $cedulasSel),
            $asunto,
            $plantillas,
            $mensaje,
            $niveles,
            $urgente,
            $soloCrit
        );

        echo json_encode([
            'status'  => $enviados > 0 ? 'success' : 'error',
            'message' => $enviados > 0
                ? "Notificación enviada a $enviados estudiante(s)."
                : 'No se pudo enviar la notificación.'
        ]);
        exit();
    }
}

// Parámetros de paginación y filtros
$limit        = 30;
$page         = isset($_GET['page'])         ? max(1, (int)$_GET['page'])       : 1;
$offset       = ($page - 1) * $limit;
$cedulaFilter = isset($_GET['cedulaFilter']) ? trim($_GET['cedulaFilter'])      : null;
$groupFilter  = isset($_GET['groupFilter'])  ? trim($_GET['groupFilter'])       : null;
$courseFilter = isset($_GET['courseFilter']) ? trim($_GET['courseFilter'])      : null;
$search       = isset($_GET['search'])       ? trim($_GET['search'])            : '';

// Datos
$students         = $repo->getStudents($cedulaProfesor, $limit, $offset, $cedulaFilter, $groupFilter, $courseFilter);
$totalEstudiantes = $repo->countStudents($cedulaProfesor, $cedulaFilter, $groupFilter, $courseFilter);
$cedulas          = $repo->getCedulasByProfesor($cedulaProfesor, $search, $groupFilter, $courseFilter);
$groups           = $repo->getGroupsByProfesor($cedulaProfesor);
$cursos           = $repo->getCoursesByProfesor($cedulaProfesor);
$totalPages       = (int) ceil($totalEstudiantes / $limit);

// getStudents() no trae la cédula, y las acciones la necesitan: se completa por correo.
// 1) Con la conexión mysqli: una sola consulta.  2) Lo que falte, con UserRepository::getUsers().
$mapaCedulas = $db ? cedulasPorCorreo($db, $students) : [];

$pendientes = array_values(array_diff(array_unique(array_column($students, 'correo')), array_keys($mapaCedulas)));
if ($pendientes) {
    $mapaCedulas += cedulasPorCorreoUsuarios($userRepo, $pendientes);
}

foreach ($students as &$est) {
    $est['cedula'] = $est['cedula'] ?? ($mapaCedulas[$est['correo']] ?? '');
}
unset($est);

// Helper para construir query string de paginación
function buildPageQuery(int $targetPage, array $get): string
{
    $params = ['page' => $targetPage];
    foreach (['search', 'groupFilter', 'courseFilter', 'cedulaFilter'] as $key) {
        if (!empty($get[$key])) {
            $params[$key] = $get[$key];
        }
    }
    return '?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loodle | Monitoreo y Control de Asistencia</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="/../AsistenciaVirtual-UTP/public/assets/css/estudiantes.css">
    <link rel="stylesheet" href="/AsistenciaVirtual-UTP/public/assets/css/module-layout.css?v=<?= filemtime(__DIR__ . '/../assets/css/module-layout.css') ?>">
</head>

<body>
    <main class="main-content">

        <!-- Filtros -->
        <div class="filters-card">
            <form method="GET" action="" id="filterForm">
                <div class="row g-3 align-items-end">

                    <div class="col-md-3">
                        <label class="form-label fw-bold">Buscar</label>
                        <select class="form-select" name="cedulaFilter" onchange="this.form.submit()">
                            <option value="">Todas las cédulas</option>
                            <?php foreach ($cedulas as $c): ?>
                                <option value="<?= htmlspecialchars($c['cedula'], ENT_QUOTES) ?>"
                                    <?= $cedulaFilter === $c['cedula'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['cedula'], ENT_QUOTES) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold">Curso</label>
                        <select class="form-select" name="courseFilter" onchange="this.form.submit()">
                            <option value="">Todos los cursos</option>
                            <?php foreach ($cursos as $curso): ?>
                                <option value="<?= htmlspecialchars($curso['id_curso'], ENT_QUOTES) ?>"
                                    <?= $courseFilter === $curso['id_curso'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($curso['nombre_curso'], ENT_QUOTES) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold">Grupo</label>
                        <select class="form-select" name="groupFilter" onchange="this.form.submit()">
                            <option value="">Todos los grupos</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?= htmlspecialchars($group['id_grupo'], ENT_QUOTES) ?>"
                                    <?= $groupFilter === $group['id_grupo'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($group['id_grupo'], ENT_QUOTES) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Filtro de seguimiento (solo sobre los estudiantes de esta página) -->
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Seguimiento</label>
                        <select class="form-select" id="seguimientoFilter">
                            <option value="">Todos</option>
                            <option value="critico">Crítico (&lt; 50%)</option>
                            <option value="riesgo">En riesgo (50–80%)</option>
                            <option value="aldia">Al día (&gt; 80%)</option>
                        </select>
                    </div>

                </div>
            </form>
        </div>

        <!-- Barra de selección múltiple -->
        <div class="selection-bar d-none" id="selectionBar">
            <span><strong id="selectionCount">0</strong> estudiantes seleccionados</span>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnCancelarSeleccion">
                    <i class="fa-solid fa-xmark"></i> Cancelar
                </button>
                <button type="button" class="btn btn-primary btn-sm" id="btnNotificarSeleccionados">
                    <i class="fa-solid fa-bell"></i> Notificar seleccionados
                </button>
            </div>
        </div>

        <!-- Tabla -->
        <div class="form-container">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:40px">
                                <input type="checkbox" class="form-check-input" id="selectAll" aria-label="Seleccionar todos">
                            </th>
                            <th>Nombre Completo</th>
                            <th>Correo Institucional</th>
                            <th>IdGrupo</th>
                            <th>IdCurso</th>
                            <th>% Asistencia</th>
                            <th>Estado de cuenta</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($students)): ?>
                            <?php foreach ($students as $student): ?>
                                <?php
                                $pct = (float) $student['porcentaje_asistencia'];
                                if ($pct > 80) {
                                    $colorPct = 'bg-success';
                                    $nivel    = 'aldia';
                                } elseif ($pct < 50) {
                                    $colorPct = 'bg-danger';
                                    $nivel    = 'critico';
                                } else {
                                    $colorPct = 'bg-warning';
                                    $nivel    = 'riesgo';
                                }
                                $colorEstado = match ($student['estado_academico']) {
                                    'Activo'   => 'bg-success',
                                    'Retirado' => 'bg-danger',
                                    default    => 'bg-warning'
                                };
                                $nombreCompleto = $student['nombre'] . ' ' . $student['apellido'];
                                $cedulaEst      = $student['cedula'] ?? '';
                                $grupoMostrar   = $student['id_grupo'];
                                ?>
                                <tr data-nivel="<?= $nivel ?>"
                                    data-cedula="<?= htmlspecialchars($cedulaEst, ENT_QUOTES) ?>"
                                    data-nombre="<?= htmlspecialchars($nombreCompleto, ENT_QUOTES) ?>"
                                    data-pct="<?= number_format($pct, 2) ?>"
                                    data-curso="<?= htmlspecialchars($student['cursos'] ?? '', ENT_QUOTES) ?>"
                                    data-correo="<?= htmlspecialchars($student['correo'], ENT_QUOTES) ?>"
                                    data-grupo="<?= htmlspecialchars($grupoMostrar, ENT_QUOTES) ?>"
                                    data-estado="<?= htmlspecialchars($student['estado_academico'], ENT_QUOTES) ?>">
                                    <td>
                                        <input type="checkbox" class="form-check-input row-check"
                                            aria-label="Seleccionar a <?= htmlspecialchars($nombreCompleto, ENT_QUOTES) ?>">
                                    </td>
                                    <td><?= htmlspecialchars($nombreCompleto, ENT_QUOTES) ?></td>
                                    <td><?= htmlspecialchars($student['correo'], ENT_QUOTES) ?></td>
                                    <td><?= htmlspecialchars($grupoMostrar, ENT_QUOTES) ?></td>
                                    <td><?= htmlspecialchars($student['cursos'] ?? '', ENT_QUOTES) ?></td>
                                    <td><span class="badge attendance-percent <?= $colorPct ?>"><?= number_format($pct, 2) ?>%</span></td>
                                    <td><span class="badge <?= $colorEstado ?>"><?= htmlspecialchars($student['estado_academico'], ENT_QUOTES) ?></span></td>
                                    <td class="text-end">
                                        <div class="dropdown">
                                            <button class="btn-actions" type="button"
                                                data-bs-toggle="dropdown" aria-expanded="false">
                                                Acciones <i class="fa-solid fa-chevron-down"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end actions-menu">
                                                <li class="actions-header"><?= htmlspecialchars($nombreCompleto, ENT_QUOTES) ?></li>
                                                <li>
                                                    <button type="button" class="dropdown-item action-item" data-accion="perfil">
                                                        <span class="action-icon icon-profile"><i class="fa-solid fa-id-card"></i></span>
                                                        <span class="action-text"><strong>Ver perfil</strong><small>Datos y notificaciones enviadas</small></span>
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item action-item" data-accion="rendimiento">
                                                        <span class="action-icon icon-performance"><i class="fa-solid fa-chart-line"></i></span>
                                                        <span class="action-text"><strong>Consultar rendimiento</strong><small>Asistencia por curso</small></span>
                                                    </button>
                                                </li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <button type="button" class="dropdown-item action-item" data-accion="notificar">
                                                        <span class="action-icon icon-notify"><i class="fa-solid fa-bell"></i></span>
                                                        <span class="action-text"><strong>Notificar rendimiento</strong><small>Redactar y enviar mensaje</small></span>
                                                    </button>
                                                </li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center">No hay resultados</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Paginación -->
        <div class="pagination-container">
            <nav>
                <ul class="pagination">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= buildPageQuery($page - 1, $_GET) ?>">&laquo; Anterior</a>
                        </li>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php if ($i <= 3 || $i > $totalPages - 3 || abs($i - $page) <= 1): ?>
                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= buildPageQuery($i, $_GET) ?>"><?= $i ?></a>
                            </li>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= buildPageQuery($page + 1, $_GET) ?>">Siguiente &raquo;</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <div class="text-center mt-2">
                Mostrando <?= count($students) ?> de <?= $totalEstudiantes ?> estudiantes
            </div>
        </div>

    </main>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
    <?php require __DIR__ . '/estudiante_modal.php'; ?>
    <script>
        // ---------- Menú de acciones: popper fijo para que no lo recorte .table-responsive ----------
        document.querySelectorAll('.btn-actions').forEach(btn => {
            new bootstrap.Dropdown(btn, {
                popperConfig: (def) => ({ ...def, strategy: 'fixed' })
            });
        });

        // ---------- Filtro de seguimiento (solo filas de la página actual) ----------
        const rows = Array.from(document.querySelectorAll('tbody tr[data-nivel]'));
        document.getElementById('seguimientoFilter').addEventListener('change', function() {
            rows.forEach(tr => {
                tr.classList.toggle('d-none', this.value !== '' && tr.dataset.nivel !== this.value);
            });
            refreshSelection();
        });

        // ---------- Selección múltiple ----------
        const selectAll = document.getElementById('selectAll');
        const bar = document.getElementById('selectionBar');
        const countEl = document.getElementById('selectionCount');

        function visibleRows() {
            return rows.filter(tr => !tr.classList.contains('d-none'));
        }

        function selectedRows() {
            return visibleRows().filter(tr => tr.querySelector('.row-check').checked);
        }

        function refreshSelection() {
            const sel = selectedRows();
            countEl.textContent = sel.length;
            bar.classList.toggle('d-none', sel.length === 0);
            const vis = visibleRows();
            selectAll.checked = vis.length > 0 && sel.length === vis.length;
        }

        selectAll.addEventListener('change', function() {
            visibleRows().forEach(tr => tr.querySelector('.row-check').checked = this.checked);
            refreshSelection();
        });
        rows.forEach(tr => tr.querySelector('.row-check').addEventListener('change', refreshSelection));

        // ---------- Acciones por estudiante (los modales viven en estudiante_modal.php) ----------
        document.addEventListener('click', function(e) {
            const item = e.target.closest('[data-accion]');
            const tr = item ? item.closest('tr') : null;
            if (!tr) return;
            if (item.dataset.accion === 'perfil') abrirPerfil(tr);
            if (item.dataset.accion === 'rendimiento') abrirRendimiento(tr);
            if (item.dataset.accion === 'notificar') abrirNotificacion([tr]);
        });

        document.getElementById('btnNotificarSeleccionados').addEventListener('click', () => {
            const sel = selectedRows();
            if (sel.length) abrirNotificacion(sel);
        });

        // ---------- Cancelar selección ----------
        function limpiarSeleccion() {
            rows.forEach(tr => tr.querySelector('.row-check').checked = false);
            selectAll.checked = false;
            refreshSelection();
        }

        document.getElementById('btnCancelarSeleccion').addEventListener('click', limpiarSeleccion);

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !document.querySelector('.modal.show')) limpiarSeleccion();
        });
    </script>
</body>

</html>