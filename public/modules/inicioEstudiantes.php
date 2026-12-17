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

$self   = basename(__FILE__);
$repo   = new StudentsRepository();
$cedula = $_SESSION['cedula'];

$usuario = $repo->getNombreByEstudiante($cedula);
if ($usuario === null) {
    header("Location: /AsistenciaVirtual-UTP/View/login.php");
    exit();
}

$nombreCompleto      = htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellido'], ENT_QUOTES);
$totalCursos         = $repo->getTotalCursosByEstudiante($cedula);
$asistenciasPresente = $repo->getAsistenciasPresente($cedula);
$resumenCursos       = $repo->getResumenCursosByEstudiante($cedula);

// Calcular progreso general desde el array — sin doble ejecución de query
$totalAsistencias = 0;
$totalClases      = 0;
foreach ($resumenCursos as $fila) {
    $totalAsistencias += (int) $fila['asistencias'];
    $totalClases      += (int) $fila['total_clases'];
}
$progresoGeneral = $totalClases > 0 ? ($totalAsistencias / $totalClases) * 100 : 0;
$attendanceClass = $progresoGeneral > 80
    ? 'attendance-good'
    : ($progresoGeneral >= 50 ? 'attendance-average' : 'attendance-low');
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loodle | Monitoreo y Control de Asistencia</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="/../AsistenciaVirtual-UTP/public/assets/css/dashboard.css">
    <link rel="stylesheet" href="/AsistenciaVirtual-UTP/public/assets/css/module-layout.css?v=<?= filemtime(__DIR__ . '/../assets/css/module-layout.css') ?>">
</head>

<body>
    <main role="main" class="dashboard-page">

        <!-- Encabezado -->
        <header class="dashboard-header">
            <div class="dashboard-intro">
                <p class="dashboard-eyebrow">Panel estudiantil</p>
                <h1>Bienvenido, <?= $nombreCompleto ?></h1>
                <p>Institución Educativa Demo · Controla tu asistencia y progreso académico</p>
            </div>
            <div class="dashboard-period">
                <span><i class="fa-solid fa-calendar-days"></i> Período actual</span>
                <strong><?= htmlspecialchars(ACADEMIC_PERIOD, ENT_QUOTES) ?></strong>
                <time id="hora">Hora local: --:--:--</time>
            </div>
        </header>

        <!-- Accesos rápidos -->
        <section class="dashboard-quick-section">
            <div class="dashboard-section-heading">
                <h2>Accesos rápidos</h2>
                <p>Herramientas frecuentes</p>
            </div>
            <div class="dashboard-action-grid">
                <button type="button" class="dashboard-action" data-ir="Mis clases">
                    <span class="dashboard-action-icon"><i class="fa-solid fa-calendar-days"></i></span>
                    <span>Mis clases</span>
                    <i class="fa-solid fa-arrow-right dashboard-action-arrow"></i>
                </button>
                <button type="button" class="dashboard-action" data-ir="Mis notificaciones">
                    <span class="dashboard-action-icon"><i class="fa-solid fa-bell"></i></span>
                    <span>Mis notificaciones</span>
                    <i class="fa-solid fa-arrow-right dashboard-action-arrow"></i>
                </button>
                <button type="button" class="dashboard-action" data-ir="Mi perfil">
                    <span class="dashboard-action-icon"><i class="fa-solid fa-circle-user"></i></span>
                    <span>Mi perfil</span>
                    <i class="fa-solid fa-arrow-right dashboard-action-arrow"></i>
                </button>
                <button type="button" class="dashboard-action" data-ir="Mi rendimiento">
                    <span class="dashboard-action-icon"><i class="fa-solid fa-chart-line"></i></span>
                    <span>Mi rendimiento</span>
                    <i class="fa-solid fa-arrow-right dashboard-action-arrow"></i>
                </button>
            </div>
        </section>

        <!-- Tarjetas de estadísticas -->
        <section class="dashboard-metrics" aria-label="Resumen de asistencia">
            <article class="dashboard-stat">
                <div class="dashboard-stat-heading">
                    <span>Total de cursos</span>
                    <i class="fa-solid fa-book-open"></i>
                </div>
                <strong class="dashboard-stat-value"><?= (int) $totalCursos ?></strong>
                <p>Período actual</p>
            </article>

            <article class="dashboard-stat">
                <div class="dashboard-stat-heading">
                    <span>Asistencias registradas</span>
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <strong class="dashboard-stat-value"><?= (int) $asistenciasPresente ?></strong>
                <p>Clases en las que estuviste presente</p>
            </article>

            <article class="dashboard-stat">
                <div class="dashboard-stat-heading">
                    <span>Clases registradas</span>
                    <i class="fa-solid fa-chalkboard-user"></i>
                </div>
                <strong class="dashboard-stat-value"><?= (int) $totalClases ?></strong>
                <p>Registros de asistencia</p>
            </article>

            <article class="dashboard-stat">
                <div class="dashboard-stat-heading">
                    <span>Progreso general</span>
                    <i class="fa-solid fa-chart-line"></i>
                </div>
                <strong class="dashboard-stat-value <?= $attendanceClass ?>-text"><?= number_format($progresoGeneral, 2) ?>%</strong>
                <div class="dashboard-progress">
                    <span class="<?= $attendanceClass ?>" style="width: <?= number_format($progresoGeneral, 2, '.', '') ?>%"></span>
                </div>
            </article>
        </section>

        <!-- Pie -->
        <footer class="footer dashboard-footer">
            <div>
                <p>&copy; 2026 Institución Educativa Demo</p>
                <small class="text-muted">Loodle v2.0</small>
            </div>
            <a href="#" class="text-muted">Ayuda</a>
            <a href="#" class="text-muted">Términos</a>
            <a href="#" class="text-muted">Contacto</a>
        </footer>

    </main>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
    <script>
        const SELF = '<?= $self ?>';

        // ---------- Hora local ----------
        function obtenerHora() {
            document.getElementById('hora').textContent = 'Hora local: ' +
                new Date().toLocaleTimeString('es-PA', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        }
        setInterval(obtenerHora, 1000);
        obtenerHora();

        // ---------- Accesos rápidos ----------
        // Busca en el menú lateral el enlace con ese texto y lo activa (así se respeta la navegación que ya tienes).
        function irA(texto) {
            const buscado = texto.toLowerCase();
            for (const w of [window.parent, window]) {
                try {
                    const enlace = Array.from(w.document.querySelectorAll('a'))
                        .find(a => a.textContent.trim().toLowerCase().includes(buscado));
                    if (enlace) {
                        enlace.click();
                        return;
                    }
                } catch (e) {
                    /* otro origen: se ignora */
                }
            }
        }

        document.querySelectorAll('[data-ir]').forEach(b =>
            b.addEventListener('click', () => irA(b.dataset.ir)));
    </script>
</body>

</html>