<?php
// Devuelve la cantidad de notificaciones pendientes del estudiante en sesión.
// Lo consulta la campana de index.php cada cierto tiempo.
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../app/modules/notification/notificationRepository.php';

if (empty($_SESSION['loggedin']) || empty($_SESSION['cedula'])) {
    http_response_code(401);
    echo json_encode(['count' => 0]);
    exit;
}

$cedula = $_SESSION['cedula'];
session_write_close(); // no bloquear otras peticiones mientras se consulta

$count = 0;
try {
    $repo = new NotificationRepository();
    if ($repo->getTipoUsuario($cedula) === 2) {
        $correo = $repo->getCorreoByCedula($cedula);
        $count  = $correo ? (int) $repo->countNotificacionesEstudiante($correo) : 0;
    }
} catch (Throwable $e) {
    http_response_code(500);
}

echo json_encode(['count' => $count]);