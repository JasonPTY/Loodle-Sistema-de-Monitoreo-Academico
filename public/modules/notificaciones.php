<?php
session_start();
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../app/core/auth/auth.php';
if (!isset($_SESSION['cedula'])) {
    header("Location: /AsistenciaVirtual-UTP/View/login.php");
    exit();
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/modules/notification/notificationRepository.php';

$self   = basename(__FILE__);
$repo   = new NotificationRepository();
$cedula = $_SESSION['cedula'];

$idTipoUsuario    = $repo->getTipoUsuario($cedula);
$cedulaProfesor   = $idTipoUsuario === 3 ? $cedula : null;
$cedulaEstudiante = $idTipoUsuario === 2 ? $cedula : null;

// ── AJAX: enviar notificación manual ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_email') {
    Auth::verifyCsrf($_POST['csrf_token'] ?? null);

    if (empty($_POST['recipients'])) {
        echo 'error: Debe proporcionar al menos un destinatario.';
        exit;
    }

    $recipients = array_values(array_unique(array_filter(array_map('trim', explode(',', $_POST['recipients'])))));

    foreach ($recipients as $recipient) {
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            echo 'error: Uno de los destinatarios no es válido.';
            exit;
        }
    }

    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    if ($subject === '' || $message === '') {
        echo 'error: El asunto y el mensaje son obligatorios.';
        exit;
    }

    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        if ($_FILES['attachment']['size'] > 10 * 1024 * 1024) {
            echo 'error: El adjunto no puede superar los 10 MB.';
            exit;
        }
    }

    $mail = null;

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;

        $mail->setFrom(SMTP_USER, 'Sistema de Notificaciones');

        // Con varios destinatarios se usa copia oculta para que los estudiantes
        // no vean los correos de los demás.
        if (count($recipients) === 1) {
            $mail->addAddress($recipients[0]);
        } else {
            $mail->addAddress(SMTP_USER);
            foreach ($recipients as $recipient) {
                $mail->addBCC($recipient);
            }
        }

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $message;

        if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
            $mail->addAttachment($_FILES['attachment']['tmp_name'], $_FILES['attachment']['name']);
        }

        $mail->send();

        $tipo               = $_POST['type'] ?? 'Normal';
        $asunto             = $subject;
        $mensaje            = $message;
        $urgente            = isset($_POST['urgent']) ? 1 : 0;
        $fechaEnvio         = date('Y-m-d H:i:s');
        $correoDestinatario = implode(', ', $recipients);

        $idNotificacion = $repo->insertNotificacion(
            $tipo,
            $asunto,
            $mensaje,
            $urgente,
            $fechaEnvio,
            'enviado',
            $correoDestinatario,
            $cedulaProfesor
        );

        foreach ($recipients as $recipient) {
            $cedulaDest = $repo->getCedulaByCorreo($recipient);
            if ($cedulaDest) {
                $repo->insertNotificacionUsuario(
                    $idNotificacion,
                    $cedulaProfesor,
                    $cedulaDest,
                    date('Y-m-d H:i:s')
                );
            } else {
                error_log("No se encontró cédula para: $recipient");
            }
        }

        echo 'success';
    } catch (Exception $e) {
        error_log("Error PHPMailer: " . $e->getMessage());

        // Se deja constancia del envío fallido para que aparezca en el historial.
        try {
            $repo->insertNotificacion(
                $_POST['type'] ?? 'Normal',
                $subject,
                $message,
                isset($_POST['urgent']) ? 1 : 0,
                date('Y-m-d H:i:s'),
                'fallido',
                implode(', ', $recipients),
                $cedulaProfesor
            );
        } catch (\Throwable $logError) {
            error_log("No se pudo registrar la notificación fallida: " . $logError->getMessage());
        }

        echo 'error: ' . ($mail?->ErrorInfo ?: $e->getMessage());
    }
    exit;
}

// ── Datos para la vista ────────────────────────────────────────────────────────
$notifications = [];
$estudiantes   = [];

if ($idTipoUsuario === 2) {
    $correoEstudiante = $repo->getCorreoByCedula($cedula);
    $notifications    = $repo->getNotificacionesEstudiante($correoEstudiante);
} elseif ($idTipoUsuario === 3) {
    $notifications = $repo->getNotificacionesProfesor($cedulaProfesor);
    $estudiantes   = $repo->getEstudiantesByProfesor($cedulaProfesor);
}

$correoProfesorActual = $idTipoUsuario === 3 ? (string) $repo->getCorreoByCedula($cedulaProfesor) : '';

// Correo → nombre, para mostrar a los estudiantes por su nombre
$nombrePorCorreo = [];
foreach ($estudiantes as $est) {
    $nombrePorCorreo[strtolower($est['correo'])] = $est['nombre'];
}

$mesesCortos = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

function nmEsc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES);
}

function nmFechaCorta(string $fecha, array $meses): string
{
    $ts = strtotime($fecha);
    if (!$ts) {
        return '';
    }
    return date('j', $ts) . ' ' . $meses[(int) date('n', $ts) - 1] . '. ' . date('Y', $ts);
}

/**
 * Normaliza una fila de notificación para la vista.
 * Lee campos opcionales (origen, estado, motivo, indicador, curso, metodo_envio,
 * nombre_estudiante) si el repositorio los devuelve; si no, usa valores por defecto.
 */
function nmMeta(array $n, array $nombrePorCorreo): array
{
    // Origen: automática (la genera Loodle) o manual (la redacta un docente)
    $origenRaw = strtolower((string) ($n['origen'] ?? ''));
    if (str_contains($origenRaw, 'auto')) {
        $origen = 'automatica';
    } elseif (str_contains($origenRaw, 'manual')) {
        $origen = 'manual';
    } else {
        $origen = empty($n['cedula_profesor']) ? 'automatica' : 'manual';
    }

    // Estado del envío
    $estadoRaw = strtolower((string) ($n['estado'] ?? 'enviado'));
    if (str_contains($estadoRaw, 'pend')) {
        $estado = 'pendiente';
    } elseif (str_contains($estadoRaw, 'fall') || str_contains($estadoRaw, 'error')) {
        $estado = 'fallida';
    } else {
        $estado = 'enviada';
    }

    // Destinatarios
    $correos = array_values(array_filter(array_map('trim', explode(',', (string) ($n['correo_destinatario'] ?? '')))));
    $destinatarios = [];
    foreach ($correos as $correo) {
        $nombre = $nombrePorCorreo[strtolower($correo)] ?? '';
        if ($nombre === '' && count($correos) === 1 && !empty($n['nombre_estudiante'])) {
            $nombre = $n['nombre_estudiante'];
        }
        $destinatarios[] = ['nombre' => $nombre !== '' ? $nombre : $correo, 'correo' => $correo];
    }

    $nombres = array_column($destinatarios, 'nombre');
    if (count($nombres) === 0) {
        $resumen = 'Destinatario no especificado';
    } elseif (count($nombres) <= 2) {
        $resumen = implode(', ', $nombres);
    } else {
        $resumen = $nombres[0] . ', ' . $nombres[1] . ' y ' . (count($nombres) - 2) . ' más';
    }

    $cursoRaw = trim((string) ($n['curso'] ?? $n['id_curso'] ?? ''));
    $curso    = $cursoRaw !== '' ? 'Curso ' . $cursoRaw : '';

    $motivo = trim((string) ($n['motivo'] ?? ''));
    if ($motivo === '') {
        $motivo = $origen === 'automatica'
            ? 'Generada automáticamente por las reglas de asistencia.'
            : 'Comunicación personalizada del docente.';
    }

    return [
        'origen'        => $origen,
        'estado'        => $estado,
        'destinatarios' => $destinatarios,
        'resumen'       => $resumen,
        'curso'         => $curso,
        'motivo'        => $motivo,
        'indicador'     => trim((string) ($n['indicador'] ?? '')),
        'metodo'        => trim((string) ($n['metodo_envio'] ?? '')) ?: 'Correo electrónico',
    ];
}

$estadoLabels = ['enviada' => 'Enviada', 'pendiente' => 'Pendiente', 'fallida' => 'Fallida'];
$origenLabels = ['automatica' => 'Automática', 'manual' => 'Manual'];

// Métricas del encabezado
$metas = [];
$stats = ['total' => count($notifications), 'automatica' => 0, 'manual' => 0, 'fallida' => 0];
foreach ($notifications as $i => $n) {
    $metas[$i] = nmMeta($n, $nombrePorCorreo);
    $stats[$metas[$i]['origen']]++;
    if ($metas[$i]['estado'] === 'fallida') {
        $stats['fallida']++;
    }
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loodle | Monitoreo y Control de Asistencia</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/sweetalert2/11.7.32/sweetalert2.min.css" rel="stylesheet">
    <style>
        /* ── Evita el salto de layout al abrir/cerrar modales ──────────── */
        html {
            scrollbar-gutter: stable;
        }

        body.modal-open,
        body.swal2-shown {
            padding-right: 0 !important;
        }

        /* ── Encabezado y métricas ─────────────────────────────────────── */
        .main-content .page-subtitle {
            margin: 0 0 1rem;
            color: #64727d;
            font-size: .95rem;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .stat-card {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 1rem 1.15rem;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 4px 14px rgba(0, 0, 0, .08);
        }

        .stat-icon {
            display: grid;
            flex: 0 0 auto;
            place-items: center;
            width: 44px;
            height: 44px;
            border-radius: 12px;
            font-size: 1.1rem;
        }

        .stat-icon.stat-total {
            background: #e7f0ff;
            color: #0d6efd;
        }

        .stat-icon.stat-auto {
            background: #ede9fe;
            color: #6d4bd8;
        }

        .stat-icon.stat-manual {
            background: #e6f6ec;
            color: #1b7a3d;
        }

        .stat-icon.stat-fail {
            background: #fdecee;
            color: #dc3545;
        }

        .stat-value {
            color: #212529;
            font-size: 1.6rem;
            font-weight: 700;
            line-height: 1.1;
        }

        .stat-label {
            margin-top: 2px;
            color: #64727d;
            font-size: .85rem;
        }

        /* ── Panel de filtros (tarjeta blanca) ─────────────────────────── */
        .main-content .filters-card {
            background: #ffffff;
            border: none;
            border-radius: 14px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 14px rgba(0, 0, 0, .08);
        }

        .main-content .filters-card .form-label {
            margin-bottom: .5rem;
            color: #212529;
            font-weight: 700;
        }

        .main-content .filters-card .form-select,
        .main-content .filters-card .form-control {
            background-color: #ffffff;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: .65rem .85rem;
            color: #343a40;
            box-shadow: none;
        }

        .main-content .filters-card .form-select:focus,
        .main-content .filters-card .form-control:focus {
            border-color: #86b7fe;
            box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .15);
        }

        /* ── Encabezado de la tarjeta del historial ────────────────────── */
        .history-title small {
            display: block;
            margin-top: 2px;
            color: #7a8791;
            font-size: .82rem;
            font-weight: 400;
        }

        .notification-actions-bar {
            display: flex;
            gap: 8px;
        }

        /* ── Tarjetas de notificación ──────────────────────────────────── */
        .notification-item {
            margin-bottom: 12px;
            border-radius: 14px;
            background-color: #fff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .06);
            transition: box-shadow .2s ease;
        }

        .notification-item:hover {
            box-shadow: 0 4px 14px rgba(0, 0, 0, .1);
        }

        .notification-item.urgent {
            border-left: 4px solid #dc3545;
        }

        .notification-item[hidden] {
            display: none !important;
        }

        .notification-summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 16px 18px;
        }

        .notification-summary-copy {
            min-width: 0;
        }

        .notification-title-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px 10px;
        }

        .notification-summary h5 {
            margin: 0;
            color: #263238;
            font-size: 1rem;
            font-weight: 650;
            overflow-wrap: anywhere;
        }

        .notification-recipient {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin: 5px 0 0;
            color: #64727d;
            font-size: .88rem;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        .notification-recipient i {
            margin-top: 3px;
            color: #3498db;
        }

        .notification-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px 12px;
            margin-top: 8px;
        }

        .notification-date {
            color: #7a8791;
            font-size: .82rem;
        }

        .notification-reason {
            margin: 6px 0 0;
            color: #4b5963;
            font-size: .88rem;
            overflow-wrap: anywhere;
        }

        .nm-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: .75rem;
            font-weight: 700;
            white-space: nowrap;
        }

        .nm-pill.status-enviada {
            background: #e6f6ec;
            color: #1b7a3d;
        }

        .nm-pill.status-pendiente {
            background: #fff4d6;
            color: #8a6100;
        }

        .nm-pill.status-fallida {
            background: #fdecee;
            color: #b02a37;
        }

        .nm-pill.origin-automatica {
            background: #ede9fe;
            color: #5b3fc4;
        }

        .nm-pill.origin-manual {
            background: #eaf1f5;
            color: #35505f;
        }

        .notification-toggle {
            display: inline-flex;
            flex: 0 0 auto;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border: 1px solid #d7e2e8;
            border-radius: 8px;
            background: #f5f9fb;
            color: #286d84;
            font-size: .88rem;
            font-weight: 600;
            cursor: pointer;
        }

        .notification-toggle:hover {
            background: #eaf3f7;
        }

        .notification-toggle i {
            transition: transform .18s ease;
        }

        .notification-toggle[aria-expanded="true"] i {
            transform: rotate(180deg);
        }

        .notification-details {
            padding: 0 18px 18px;
            border-top: 1px solid #e8edf0;
        }

        .notification-details[hidden] {
            display: none !important;
        }

        .notification-facts {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px 24px;
            margin: 16px 0;
        }

        .notification-facts>div {
            min-width: 0;
        }

        .notification-facts .fact-full {
            grid-column: 1 / -1;
        }

        .notification-facts dt {
            margin-bottom: 3px;
            color: #7a8791;
            font-size: .75rem;
            font-weight: 700;
            letter-spacing: .03em;
            text-transform: uppercase;
        }

        .notification-facts dd {
            margin: 0;
            color: #263238;
            font-size: .92rem;
            overflow-wrap: anywhere;
        }

        .notification-facts dd small {
            color: #7a8791;
        }

        .notification-facts .fact-line {
            display: block;
        }

        .notification-message-box {
            padding: 14px 16px;
            border: 1px solid #e6ebf0;
            border-radius: 12px;
            background: #f8fafc;
        }

        .notification-message-box strong {
            display: block;
            margin-bottom: 6px;
            color: #7a8791;
            font-size: .75rem;
            letter-spacing: .03em;
            text-transform: uppercase;
        }

        .notification-message-box p {
            margin: 0;
            color: #263238;
            overflow-wrap: anywhere;
        }

        .notification-empty {
            margin: 0;
            padding: 1.5rem 0;
            color: #7a8791;
            text-align: center;
        }

        .timeline {
            padding: 12px 16px;
        }

        /* ── Modal "Nueva notificación manual" ─────────────────────────── */
        @media (min-width: 992px) {
            #emailModal .modal-dialog {
                --bs-modal-width: 980px;
            }
        }

        #emailModal .modal-content {
            border: none;
            border-radius: 18px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, .25);
            overflow: hidden;
        }

        #emailModal .modal-header {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 1rem 1.5rem;
            border-bottom: none;
            background: linear-gradient(135deg, #243447 0%, #2f5f8f 100%);
            color: #fff;
        }

        #emailModal .nm-header-icon {
            display: grid;
            flex: 0 0 auto;
            place-items: center;
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: rgba(255, 255, 255, .18);
            font-size: 1.1rem;
        }

        #emailModal .nm-header-text {
            flex: 1 1 auto;
            min-width: 0;
        }

        #emailModal .modal-title {
            margin: 0;
            color: #fff;
            font-size: 1.15rem;
            font-weight: 700;
        }

        #emailModal .nm-subtitle {
            margin: 2px 0 0;
            font-size: .85rem;
            opacity: .85;
        }

        #emailModal .modal-header .btn-close {
            flex: 0 0 auto;
            margin: 0;
            opacity: .85;
        }

        #emailModal .modal-header .btn-close:hover {
            opacity: 1;
        }

        #emailModal .modal-body {
            padding: 1.1rem 1.5rem;
            background: #f6f8fb;
        }

        #emailModal #emailForm {
            display: grid;
            grid-template-columns: minmax(0, 5fr) minmax(0, 6fr);
            gap: 1rem;
            align-items: stretch;
        }

        #emailModal .nm-panel {
            display: flex;
            flex-direction: column;
            gap: .9rem;
            padding: 1.1rem;
            border: 1px solid #e6ebf0;
            border-radius: 14px;
            background: #fff;
        }

        #emailModal .nm-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .9rem;
        }

        #emailModal .nm-field {
            min-width: 0;
        }

        #emailModal .nm-grow {
            display: flex;
            flex: 1 1 auto;
            flex-direction: column;
        }

        #emailModal .nm-grow textarea {
            flex: 1 1 auto;
            min-height: 170px;
            resize: none;
        }

        #emailModal .form-label {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: .35rem;
            color: #263238;
            font-size: .9rem;
            font-weight: 600;
        }

        #emailModal .form-label i {
            width: 16px;
            color: #2f5f8f;
            text-align: center;
        }

        #emailModal .nm-muted {
            color: #7a8791;
            font-weight: 400;
        }

        #emailModal .nm-link {
            margin-left: auto;
            padding: 0;
            border: 0;
            background: transparent;
            color: #0d6efd;
            font-size: .82rem;
            font-weight: 600;
            cursor: pointer;
        }

        #emailModal .nm-link:hover {
            text-decoration: underline;
        }

        #emailModal .form-select,
        #emailModal .form-control {
            border: 1px solid #dde3e9;
            border-radius: 10px;
            background-color: #fbfcfd;
            padding: .6rem .85rem;
            box-shadow: none;
            transition: border-color .2s ease, box-shadow .2s ease, background-color .2s ease;
        }

        #emailModal .form-select:focus,
        #emailModal .form-control:focus {
            border-color: #86b7fe;
            background-color: #fff;
            box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .15);
        }

        /* Destinatarios (varios, como etiquetas) */
        #emailModal .nm-chipbox {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            padding: .4rem .5rem;
            border: 1px solid #dde3e9;
            border-radius: 10px;
            background: #fbfcfd;
            cursor: text;
            transition: border-color .2s ease, box-shadow .2s ease, background-color .2s ease;
        }

        #emailModal .nm-chipbox:focus-within {
            border-color: #86b7fe;
            background: #fff;
            box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .15);
        }

        #emailModal .nm-chipbox.is-invalid {
            border-color: #dc3545;
        }

        #emailModal .nm-chip {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            max-width: 100%;
            padding: 3px 4px 3px 10px;
            border-radius: 999px;
            background: #e7f0ff;
            color: #1d4f91;
            font-size: .82rem;
            font-weight: 600;
        }

        #emailModal .nm-chip span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        #emailModal .nm-chip button {
            padding: 0 6px;
            border: 0;
            background: transparent;
            color: inherit;
            font-size: 1rem;
            line-height: 1.2;
            cursor: pointer;
        }

        #emailModal .nm-chipbox input {
            flex: 1 1 150px;
            min-width: 120px;
            padding: .25rem .35rem;
            border: 0;
            outline: 0;
            background: transparent;
            font-size: .95rem;
        }

        #emailModal .nm-hint {
            display: block;
            margin-top: .25rem;
            color: #7a8791;
            font-size: .78rem;
        }

        #emailModal .nm-urgent {
            padding: .75rem 1rem;
            border: 1px dashed #f1b0b7;
            border-radius: 12px;
            background: #fff5f6;
        }

        #emailModal .nm-urgent .form-check {
            margin: 0;
            min-height: 0;
            color: #842029;
            font-weight: 600;
        }

        #emailModal .nm-urgent .form-check-input {
            cursor: pointer;
        }

        #emailModal .nm-urgent .form-check-input:checked {
            border-color: #dc3545;
            background-color: #dc3545;
        }

        #emailModal .nm-urgent .form-check-input:focus {
            border-color: #dc3545;
            box-shadow: 0 0 0 .2rem rgba(220, 53, 69, .2);
        }

        #emailModal .nm-urgent .nm-hint {
            padding-left: 2.5em;
        }

        #emailModal .modal-footer {
            gap: .5rem;
            padding: .85rem 1.5rem;
            border-top: 1px solid #e9ecef;
            background: #fff;
        }

        #emailModal .modal-footer .btn {
            margin: 0;
            padding: .5rem 1.3rem;
        }

        /* ── Modal de carga ────────────────────────────────────────────── */
        #loadingModal .modal-dialog {
            max-width: 340px;
        }

        #loadingModal .modal-content {
            border: none;
            border-radius: 18px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, .3);
        }

        #loadingModal .modal-body {
            padding: 2rem 1.5rem 1.75rem;
        }

        #loadingModal .nm-loader {
            position: relative;
            display: grid;
            place-items: center;
            width: 72px;
            height: 72px;
            margin: 0 auto 1.1rem;
        }

        #loadingModal .nm-loader .spinner-border {
            position: absolute;
            inset: 0;
            width: 72px;
            height: 72px;
            border-width: 4px;
        }

        #loadingModal .nm-loader i {
            color: #0d6efd;
            font-size: 1.5rem;
            animation: nm-fly 1.4s ease-in-out infinite;
        }

        #loadingModal .nm-loading-title {
            margin: 0;
            color: #263238;
            font-size: 1.1rem;
            font-weight: 700;
        }

        #loadingModal .nm-loading-sub {
            margin: .35rem 0 0;
            color: #7a8791;
            font-size: .88rem;
        }

        #loadingModal .nm-loading-bar {
            height: 4px;
            margin-top: 1.25rem;
            border-radius: 999px;
            background: #e9eef3;
            overflow: hidden;
        }

        #loadingModal .nm-loading-bar span {
            display: block;
            width: 40%;
            height: 100%;
            border-radius: inherit;
            background: #0d6efd;
            animation: nm-slide 1.2s ease-in-out infinite;
        }

        @keyframes nm-fly {

            0%,
            100% {
                transform: translate(0, 0);
            }

            50% {
                transform: translate(3px, -3px);
            }
        }

        @keyframes nm-slide {
            0% {
                transform: translateX(-100%);
            }

            100% {
                transform: translateX(250%);
            }
        }

        @media (prefers-reduced-motion: reduce) {

            #loadingModal .nm-loader i,
            #loadingModal .nm-loading-bar span {
                animation: none;
            }
        }

        /* ── Alertas (SweetAlert2: éxito / error) ──────────────────────── */
        .swal2-popup {
            padding: 2rem 1.5rem 1.5rem;
            border-radius: 18px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, .3);
            font-family: inherit;
        }

        .swal2-title {
            color: #212529;
            font-size: 1.4rem;
            font-weight: 700;
        }

        .swal2-html-container {
            color: #64727d;
            font-size: 1rem;
        }

        .swal2-styled.swal2-confirm {
            padding: .6rem 1.8rem;
            border-radius: 10px;
            background-color: #0d6efd;
            font-weight: 600;
            box-shadow: none;
        }

        .swal2-styled.swal2-confirm:focus {
            box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .25);
        }

        /* ── Responsive ────────────────────────────────────────────────── */
        @media (max-width: 991.98px) {
            #emailModal #emailForm {
                grid-template-columns: 1fr;
            }

            #emailModal .nm-grow textarea {
                min-height: 150px;
                resize: vertical;
            }
        }

        @media (max-width: 767.98px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 575.98px) {
            .stat-card {
                padding: .85rem;
                gap: 10px;
            }

            .stat-icon {
                width: 38px;
                height: 38px;
            }

            .stat-value {
                font-size: 1.35rem;
            }

            .notification-actions-bar {
                width: 100%;
            }

            .notification-actions-bar .btn {
                flex: 1 1 0;
                padding-left: .5rem;
                padding-right: .5rem;
            }

            .notification-summary {
                flex-direction: column;
                align-items: stretch;
                padding: 14px;
            }

            .notification-toggle {
                justify-content: center;
                padding: 8px 10px;
            }

            .notification-details {
                padding: 0 14px 14px;
            }

            .notification-facts {
                grid-template-columns: 1fr;
            }

            .timeline {
                padding: 8px 0;
            }

            #emailModal .modal-header {
                padding: .9rem 1.1rem;
            }

            #emailModal .nm-subtitle {
                display: none;
            }

            #emailModal .modal-body {
                padding: .9rem;
            }

            #emailModal .nm-panel {
                padding: 1rem;
            }

            #emailModal .modal-footer {
                flex-wrap: nowrap;
                padding: .8rem 1rem;
            }

            #emailModal .modal-footer .btn {
                flex: 1 1 0;
            }
        }
    </style>
    <link rel="stylesheet" href="/AsistenciaVirtual-UTP/public/assets/css/module-layout.css?v=<?= filemtime(__DIR__ . '/../assets/css/module-layout.css') ?>">
</head>

<body>
    <main class="main-content">
        <div class="container-fluid">
            <?php if ($idTipoUsuario === 3): ?>
                <!-- Métricas -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon stat-total"><i class="fas fa-paper-plane"></i></div>
                        <div>
                            <div class="stat-value"><?= (int) $stats['total'] ?></div>
                            <div class="stat-label">Total enviadas</div>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon stat-auto"><i class="fas fa-robot"></i></div>
                        <div>
                            <div class="stat-value"><?= (int) $stats['automatica'] ?></div>
                            <div class="stat-label">Automáticas</div>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon stat-manual"><i class="fas fa-pen"></i></div>
                        <div>
                            <div class="stat-value"><?= (int) $stats['manual'] ?></div>
                            <div class="stat-label">Manuales</div>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon stat-fail"><i class="fas fa-triangle-exclamation"></i></div>
                        <div>
                            <div class="stat-value"><?= (int) $stats['fallida'] ?></div>
                            <div class="stat-label">Fallidas</div>
                        </div>
                    </div>
                </div>

                <!-- Filtros -->
                <div class="filters-card">
                    <div class="row g-3 align-items-end">
                        <div class="col-6 col-lg-2">
                            <label class="form-label" for="notificationType">Tipo de notificación</label>
                            <select class="form-select" id="notificationType">
                                <option value="all">Todas</option>
                                <option value="automatica">Automáticas</option>
                                <option value="manual">Manuales</option>
                            </select>
                        </div>
                        <div class="col-6 col-lg-2">
                            <label class="form-label" for="notificationStatus">Estado</label>
                            <select class="form-select" id="notificationStatus">
                                <option value="all">Todos</option>
                                <option value="enviada">Enviada</option>
                                <option value="pendiente">Pendiente</option>
                                <option value="fallida">Fallida</option>
                            </select>
                        </div>
                        <div class="col-12 col-lg-3">
                            <label class="form-label" for="notificationSearch">Buscar</label>
                            <input type="search" class="form-control" id="notificationSearch" placeholder="Estudiante, asunto o mensaje" autocomplete="off">
                        </div>
                        <div class="col-6 col-lg-2">
                            <label class="form-label" for="dateFrom">Desde</label>
                            <input type="date" class="form-control" id="dateFrom">
                        </div>
                        <div class="col-6 col-lg-2">
                            <label class="form-label" for="dateTo">Hasta</label>
                            <input type="date" class="form-control" id="dateTo">
                        </div>
                        <div class="col-12 col-lg-1">
                            <button type="button" class="btn btn-outline-secondary w-100" id="clearFilters" title="Limpiar filtros" aria-label="Limpiar filtros">
                                <i class="fas fa-rotate-left"></i><span class="d-lg-none ms-2">Limpiar</span>
                            </button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Card principal -->
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="card-title mb-0 history-title">
                        <?= $idTipoUsuario === 2 ? 'Notificaciones recibidas' : 'Historial de notificaciones' ?>
                        <small id="recordCount"><?= (int) $stats['total'] ?> <?= $stats['total'] === 1 ? 'registro' : 'registros' ?></small>
                    </h5>
                    <?php if ($idTipoUsuario === 3): ?>
                        <div class="notification-actions-bar">
                            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#emailModal">
                                <i class="fas fa-plus me-2"></i>Nueva notificación manual
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Modal notificación manual (solo profesor) -->
                <?php if ($idTipoUsuario === 3): ?>
                    <div class="modal fade" id="emailModal" tabindex="-1" aria-labelledby="emailModalTitle" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <div class="nm-header-icon" aria-hidden="true"><i class="fas fa-pen"></i></div>
                                    <div class="nm-header-text">
                                        <h5 class="modal-title" id="emailModalTitle">Nueva notificación manual</h5>
                                        <p class="nm-subtitle">Comunicación personalizada para tus estudiantes</p>
                                    </div>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                </div>
                                <div class="modal-body">
                                    <div id="emailForm">
                                        <input type="hidden" name="action" value="send_email">

                                        <!-- Columna izquierda: destinatarios y datos -->
                                        <div class="nm-panel">
                                            <div class="nm-field">
                                                <label class="form-label" for="recipientInput">
                                                    <i class="fas fa-at"></i>Para
                                                    <?php if (!empty($estudiantes)): ?>
                                                        <button type="button" class="nm-link" id="addAllStudents">Agregar todos</button>
                                                    <?php endif; ?>
                                                </label>
                                                <div class="nm-chipbox" id="recipientBox">
                                                    <input type="text" id="recipientInput" list="studentsList" inputmode="email"
                                                        placeholder="Elige estudiantes o escribe un correo" autocomplete="off">
                                                </div>
                                                <datalist id="studentsList">
                                                    <?php foreach ($estudiantes as $est): ?>
                                                        <option value="<?= nmEsc($est['correo']) ?>"
                                                            label="<?= nmEsc($est['nombre']) ?>"
                                                            data-nombre="<?= nmEsc($est['nombre']) ?>"
                                                            data-porcentaje="<?= nmEsc($est['porcentaje_asistencia']) ?>"></option>
                                                    <?php endforeach; ?>
                                                </datalist>
                                            </div>

                                            <div class="nm-field">
                                                <label class="form-label" for="emailSubject"><i class="fas fa-tag"></i>Asunto <small class="nm-muted">(se genera solo si lo dejas vacío)</small></label>
                                                <input type="text" class="form-control" id="emailSubject" placeholder="Asunto del mensaje">
                                            </div>

                                            <div class="nm-row">
                                                <div class="nm-field">
                                                    <label class="form-label" for="emailTemplate"><i class="fas fa-file-alt"></i>Plantilla <small class="nm-muted">(opcional)</small></label>
                                                    <select class="form-select" id="emailTemplate" onchange="applyTemplate()">
                                                        <option value="">Ninguna</option>
                                                        <option value="attendance">Asistencia</option>
                                                        <option value="warning">Advertencia</option>
                                                        <option value="urgent">Urgente</option>
                                                        <option value="good">Bien hecho</option>
                                                    </select>
                                                </div>
                                                <div class="nm-field">
                                                    <label class="form-label" for="emailType"><i class="fas fa-flag"></i>Prioridad</label>
                                                    <select class="form-select" id="emailType">
                                                        <option value="Normal">Normal</option>
                                                        <option value="Warning">Advertencia</option>
                                                        <option value="Urgent">Urgente</option>
                                                    </select>
                                                </div>
                                            </div>

                                            <div class="nm-field">
                                                <label class="form-label" for="emailAttachment"><i class="fas fa-paperclip"></i>Adjuntar archivo <small class="nm-muted">(opcional, máx. 10 MB)</small></label>
                                                <input type="file" class="form-control" id="emailAttachment">
                                            </div>
                                        </div>

                                        <!-- Columna derecha: mensaje -->
                                        <div class="nm-panel">
                                            <div class="nm-field nm-grow">
                                                <label class="form-label" for="emailMessage"><i class="fas fa-edit"></i>Mensaje</label>
                                                <textarea class="form-control" id="emailMessage" rows="6" placeholder="Escribe tu mensaje..."></textarea>
                                            </div>

                                            <div class="nm-urgent">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" role="switch" id="emailUrgent">
                                                    <label class="form-check-label" for="emailUrgent">Marcar como urgente</label>
                                                </div>
                                                <span class="nm-hint">Se resaltará en rojo en el historial.</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                                    <button type="button" class="btn btn-primary" id="sendNotification">
                                        <i class="fas fa-paper-plane me-2"></i>Enviar
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Historial -->
                <div class="card-body">
                    <div class="timeline">
                        <?php if (empty($notifications)): ?>
                            <p>No tienes notificaciones.</p>
                        <?php else: ?>
                            <?php foreach ($notifications as $index => $notif): ?>
                                <?php
                                $m        = $metas[$index];
                                $ts       = strtotime($notif['fecha_envio']);
                                $fechaIso = $ts ? date('Y-m-d', $ts) : '';
                                $busqueda = implode(' ', [
                                    $notif['asunto'],
                                    $notif['mensaje'],
                                    $m['motivo'],
                                    $m['curso'],
                                    implode(' ', array_column($m['destinatarios'], 'nombre')),
                                    implode(' ', array_column($m['destinatarios'], 'correo')),
                                ]);
                                $esAuto = $m['origen'] === 'automatica';

                                if ($esAuto) {
                                    $autorLabel = 'Generada por';
                                    $autorValor = 'Loodle (reglas automáticas)';
                                } else {
                                    $autorLabel = 'Redactada por';
                                    if ($idTipoUsuario === 3) {
                                        $autorValor = $correoProfesorActual;
                                    } else {
                                        $autorValor = !empty($notif['cedula_profesor'])
                                            ? (string) $repo->getCorreoByCedula($notif['cedula_profesor'])
                                            : '';
                                    }
                                }
                                ?>
                                <div class="notification-item <?= $notif['es_urgente'] ? 'urgent' : '' ?>"
                                    data-origen="<?= nmEsc($m['origen']) ?>"
                                    data-estado="<?= nmEsc($m['estado']) ?>"
                                    data-fecha="<?= nmEsc($fechaIso) ?>"
                                    data-search="<?= nmEsc($busqueda) ?>">
                                    <div class="notification-summary">
                                        <div class="notification-summary-copy">
                                            <div class="notification-title-row">
                                                <h5><?= nmEsc($notif['asunto']) ?></h5>
                                                <span class="nm-pill status-<?= nmEsc($m['estado']) ?>"><?= nmEsc($estadoLabels[$m['estado']]) ?></span>
                                            </div>
                                            <p class="notification-recipient">
                                                <i class="fas fa-user" aria-hidden="true"></i>
                                                <span><?= nmEsc($m['resumen']) ?><?= $m['curso'] !== '' ? ' · ' . nmEsc($m['curso']) : '' ?></span>
                                            </p>
                                            <div class="notification-meta">
                                                <span class="nm-pill origin-<?= nmEsc($m['origen']) ?>">
                                                    <i class="fas <?= $esAuto ? 'fa-robot' : 'fa-pen' ?>" aria-hidden="true"></i><?= nmEsc($origenLabels[$m['origen']]) ?>
                                                </span>
                                                <span class="notification-date"><?= nmEsc(nmFechaCorta($notif['fecha_envio'], $mesesCortos)) ?></span>
                                            </div>
                                            <p class="notification-reason"><strong>Motivo:</strong> <?= nmEsc($m['motivo']) ?></p>
                                        </div>
                                        <button type="button"
                                            class="notification-toggle"
                                            aria-expanded="false"
                                            aria-controls="notification-details-<?= (int) $index ?>">
                                            <span>Ver notificación</span>
                                            <i class="fas fa-chevron-down" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <div class="notification-details" id="notification-details-<?= (int) $index ?>" hidden>
                                        <dl class="notification-facts">
                                            <div>
                                                <dt>Destinatario<?= count($m['destinatarios']) > 1 ? 's' : '' ?></dt>
                                                <dd>
                                                    <?php foreach ($m['destinatarios'] as $d): ?>
                                                        <span class="fact-line">
                                                            <?= nmEsc($d['nombre']) ?>
                                                            <?php if ($d['nombre'] !== $d['correo']): ?>
                                                                <small>&lt;<?= nmEsc($d['correo']) ?>&gt;</small>
                                                            <?php endif; ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Fecha de envío</dt>
                                                <dd><?= $ts ? date('d/m/Y H:i', $ts) : '' ?></dd>
                                            </div>
                                            <div>
                                                <dt>Origen</dt>
                                                <dd><span class="nm-pill origin-<?= nmEsc($m['origen']) ?>"><?= nmEsc($origenLabels[$m['origen']]) ?></span></dd>
                                            </div>
                                            <div>
                                                <dt><?= nmEsc($autorLabel) ?></dt>
                                                <dd><?= nmEsc($autorValor !== '' ? $autorValor : '—') ?></dd>
                                            </div>
                                            <div>
                                                <dt>Método de envío</dt>
                                                <dd><?= nmEsc($m['metodo']) ?></dd>
                                            </div>
                                            <div>
                                                <dt>Estado</dt>
                                                <dd><span class="nm-pill status-<?= nmEsc($m['estado']) ?>"><?= nmEsc($estadoLabels[$m['estado']]) ?></span></dd>
                                            </div>
                                            <div>
                                                <dt>Prioridad</dt>
                                                <dd><span class="badge bg-<?= $notif['es_urgente'] ? 'danger' : 'primary' ?>"><?= nmEsc($notif['tipo']) ?></span></dd>
                                            </div>
                                            <?php if ($m['curso'] !== ''): ?>
                                                <div>
                                                    <dt>Curso relacionado</dt>
                                                    <dd><?= nmEsc($m['curso']) ?></dd>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($m['indicador'] !== ''): ?>
                                                <div class="fact-full">
                                                    <dt>Indicador que activó la regla</dt>
                                                    <dd><?= nmEsc($m['indicador']) ?></dd>
                                                </div>
                                            <?php endif; ?>
                                            <div class="fact-full">
                                                <dt>Motivo</dt>
                                                <dd><?= nmEsc($m['motivo']) ?></dd>
                                            </div>
                                        </dl>
                                        <div class="notification-message-box">
                                            <strong>Contenido del correo</strong>
                                            <p><?= nl2br(nmEsc($notif['mensaje'])) ?></p>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <p class="notification-empty" id="noResults" hidden>Ninguna notificación coincide con los filtros.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <!-- Modal de carga -->
    <div id="loadingModal" class="modal fade" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content text-center">
                <div class="modal-body">
                    <div class="nm-loader">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Cargando...</span>
                        </div>
                        <i class="fas fa-paper-plane" aria-hidden="true"></i>
                    </div>
                    <p class="nm-loading-title">Enviando notificación...</p>
                    <p class="nm-loading-sub">Esto puede tardar unos segundos</p>
                    <div class="nm-loading-bar" aria-hidden="true"><span></span></div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/sweetalert2/11.7.32/sweetalert2.min.js"></script>
    <script>
        const SELF = '<?= $self ?>';
        const CSRF_TOKEN = '<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES) ?>';

        // ── Ver / ocultar notificación ────────────────────────────────────────
        document.querySelectorAll('.notification-toggle').forEach(button => {
            button.addEventListener('click', function() {
                const details = document.getElementById(this.getAttribute('aria-controls'));
                if (!details) return;

                const expanded = this.getAttribute('aria-expanded') === 'true';
                details.hidden = expanded;
                this.setAttribute('aria-expanded', String(!expanded));
                this.querySelector('span').textContent = expanded ? 'Ver notificación' : 'Ocultar';
            });
        });

        // ── Filtros automáticos del historial ─────────────────────────────────
        (function() {
            const items = Array.from(document.querySelectorAll('.notification-item'));
            const typeSel = document.getElementById('notificationType');
            if (!typeSel || !items.length) return;

            const statusSel = document.getElementById('notificationStatus');
            const searchIn = document.getElementById('notificationSearch');
            const fromIn = document.getElementById('dateFrom');
            const toIn = document.getElementById('dateTo');
            const clearBtn = document.getElementById('clearFilters');
            const noResults = document.getElementById('noResults');
            const counter = document.getElementById('recordCount');

            function applyFilters() {
                const type = typeSel.value;
                const status = statusSel.value;
                const query = searchIn.value.trim().toLowerCase();
                const from = fromIn.value;
                const to = toIn.value;
                let visible = 0;

                items.forEach(item => {
                    let ok = true;
                    if (type !== 'all') ok = item.dataset.origen === type;
                    if (ok && status !== 'all') ok = item.dataset.estado === status;
                    if (ok && query) ok = item.dataset.search.toLowerCase().includes(query);
                    if (ok && from) ok = item.dataset.fecha >= from;
                    if (ok && to) ok = item.dataset.fecha <= to;

                    item.hidden = !ok;
                    if (ok) visible++;
                });

                noResults.hidden = visible !== 0;
                counter.textContent = visible + (visible === 1 ? ' registro' : ' registros');
            }

            [typeSel, statusSel, fromIn, toIn].forEach(el => el.addEventListener('change', applyFilters));
            searchIn.addEventListener('input', applyFilters);
            clearBtn.addEventListener('click', () => {
                typeSel.value = 'all';
                statusSel.value = 'all';
                searchIn.value = '';
                fromIn.value = '';
                toIn.value = '';
                applyFilters();
            });
        })();

        // ── Nueva notificación manual ─────────────────────────────────────────
        const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        const recipientsSelected = [];
        const recipientBox = document.getElementById('recipientBox');
        const recipientInput = document.getElementById('recipientInput');

        const templateSubjects = {
            attendance: 'Seguimiento de asistencia',
            warning: 'Advertencia académica',
            urgent: 'Notificación urgente',
            good: 'Reconocimiento por buen desempeño',
        };
        let subjectTouched = false;
        let lastTemplateText = null;

        function findStudent(email) {
            const needle = email.trim().toLowerCase();
            if (!needle) return null;
            for (const option of document.querySelectorAll('#studentsList option')) {
                if (option.value.toLowerCase() === needle) return option;
            }
            return null;
        }

        function renderRecipients() {
            recipientBox.querySelectorAll('.nm-chip').forEach(chip => chip.remove());

            recipientsSelected.forEach(email => {
                const student = findStudent(email);
                const chip = document.createElement('span');
                chip.className = 'nm-chip';
                chip.title = email;

                const label = document.createElement('span');
                label.textContent = student ? student.dataset.nombre : email;

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.setAttribute('aria-label', 'Quitar ' + email);
                remove.innerHTML = '&times;';
                remove.addEventListener('click', () => removeRecipient(email));

                chip.append(label, remove);
                recipientBox.insertBefore(chip, recipientInput);
            });

            recipientInput.placeholder = recipientsSelected.length ? '' : 'Elige estudiantes o escribe un correo';
            refreshTemplateIfUntouched();
        }

        function addRecipient(raw) {
            const email = raw.trim();
            if (!email) return true;
            if (!EMAIL_RE.test(email)) return false;
            if (!recipientsSelected.some(e => e.toLowerCase() === email.toLowerCase())) {
                recipientsSelected.push(email);
            }
            renderRecipients();
            return true;
        }

        function removeRecipient(email) {
            const idx = recipientsSelected.findIndex(e => e.toLowerCase() === email.toLowerCase());
            if (idx > -1) recipientsSelected.splice(idx, 1);
            renderRecipients();
        }

        function commitPendingRecipient() {
            const pending = recipientInput.value.trim();
            if (!pending) return true;
            const ok = addRecipient(pending);
            if (ok) {
                recipientInput.value = '';
                recipientBox.classList.remove('is-invalid');
            } else {
                recipientBox.classList.add('is-invalid');
            }
            return ok;
        }

        recipientBox?.addEventListener('click', () => recipientInput.focus());

        recipientInput?.addEventListener('input', function() {
            recipientBox.classList.remove('is-invalid');
            const value = this.value;

            // Elegir de la lista o pegar varios correos separados por coma, punto y coma o espacio
            if (/[,;\s]/.test(value)) {
                const parts = value.split(/[,;\s]+/);
                const last = parts.pop();
                parts.forEach(part => addRecipient(part));
                this.value = last;
                return;
            }
            if (findStudent(value)) {
                addRecipient(value);
                this.value = '';
            }
        });

        recipientInput?.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                commitPendingRecipient();
            } else if (e.key === 'Backspace' && this.value === '' && recipientsSelected.length) {
                removeRecipient(recipientsSelected[recipientsSelected.length - 1]);
            }
        });

        recipientInput?.addEventListener('blur', commitPendingRecipient);

        document.getElementById('addAllStudents')?.addEventListener('click', function() {
            document.querySelectorAll('#studentsList option').forEach(option => {
                if (!recipientsSelected.some(e => e.toLowerCase() === option.value.toLowerCase())) {
                    recipientsSelected.push(option.value);
                }
            });
            renderRecipients();
        });

        document.getElementById('emailSubject')?.addEventListener('input', function() {
            subjectTouched = this.value.trim() !== '';
        });

        function applyTemplate() {
            const tpl = document.getElementById('emailTemplate').value;
            const student = recipientsSelected.length === 1 ? findStudent(recipientsSelected[0]) : null;
            const nombre = student ? student.dataset.nombre : '';
            const pct = student ? parseFloat(student.dataset.porcentaje) : 0;
            const saludo = nombre ? `Estimado/a ${nombre}` : 'Estimado/a estudiante';

            const templates = {
                attendance: !student ?
                    `${saludo},\n\nLe escribo con relación a su asistencia en el curso. Por favor revise su registro.\n\nSaludos.\nSistema de Notificaciones` :
                    pct < 50 ?
                    `${saludo},\n\nSu porcentaje de asistencia es ${pct}%, inferior al 50%. Por favor tome medidas.\n\nSaludos.\nSistema de Notificaciones` :
                    pct < 75 ?
                    `${saludo},\n\nSu porcentaje de asistencia es ${pct}%, aceptable pero mejorable.\n\nSaludos.\nSistema de Notificaciones` :
                    `${saludo},\n\nSu porcentaje de asistencia es ${pct}%, ¡excelente!\n\nSaludos.\nSistema de Notificaciones`,
                warning: `${saludo},\n\nAdvertencia referente a [""]. Por favor tome acción.\n\nSaludos.\nSistema de Notificaciones`,
                urgent: `${saludo},\n\nNotificación urgente referente a [""]. Acción inmediata requerida.\n\nSaludos.\nSistema de Notificaciones`,
                good: `${saludo},\n\n¡Felicitaciones! Su rendimiento es excelente.\n\nSaludos.\nSistema de Notificaciones`,
            };

            const text = templates[tpl] ?? '';
            document.getElementById('emailMessage').value = text;
            lastTemplateText = text;

            if (!subjectTouched) {
                document.getElementById('emailSubject').value = templateSubjects[tpl] ?? '';
            }
        }

        // Si cambian los destinatarios y el mensaje sigue siendo el de la plantilla, se actualiza solo
        function refreshTemplateIfUntouched() {
            const message = document.getElementById('emailMessage');
            const hasTemplate = document.getElementById('emailTemplate').value !== '';
            if (hasTemplate && (message.value.trim() === '' || message.value === lastTemplateText)) {
                applyTemplate();
            }
        }

        document.getElementById('sendNotification')?.addEventListener('click', function() {
            const btn = this;

            if (!commitPendingRecipient()) {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'El correo escrito no es válido.'
                });
                return;
            }
            if (recipientsSelected.length === 0) {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Elija al menos un estudiante o escriba un correo.'
                });
                return;
            }
            const recipients = recipientsSelected.slice();

            const message = document.getElementById('emailMessage').value.trim();
            if (!message) {
                Swal.fire({
                    icon: 'error',
                    title: 'Datos incompletos',
                    text: 'Debe escribir un mensaje antes de enviar.',
                });
                return;
            }

            // Asunto automático si se deja vacío
            const subjectInput = document.getElementById('emailSubject');
            let subject = subjectInput.value.trim();
            if (!subject) {
                subject = templateSubjects[document.getElementById('emailTemplate').value] ?? 'Comunicación del docente';
                subjectInput.value = subject;
            }

            btn.disabled = true;

            const formData = new FormData();
            formData.append('action', 'send_email');
            formData.append('subject', subject);
            formData.append('message', message);
            formData.append('type', document.getElementById('emailType').value);
            formData.append('recipients', recipients.join(','));
            formData.append('csrf_token', CSRF_TOKEN);
            if (document.getElementById('emailUrgent').checked) formData.append('urgent', '1');

            const attachment = document.getElementById('emailAttachment').files[0];
            if (attachment) formData.append('attachment', attachment);

            const loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'), {
                backdrop: 'static',
                keyboard: false
            });
            loadingModal.show();

            function closeLoadingModal(callback) {
                const loadingElement = document.getElementById('loadingModal');
                let completed = false;
                const finish = () => {
                    if (completed) return;
                    completed = true;
                    document.querySelectorAll('.modal-backdrop').forEach(backdrop => backdrop.remove());
                    document.body.classList.remove('modal-open');
                    document.body.style.removeProperty('padding-right');
                    callback();
                };

                loadingElement.addEventListener('hidden.bs.modal', finish, {
                    once: true
                });
                loadingModal.hide();
                window.setTimeout(finish, 500);
            }

            fetch(SELF, {
                    method: 'POST',
                    body: formData
                })
                .then(r => r.text())
                .then(result => {
                    if (result.includes('success')) {
                        closeLoadingModal(() => {
                            Swal.fire({
                                    icon: 'success',
                                    title: '¡Éxito!',
                                    text: 'Notificación enviada correctamente'
                                })
                                .then(() => location.reload());
                        });
                    } else {
                        closeLoadingModal(() => {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: 'Problema al enviar: ' + result
                            });
                            btn.disabled = false;
                        });
                    }
                })
                .catch(() => {
                    closeLoadingModal(() => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Error de conexión.'
                        });
                        btn.disabled = false;
                    });
                });
        });
    </script>
</body>

</html>