<?php
session_start();
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../app/core/auth/auth.php';
Auth::checkRole(3);
if (!isset($_SESSION['cedula'])) {
    header("Location: /AsistenciaVirtual-UTP/View/login.php");
    exit();
}
$cedula_profesor = $_SESSION['cedula'];

require_once __DIR__ . '/../../app/modules/dashboard/dashboardRepository.php';

$dashboardRepository = new DashboardRepository();

$totalEstudiantes      = $dashboardRepository->getTotalStudents($cedula_profesor);
$totalCursosImpartidos = $dashboardRepository->getTotalCourses($cedula_profesor);
$totalClasesDictadas   = $dashboardRepository->getTotalClasses($cedula_profesor);
$asistencia_promedio   = $dashboardRepository->getAverageAttendance($cedula_profesor);
$attendanceClass = $asistencia_promedio > 80
    ? 'attendance-good'
    : ($asistencia_promedio >= 50 ? 'attendance-average' : 'attendance-low');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loodle | Monitoreo y Control de Asistencia</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="/../AsistenciaVirtual-UTP/public/assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>">
    <link rel="stylesheet" href="/AsistenciaVirtual-UTP/public/assets/css/module-layout.css?v=<?= filemtime(__DIR__ . '/../assets/css/module-layout.css') ?>">
</head>
<body>
<main role="main" class="main-content dashboard-page">
    <header class="dashboard-header">
        <div class="dashboard-intro">
            <p class="dashboard-eyebrow">Panel docente</p>
            <h1>Bienvenido, <?= htmlspecialchars($_SESSION['nombre'] . ' ' . $_SESSION['apellido'], ENT_QUOTES) ?></h1>
            <p>Institución Demo · Control de asistencia</p>
        </div>
        <div class="dashboard-period">
            <span><i class="fas fa-calendar-alt me-2" aria-hidden="true"></i>Período actual</span>
            <strong><?= htmlspecialchars(ACADEMIC_PERIOD, ENT_QUOTES) ?></strong>
            <time id="hora" aria-label="Hora local"></time>
        </div>
    </header>

    <section class="dashboard-quick-section" aria-labelledby="quickActionsTitle">
        <div class="dashboard-section-heading">
            <div>
                <h2 id="quickActionsTitle">Accesos rápidos</h2>
                <p>Herramientas frecuentes</p>
            </div>
        </div>
        <div class="dashboard-action-grid">
            <button type="button" class="dashboard-action" data-section="gestion">
                <span class="dashboard-action-icon"><i class="fas fa-qrcode" aria-hidden="true"></i></span>
                <span>Registrar asistencia</span>
                <i class="fas fa-arrow-right dashboard-action-arrow" aria-hidden="true"></i>
            </button>
            <button type="button" class="dashboard-action" data-section="estudiantes">
                <span class="dashboard-action-icon"><i class="fas fa-users" aria-hidden="true"></i></span>
                <span>Gestionar estudiantes</span>
                <i class="fas fa-arrow-right dashboard-action-arrow" aria-hidden="true"></i>
            </button>
            <button type="button" class="dashboard-action" data-section="notificaciones">
                <span class="dashboard-action-icon"><i class="fas fa-bell" aria-hidden="true"></i></span>
                <span>Notificar</span>
                <i class="fas fa-arrow-right dashboard-action-arrow" aria-hidden="true"></i>
            </button>
            <button type="button" class="dashboard-action" data-section="historial">
                <span class="dashboard-action-icon"><i class="fas fa-list-check" aria-hidden="true"></i></span>
                <span>Consultar asistencia</span>
                <i class="fas fa-arrow-right dashboard-action-arrow" aria-hidden="true"></i>
            </button>
        </div>
    </section>

    <section class="dashboard-metrics" aria-label="Resumen académico">
        <article class="dashboard-stat">
            <div class="dashboard-stat-heading">
                <span>Total estudiantes</span>
                <i class="fas fa-users" aria-hidden="true"></i>
            </div>
            <strong class="dashboard-stat-value"><?= $totalEstudiantes ?></strong>
            <p>En tus cursos</p>
        </article>

        <article class="dashboard-stat dashboard-stat-attendance">
            <div class="dashboard-stat-heading">
                <span>Asistencia promedio</span>
                <i class="fas fa-chart-line" aria-hidden="true"></i>
            </div>
            <strong class="dashboard-stat-value <?= $attendanceClass ?>-text"><?= number_format($asistencia_promedio, 2) ?>%</strong>
            <div class="dashboard-progress" role="progressbar" aria-label="Asistencia promedio" aria-valuenow="<?= min(100, max(0, $asistencia_promedio)) ?>" aria-valuemin="0" aria-valuemax="100">
                <span class="<?= $attendanceClass ?>" style="width: <?= min(100, max(0, $asistencia_promedio)) ?>%"></span>
            </div>
        </article>

        <article class="dashboard-stat">
            <div class="dashboard-stat-heading">
                <span>Clases dictadas</span>
                <i class="fas fa-chalkboard-teacher" aria-hidden="true"></i>
            </div>
            <strong class="dashboard-stat-value"><?= $totalClasesDictadas ?></strong>
            <p>Registros de asistencia</p>
        </article>

        <article class="dashboard-stat">
            <div class="dashboard-stat-heading">
                <span>Cursos a cargo</span>
                <i class="fas fa-book-open" aria-hidden="true"></i>
            </div>
            <strong class="dashboard-stat-value"><?= $totalCursosImpartidos ?></strong>
            <p>Período actual</p>
        </article>
    </section>

    <footer class="footer dashboard-footer">
        <div class="row align-items-center">
            <div class="col-md-6">
                <p class="mb-0">&copy; 2026 Institución Demo</p>
                <small class="text-muted">Loodle v2.0</small>
            </div>
            <div class="col-md-6 text-end">
    <div class="d-flex justify-content-end gap-3 flex-nowrap">
        <a href="#" class="text-muted text-nowrap">Ayuda</a>
        <a href="#" class="text-muted text-nowrap">Términos</a>
        <a href="#" class="text-muted text-nowrap">Contacto</a>
    </div>
</div>
        </div>
    </footer>

</main>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
<script>
    document.querySelectorAll('.dashboard-action[data-section]').forEach(action => {
        action.addEventListener('click', function () {
            const sectionLink = window.parent.document.querySelector(
                `.nav-link[data-section="${this.dataset.section}"]`
            );
            sectionLink?.click();
        });
    });

    const horaFormatter = new Intl.DateTimeFormat('es-PA', {
        timeZone: 'America/Panama',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
    });

    function obtenerHora() {
        document.getElementById('hora').textContent =
            'Hora local: ' + horaFormatter.format(new Date());
    }

    obtenerHora();
    setInterval(obtenerHora, 1_000);
</script>
</body>
</html>