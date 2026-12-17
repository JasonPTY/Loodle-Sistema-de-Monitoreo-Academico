<?php
session_start();

require_once __DIR__ . '/../../app/modules/notification/notificationRepository.php';

// =====================================================================
// 1. Autenticación (con remember_me)
// =====================================================================
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    if (isset($_COOKIE['remember_me'])) {
        require_once __DIR__ . '/../../Model/User.php';
        require_once __DIR__ . '/../../app/core/database/Database.php';

        $conn     = Database::getConnection();
        $usuarios = new Usuarios($conn);
        $usuario  = $usuarios->obtenerUsuarioPorToken($_COOKIE['remember_me']);

        if ($usuario) {
            session_regenerate_id(true);
            $_SESSION['loggedin'] = true;
            $_SESSION['cedula']   = $usuario['cedula'];
            $_SESSION['nombre']   = $usuario['nombre'];
            $_SESSION['apellido'] = $usuario['apellido'];
            $_SESSION['id_tipoUsuario'] = (int) $usuario['id_tipoUsuario'];
            header("Location: /AsistenciaVirtual-UTP/public/modules/index.php");
            exit;
        }
    }
    header("Location: /AsistenciaVirtual-UTP/View/login.php");
    exit;
}

// =====================================================================
// 2. Datos del usuario
// =====================================================================
$cedula = $_SESSION['cedula'];
$repo   = new NotificationRepository();
$self   = basename(__FILE__);

$idTipoUsuario     = $repo->getTipoUsuario($cedula);
$esEstudiante      = $idTipoUsuario === 2;
$notificationCount = 0;

if ($esEstudiante) {
    $correo            = $repo->getCorreoByCedula($cedula);
    $notificationCount = $correo ? $repo->countNotificacionesEstudiante($correo) : 0;
}

// =====================================================================
// 3. Menú por tipo de usuario
//    id de la sección => [texto, icono, archivo, carga diferida, título del iframe]
// =====================================================================
$menus = [
    1 => [ // Administrador
        'dashboard'      => ['Inicio', 'fa-tachometer-alt', 'inicioAdm.php'],
        'usuarios'       => ['Usuarios', 'fa-users', 'gestUsuarios.php'],
        'cursos'         => ['Cursos', 'fa-book', 'gestCursos.php'],
        'reporte'        => ['Reporte General', 'fa-history', 'reportesAdm.php'],
        'perfilProfesor' => ['Mi Perfil', 'fa-user-circle', 'perfil.php'],
    ],
    3 => [ // Docente
        'dashboard'         => ['Inicio', 'fa-tachometer-alt', 'dashboard.php'],
        'cursosProfesor'    => ['Cursos', 'fa-book-open', 'cursosProfesor.php', true, 'Cursos asignados'],
        'calendarioDocente' => ['Mi horario', 'fa-calendar-alt', 'calendario_docente.php'],
        'estudiantes'       => ['Estudiantes', 'fa-users', 'estudiantes.php'],
        'gestion'           => ['Asistencias', 'fa-book', 'gestionAsistencia.php'],
        'historial'         => ['Historial', 'fa-history', 'historial.php'],
        'notificaciones'    => ['Notificaciones', 'fa-bell', 'notificaciones.php'],
        'reporte'           => ['Reportes', 'fa-chart-bar', 'reportes.php'],
        'perfilProfesor'    => ['Mi Perfil', 'fa-user-circle', 'perfil.php'],
    ],
    2 => [ // Estudiante
        'inicioEstudiantes'         => ['Inicio', 'fa-home', 'inicioEstudiantes.php'],
        'clase'                     => ['Mis clases', 'fa-calendar-alt', 'calendario.php'],
        'miRendimiento'             => ['Mi rendimiento', 'fa-chart-line', 'rendimiento_estudiante.php'],
        'notificacionesEstudiantes' => ['Mis Notificaciones', 'fa-bell', 'notificaciones.php'],
        'perfilEstudiante'          => ['Mi perfil', 'fa-user-circle', 'perfil.php'],
    ],
];

$menu          = $menus[$idTipoUsuario] ?? [];
$seccionInicio = array_key_first($menu);
$seccionPerfil = $esEstudiante ? 'perfilEstudiante' : 'perfilProfesor';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loodle | Monitoreo y Control de Asistencia</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/index.css?v=<?= filemtime(__DIR__ . '/../assets/css/index.css') ?>">
    <link rel="icon" href="/../AsistenciaVirtual-UTP/public/assets/img/Logo-icono.png">
    <script src="../assets/scripts/scripts.js?v=<?= filemtime(__DIR__ . '/../assets/scripts/scripts.js') ?>" defer></script>
    <style>
        .notification-pulse { animation: pulse 1.5s infinite; }
        @keyframes pulse {
            0%   { transform: scale(1);   }
            50%  { transform: scale(1.1); }
            100% { transform: scale(1);   }
        }
        .notification-dropdown { position: absolute; top: 100%; right: 0; z-index: 1000; display: none; }
        .notification-btn:focus + .notification-dropdown,
        .notification-dropdown:hover { display: block; }
    </style>
</head>
<body>

<!-- ================= Barra lateral ================= -->
<div class="sidebar" id="sidebar">
    <div class="icon-container">
        <img class="sidebar-logo" src="../assets/img/Logo-blanco.png" alt="Loodle">
    </div>
    <hr>
    <nav>
        <?php foreach ($menu as $id => [$texto, $icono]): ?>
            <a class="nav-link<?= $esEstudiante && $id === $seccionInicio ? ' active' : '' ?>" href="#" data-section="<?= $id ?>"><i class="fas <?= $icono ?>"></i> <?= $texto ?></a>
        <?php endforeach; ?>
    </nav>
</div>

<!-- ================= Contenido principal ================= -->
<div class="main-content" id="main-content">

    <!-- Encabezado -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div class="d-flex align-items-center">
            <button class="btn btn-light navbar-toggle" id="toggle-sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h2 id="section-title" class="mb-0 ms-2">Inicio</h2>
        </div>

        <div class="d-flex align-items-center position-relative">
            <!-- Campana de notificaciones -->
            <?php if ($esEstudiante): ?>
                <!-- El número y el aviso los muestra/oculta el script del final (según lo que ya viste) -->
                <div class="position-relative">
                    <button class="btn btn-light notification-btn" type="button" id="notification-dropdown">
                        <i class="fas fa-bell"></i>
                        <span class="badge bg-danger d-none" id="notification-badge">0</span>
                    </button>
                    <div class="dropdown-menu notification-dropdown show d-none" id="notification-aviso">
                        <div class="dropdown-item">
                            <strong>Tienes notificaciones pendientes</strong>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="dropdown me-3">
                    <button class="btn btn-light" type="button" disabled>
                        <i class="fas fa-bell"></i>
                        <span class="badge bg-secondary">0</span>
                    </button>
                </div>
            <?php endif; ?>

            <!-- Menú de usuario -->
            <div class="dropdown">
                <button class="btn btn-light" type="button" data-bs-toggle="dropdown">
                    <i class="fas fa-user-circle me-1"></i>
                </button>
                <ul class="dropdown-menu">
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="#" id="verPerfil">Ver perfil</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="#" onclick="confirmarCierreSesion(event)">Cerrar sesión</a></li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Secciones -->
    <?php foreach ($menu as $id => $item): ?>
        <div id="<?= $id ?>" class="section<?= $id === $seccionInicio ? ' active' : '' ?>">
            <iframe <?= !empty($item[3]) ? 'data-src' : 'src' ?>="<?= $item[2] ?>"<?= isset($item[4]) ? ' title="' . $item[4] . '"' : '' ?>></iframe>
        </div>
    <?php endforeach; ?>
</div>

<!-- ================= Scripts ================= -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
<script>
const SELF = '<?= $self ?>';

function confirmarCierreSesion(event) {
    event.preventDefault();
    if (confirm('¿Estás seguro de que deseas cerrar sesión?')) {
        window.location.href = '/AsistenciaVirtual-UTP/logout.php';
    }
}

function activarSeccion(id, titulo) {
    document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
    document.getElementById(id)?.classList.add('active');
    document.getElementById('section-title').textContent = titulo;
    document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
    document.querySelector(`.nav-link[data-section="${id}"]`)?.classList.add('active');
}

document.addEventListener('DOMContentLoaded', function () {
    document.getElementById('verPerfil')?.addEventListener('click', function (e) {
        e.preventDefault();
        activarSeccion('<?= $seccionPerfil ?>', 'Mi Perfil');
    });
});
</script>

<?php if ($esEstudiante): ?>
<script>
// ---------- Campana del estudiante ----------
// Se muestra solo lo que el estudiante aún no ha visto:
//   - Al hacer clic en la campana o entrar a "Mis Notificaciones", el número y el aviso desaparecen.
//   - Si llega una notificación nueva, vuelven a aparecer (con la cantidad de nuevas).
//   - Lo ya visto no reaparece al recargar la página (se recuerda en este navegador).
(function () {
    const btn   = document.getElementById('notification-dropdown');
    const badge = document.getElementById('notification-badge');
    const aviso = document.getElementById('notification-aviso');
    if (!btn || !badge || !aviso) return;

    const KEY = 'loodle_notif_vistas_' + <?= json_encode((string) $cedula) ?>;
    const INTERVALO_MS = 30000;

    let actual = <?= (int) $notificationCount ?>;   // pendientes ahora
    let vistas = 0;                                 // pendientes que ya vio
    try { vistas = parseInt(localStorage.getItem(KEY), 10) || 0; } catch (e) {}

    function enNotificaciones() {
        const s = document.getElementById('notificacionesEstudiantes');
        return !!(s && s.classList.contains('active'));
    }

    function render() {
        if (enNotificaciones()) vistas = actual;   // si está viendo la sección, todo cuenta como visto
        vistas = Math.min(vistas, actual);         // si leyó algunas, baja la referencia
        try { localStorage.setItem(KEY, String(vistas)); } catch (e) {}

        const nuevas = actual - vistas;
        badge.textContent = nuevas;
        badge.classList.toggle('d-none', nuevas <= 0);
        aviso.classList.toggle('d-none', nuevas <= 0);
        btn.classList.toggle('notification-pulse', nuevas > 0);
    }

    function marcarVistas() {
        vistas = actual;
        render();
    }

    async function consultar() {
        try {
            const r = await fetch('contarNotificaciones.php', { cache: 'no-store', credentials: 'same-origin' });
            if (!r.ok) return;
            const d = await r.json();
            actual = parseInt(d.count, 10) || 0;
            render();
        } catch (e) { /* sin conexión: se reintenta en el próximo ciclo */ }
    }

    // Clic en la campana: oculta y lleva a Mis Notificaciones
    btn.addEventListener('click', function (e) {
        e.preventDefault();
        marcarVistas();
        activarSeccion('notificacionesEstudiantes', 'Mis Notificaciones');
    });

    // Clic en "Mis Notificaciones" del menú lateral
    document.querySelector('.nav-link[data-section="notificacionesEstudiantes"]')
        ?.addEventListener('click', marcarVistas);

    // Revisa si llegó algo nuevo cada cierto tiempo y al volver a la pestaña
    setInterval(consultar, INTERVALO_MS);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') consultar();
    });

    // Para que otras pantallas (iframes) pidan actualizar al instante: parent.actualizarNotificaciones()
    window.actualizarNotificaciones = consultar;

    render();
})();
</script>
<?php endif; ?>
</body>
</html>