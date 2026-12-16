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

$idTipoUsuario   = $repo->getTipoUsuario($cedula);
$cedulaProfesor  = $idTipoUsuario === 3 ? $cedula : null;
$cedulaEstudiante = $idTipoUsuario === 2 ? $cedula : null;

// ── AJAX: enviar correo ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_email') {
    Auth::verifyCsrf($_POST['csrf_token'] ?? null);

    if (empty($_POST['recipients'])) {
        echo 'error: Debe proporcionar al menos un destinatario.';
        exit;
    }

    $recipients = array_map('trim', explode(',', $_POST['recipients']));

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
        foreach ($recipients as $recipient) {
            $mail->addAddress($recipient);
        }

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $message;

        if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
            $mail->addAttachment($_FILES['attachment']['tmp_name'], $_FILES['attachment']['name']);
        }

        $mail->send();

        $tipo              = $_POST['type'];
        $asunto            = $subject;
        $mensaje           = $message;
        $urgente           = isset($_POST['urgent']) ? 1 : 0;
        $fechaEnvio        = date('Y-m-d H:i:s');
        $correoDestinatario = implode(', ', $recipients);

        $idNotificacion = $repo->insertNotificacion(
            $tipo, $asunto, $mensaje, $urgente,
            $fechaEnvio, 'enviado', $correoDestinatario, $cedulaProfesor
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
        echo 'error: ' . ($mail?->ErrorInfo ?: $e->getMessage());
    }
    exit;
}

// ── Datos para la vista ────────────────────────────────────────────────────────
$notifications  = [];
$estudiantes    = [];

if ($idTipoUsuario === 2) {
    $correoEstudiante = $repo->getCorreoByCedula($cedula);
    $notifications    = $repo->getNotificacionesEstudiante($correoEstudiante);
} elseif ($idTipoUsuario === 3) {
    $notifications = $repo->getNotificacionesProfesor($cedulaProfesor);
    $estudiantes   = $repo->getEstudiantesByProfesor($cedulaProfesor);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Notificaciones</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/sweetalert2/11.7.32/sweetalert2.min.css" rel="stylesheet">
    <style>
        .notification-item { margin-bottom: 12px; border-radius: 10px; background-color: #fff; }
        .notification-summary { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 16px 18px; }
        .notification-summary-copy { min-width: 0; }
        .notification-summary h5 { margin: 0; color: #263238; font-size: 1rem; font-weight: 650; overflow-wrap: anywhere; }
        .notification-recipient { display: flex; align-items: flex-start; gap: 8px; margin: 5px 0 0; color: #64727d; font-size: .88rem; overflow-wrap: anywhere; }
        .notification-recipient i { margin-top: 3px; color: #3498db; }
        .notification-toggle { display: inline-flex; flex: 0 0 auto; align-items: center; gap: 8px; padding: 8px 12px; border: 1px solid #d7e2e8; border-radius: 8px; background: #f5f9fb; color: #286d84; font-size: .88rem; font-weight: 600; }
        .notification-toggle:hover { background: #eaf3f7; }
        .notification-toggle i { transition: transform .18s ease; }
        .notification-toggle[aria-expanded="true"] i { transform: rotate(180deg); }
        .notification-details { padding: 0 18px 18px; border-top: 1px solid #e8edf0; }
        .notification-details[hidden] { display: none !important; }
        .notification-header { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 14px 0 10px; }
        .notification-content h5 { margin: 0 0 8px; color: #263238; font-size: .98rem; }
        .notification-content p { margin-bottom: 10px; overflow-wrap: anywhere; }
        .timeline { padding: 12px 16px; }

        @media (max-width: 560px) {
            .notification-summary { align-items: flex-start; padding: 14px; }
            .notification-toggle { padding: 8px 10px; }
            .notification-details { padding: 0 14px 14px; }
            .timeline { padding: 8px 0; }
        }
    </style>
    <link rel="stylesheet" href="/AsistenciaVirtual-UTP/public/assets/css/module-layout.css?v=<?= filemtime(__DIR__ . '/../assets/css/module-layout.css') ?>">
</head>
<body>
<main class="main-content">
    <div class="container-fluid">

        <!-- Filtros (solo profesor) -->
        <?php if ($idTipoUsuario === 3): ?>
        <div class="filters mb-4 d-none">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label"><i class="fas fa-filter me-2"></i>Tipo de Notificación</label>
                    <select class="form-select" id="notificationType">
                        <option value="all">Todas</option>
                        <option value="urgent">Urgentes</option>
                        <option value="warning">Advertencias</option>
                        <option value="success">Éxitos</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label"><i class="fas fa-eye me-2"></i>Estado</label>
                    <select class="form-select" id="readStatus">
                        <option value="all">Todos</option>
                        <option value="unread">No leídas</option>
                        <option value="read">Leídas</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label"><i class="fas fa-calendar-alt me-2"></i>Fecha Desde</label>
                    <input type="date" class="form-control" id="dateFrom">
                </div>
                <div class="col-md-3">
                    <label class="form-label"><i class="fas fa-calendar-check me-2"></i>Fecha Hasta</label>
                    <input type="date" class="form-control" id="dateTo">
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Card principal -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    <?= $idTipoUsuario === 2 ? 'Notificaciones Recibidas' : 'Notificaciones Enviadas' ?>
                </h5>
                <?php if ($idTipoUsuario === 3): ?>
                <div>
                    <button class="btn btn-secondary me-2" id="toggleFilters">
                        <i class="fas fa-filter me-2"></i>Filtros
                    </button>
                    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#emailModal">
                        <i class="fas fa-envelope me-2"></i>Nuevo correo
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Modal envío (solo profesor) -->
            <?php if ($idTipoUsuario === 3): ?>
            <div class="modal fade" id="emailModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title"><i class="fas fa-envelope me-2"></i>Enviar Notificación</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div id="emailForm">
                                <input type="hidden" name="action" value="send_email">

                                <div class="mb-3">
                                    <label class="form-label"><i class="fas fa-at me-2"></i>Destinatarios</label>
                                    <select class="form-select" id="recipientType" name="recipientType" onchange="toggleRecipients()">
                                        <option value="all">Seleccionar destinatario</option>
                                        <option value="custom">Personalizado</option>
                                        <option value="saved">Estudiantes</option>
                                    </select>
                                </div>

                                <div class="mb-3" id="customEmailDiv" style="display:none;">
                                    <label class="form-label"><i class="fas fa-envelope me-2"></i>Correo Personalizado</label>
                                    <input type="email" class="form-control" id="customEmailInput" placeholder="Escribe el correo">
                                </div>

                                <div class="mb-3" id="studentSelectDiv" style="display:none;">
                                    <label class="form-label"><i class="fas fa-users me-2"></i>Seleccionar Estudiante</label>
                                    <select class="form-select" id="studentSelect" onchange="setCustomEmail()">
                                        <option value="">Seleccione un estudiante</option>
                                        <?php foreach ($estudiantes as $est): ?>
                                            <option value="<?= htmlspecialchars($est['correo'], ENT_QUOTES) ?>"
                                                    data-nombre="<?= htmlspecialchars($est['nombre'], ENT_QUOTES) ?>"
                                                    data-porcentaje="<?= htmlspecialchars($est['porcentaje_asistencia'], ENT_QUOTES) ?>">
                                                <?= htmlspecialchars($est['correo'], ENT_QUOTES) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label"><i class="fas fa-tag me-2"></i>Asunto</label>
                                    <input type="text" class="form-control" id="emailSubject">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label"><i class="fas fa-file-alt me-2"></i>Plantilla</label>
                                    <select class="form-select" id="emailTemplate" onchange="applyTemplate()">
                                        <option value="">Seleccione una plantilla</option>
                                        <option value="attendance">Asistencia</option>
                                        <option value="warning">Advertencia</option>
                                        <option value="urgent">Urgente</option>
                                        <option value="good">Bien hecho</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label"><i class="fas fa-edit me-2"></i>Mensaje</label>
                                    <textarea class="form-control" id="emailMessage" rows="5"></textarea>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label"><i class="fas fa-paperclip me-2"></i>Adjuntar archivo</label>
                                    <input type="file" class="form-control" id="emailAttachment">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label"><i class="fas fa-exclamation-circle me-2"></i>Tipo</label>
                                    <select class="form-select" id="emailType">
                                        <option value="Normal">Normal</option>
                                        <option value="Warning">Advertencia</option>
                                        <option value="Urgent">Urgente</option>
                                    </select>
                                </div>

                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" id="emailUrgent">
                                    <label class="form-check-label" for="emailUrgent">Marcar como urgente</label>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="button" class="btn btn-primary" id="sendNotification">Enviar</button>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Lista notificaciones -->
            <div class="card-body">
                <div class="timeline">
                    <?php if (empty($notifications)): ?>
                        <p>No tienes notificaciones.</p>
                    <?php else: ?>
                        <?php foreach ($notifications as $index => $notif): ?>
                            <div class="notification-item <?= $notif['es_urgente'] ? 'urgent' : '' ?>">
                                <div class="notification-summary">
                                    <div class="notification-summary-copy">
                                        <h5><?= htmlspecialchars($notif['asunto'], ENT_QUOTES) ?></h5>
                                        <p class="notification-recipient">
                                            ✉︎ 
                                            <span><?= htmlspecialchars($notif['correo_destinatario'] ?: 'Destinatario no especificado', ENT_QUOTES) ?></span>
                                        </p>
                                    </div>
                                    <button type="button"
                                        class="notification-toggle"
                                        aria-expanded="false"
                                        aria-controls="notification-details-<?= (int) $index ?>">
                                        <span>Ver mensaje</span>
                                        <i class="fas fa-chevron-down" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="notification-details" id="notification-details-<?= (int) $index ?>" hidden>
                                    <div class="notification-header">
                                        <span class="badge bg-<?= $notif['es_urgente'] ? 'danger' : 'primary' ?>">
                                            <?= htmlspecialchars($notif['tipo'], ENT_QUOTES) ?>
                                        </span>
                                        <span class="text-muted">
                                            <?= date('d/m/Y H:i', strtotime($notif['fecha_envio'])) ?>
                                        </span>
                                    </div>
                                    <div class="notification-content">
                                        <p><?= nl2br(htmlspecialchars($notif['mensaje'], ENT_QUOTES)) ?></p>
                                        <?php if ($idTipoUsuario === 2): ?>
                                            <?php $correoRemitente = $repo->getCorreoByCedula($notif['cedula_profesor']); ?>
                                            <p><strong>Enviado por: </strong><?= htmlspecialchars($correoRemitente, ENT_QUOTES) ?></p>
                                        <?php elseif ($idTipoUsuario === 3): ?>
                                            <p><strong>Enviado a: </strong><?= htmlspecialchars($notif['correo_destinatario'], ENT_QUOTES) ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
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
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Cargando...</span>
                </div>
                <p class="mt-3">Enviando correo...</p>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/sweetalert2/11.7.32/sweetalert2.min.js"></script>
<script>
const SELF = '<?= $self ?>';
const CSRF_TOKEN = '<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES) ?>';

document.querySelectorAll('.notification-toggle').forEach(button => {
    button.addEventListener('click', function () {
        const details = document.getElementById(this.getAttribute('aria-controls'));
        if (!details) return;

        const expanded = this.getAttribute('aria-expanded') === 'true';
        details.hidden = expanded;
        this.setAttribute('aria-expanded', String(!expanded));
        this.querySelector('span').textContent = expanded ? 'Ver mensaje' : 'Ocultar';
    });
});

function toggleRecipients() {
    const type = document.getElementById('recipientType').value;
    document.getElementById('studentSelectDiv').style.display = type === 'saved'   ? 'block' : 'none';
    document.getElementById('customEmailDiv').style.display   = type === 'custom'  ? 'block' : 'none';
}

function setCustomEmail() {
    document.getElementById('customEmailInput').value = document.getElementById('studentSelect').value;
}

function applyTemplate() {
    const tpl      = document.getElementById('emailTemplate').value;
    const sel      = document.getElementById('studentSelect');
    const opt      = sel.options[sel.selectedIndex];
    const nombre   = opt ? opt.dataset.nombre    : '';
    const pct      = opt ? parseFloat(opt.dataset.porcentaje) : 0;

    const templates = {
        attendance: pct < 50
            ? `Estimado/a ${nombre},\n\nSu porcentaje de asistencia es ${pct}%, inferior al 50%. Por favor tome medidas.\n\nSaludos,\nSistema de Notificaciones`
            : pct < 75
            ? `Estimado/a ${nombre},\n\nSu porcentaje de asistencia es ${pct}%, aceptable pero mejorable.\n\nSaludos,\nSistema de Notificaciones`
            : `Estimado/a ${nombre},\n\nSu porcentaje de asistencia es ${pct}%, ¡excelente!\n\nSaludos,\nSistema de Notificaciones`,
        warning: `Estimado/a ${nombre},\n\nAdvertencia referente a [""]. Por favor tome acción.\n\nSaludos,\nSistema de Notificaciones`,
        urgent:  `Estimado/a ${nombre},\n\nNotificación urgente referente a [""]. Acción inmediata requerida.\n\nSaludos,\nSistema de Notificaciones`,
        good:    `Estimado/a ${nombre},\n\n¡Felicitaciones! Su rendimiento es excelente.\n\nSaludos,\nSistema de Notificaciones`,
    };

    document.getElementById('emailMessage').value = templates[tpl] ?? '';
}

document.getElementById('sendNotification')?.addEventListener('click', function () {
    const btn           = this;
    const recipientType = document.getElementById('recipientType').value;
    let   recipients    = [];

    if (recipientType === 'custom') {
        const email = document.getElementById('customEmailInput').value.trim();
        if (!email) { Swal.fire({ icon: 'error', title: 'Error', text: 'Ingrese un correo personalizado.' }); return; }
        recipients.push(email);
    } else if (recipientType === 'saved') {
        const email = document.getElementById('studentSelect').value;
        if (!email) { Swal.fire({ icon: 'error', title: 'Error', text: 'Seleccione un estudiante.' }); return; }
        recipients.push(email);
    } else {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Seleccione el tipo de destinatario.' });
        return;
    }

    const subject = document.getElementById('emailSubject').value.trim();
    const message = document.getElementById('emailMessage').value.trim();
    if (!subject || !message) {
        Swal.fire({
            icon: 'error',
            title: 'Datos incompletos',
            text: 'Debe proporcionar un asunto y un mensaje antes de enviar.',
        });
        return;
    }

    btn.disabled = true;

    const formData = new FormData();
    formData.append('action',      'send_email');
    formData.append('subject',     subject);
    formData.append('message',     message);
    formData.append('type',        document.getElementById('emailType').value);
    formData.append('recipients',  recipients.join(','));
    formData.append('csrf_token', CSRF_TOKEN);
    if (document.getElementById('emailUrgent').checked) formData.append('urgent', '1');

    const attachment = document.getElementById('emailAttachment').files[0];
    if (attachment) formData.append('attachment', attachment);

    const loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'), { backdrop: 'static', keyboard: false });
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

        loadingElement.addEventListener('hidden.bs.modal', finish, { once: true });
        loadingModal.hide();
        window.setTimeout(finish, 500);
    }

    fetch(SELF, { method: 'POST', body: formData })
        .then(r => r.text())
        .then(result => {
            if (result.includes('success')) {
                closeLoadingModal(() => {
                    Swal.fire({ icon: 'success', title: '¡Éxito!', text: 'Notificación enviada correctamente' })
                        .then(() => location.reload());
                });
            } else {
                closeLoadingModal(() => {
                    Swal.fire({ icon: 'error', title: 'Error', text: 'Problema al enviar: ' + result });
                    btn.disabled = false;
                });
            }
        })
        .catch(() => {
            closeLoadingModal(() => {
                Swal.fire({ icon: 'error', title: 'Error', text: 'Error de conexión.' });
                btn.disabled = false;
            });
        });
});

document.getElementById('toggleFilters')?.addEventListener('click', function () {
    document.querySelector('.filters').classList.toggle('d-none');
});
</script>
</body>
</html>