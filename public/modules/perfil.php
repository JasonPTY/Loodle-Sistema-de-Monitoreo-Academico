<?php
session_start();
if (!isset($_SESSION['cedula'])) {
    header("Location: /AsistenciaVirtual-UTP/View/login.php");
    exit();
}

require_once __DIR__ . '/../../app/modules/user/userRepository.php';

$self   = basename(__FILE__);
$repo   = new UserRepository();
$cedula = $_SESSION['cedula'];

$perfil = $repo->getProfileByCedula($cedula);
if ($perfil === null) {
    header("Location: /AsistenciaVirtual-UTP/View/login.php");
    exit();
}

// ---------- Foto de perfil (carpeta privada, sin cambios en la base de datos) ----------
$dirFotos = __DIR__ . '/../../storage/perfiles';
$rutaFoto = $dirFotos . '/' . hash('sha256', (string) $cedula) . '.jpg';

if (empty($_SESSION['csrf_perfil'])) {
    $_SESSION['csrf_perfil'] = bin2hex(random_bytes(32));
}

function responder(bool $ok, string $mensaje): void
{
    http_response_code($ok ? 200 : 400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $ok, 'mensaje' => $mensaje]);
    exit();
}

// Entregar la foto del usuario en sesión
if (isset($_GET['foto'])) {
    if (!is_file($rutaFoto)) {
        http_response_code(404);
        exit();
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($rutaFoto);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_perfil'], (string) ($_POST['csrf'] ?? ''))) {
        responder(false, 'Tu sesión expiró. Recarga la página.');
    }

    if (($_POST['accion'] ?? '') === 'quitar') {
        if (is_file($rutaFoto) && !unlink($rutaFoto)) {
            responder(false, 'No se pudo quitar la foto.');
        }
        responder(true, 'Foto eliminada');
    }

    $archivo = $_FILES['foto'] ?? null;
    if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK || $archivo['size'] > 2 * 1024 * 1024) {
        responder(false, 'No se recibió la imagen o pesa más de 2 MB.');
    }

    $info = @getimagesize($archivo['tmp_name']);
    if (!$info || $info['mime'] !== 'image/jpeg' || $info[0] > 1000 || $info[1] > 1000) {
        responder(false, 'El archivo no es una imagen válida.');
    }

    if (!is_dir($dirFotos) && !mkdir($dirFotos, 0750, true)) {
        responder(false, 'No se pudo crear la carpeta de fotos.');
    }
    // Bloquea el acceso directo por URL (Apache)
    if (!is_file($dirFotos . '/.htaccess')) {
        file_put_contents($dirFotos . '/.htaccess', "Require all denied\n");
    }

    // Si GD está disponible, se vuelve a generar la imagen para limpiar su contenido
    if (function_exists('imagecreatefromjpeg')) {
        $img = @imagecreatefromjpeg($archivo['tmp_name']);
        $ok  = $img && imagejpeg($img, $rutaFoto, 88);
    } else {
        $ok = move_uploaded_file($archivo['tmp_name'], $rutaFoto);
    }
    responder((bool) $ok, $ok ? 'Foto actualizada' : 'No se pudo guardar la foto.');
}

$nombreCompleto  = $perfil['nombre'] . ' ' . $perfil['apellido'];
$correo          = $perfil['correo'];
$tipoUsuario     = $perfil['tipo'];
$idTipoUsuario   = (int) $perfil['id_tipoUsuario'];
$estadoAcademico = $idTipoUsuario === 2 ? $repo->getEstadoAcademico($cedula) : null;
$tieneFoto       = is_file($rutaFoto);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loodle | Mi perfil</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <style>
        :root { --navy: #283442; --teal: #3b6f82; --text: #23303d; --muted: #6b7885; --soft: #f4f6f7; --line: #e6eaec; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: "Segoe UI", system-ui, sans-serif;
            color: var(--text);
            background-color: #edf0f1;
            background-image: linear-gradient(#e6eaeb 1px, transparent 1px), linear-gradient(90deg, #e6eaeb 1px, transparent 1px);
            background-size: 42px 42px;
            padding: 30px 20px;
        }
        .perfil { max-width: 760px; margin: auto; background: #fff; border-radius: 14px; box-shadow: 0 4px 16px rgba(30, 45, 60, .07); overflow: hidden; }
        [hidden] { display: none !important; }
        .identidad { padding: 24px; }
        #vista { display: flex; align-items: center; gap: 22px; }
        .avatar { flex: none; width: 112px; height: 112px; border-radius: 50%; overflow: hidden; display: grid; place-items: center; background: #e5eef1; color: var(--teal); font-size: 2.8rem; border: 3px solid #fff; box-shadow: 0 0 0 3px var(--teal); }
        .avatar img { width: 100%; height: 100%; object-fit: cover; }
        .avatar.drop { box-shadow: 0 0 0 6px #9cc4d1; }
        .quien { min-width: 0; }
        .quien h2 { font-size: 1.4rem; overflow-wrap: anywhere; }
        .badge { display: inline-block; margin-top: 4px; padding: 2px 12px; border-radius: 30px; background: #e5eef1; color: var(--teal); font-weight: 600; font-size: .85rem; }
        .acciones { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
        .btn { border: 0; border-radius: 10px; min-height: 40px; padding: 8px 14px; font: inherit; font-size: .92rem; font-weight: 600; cursor: pointer; background: var(--soft); color: var(--text); }
        .btn.primary { background: var(--navy); color: #fff; }
        .btn:hover { filter: brightness(.95); }
        .btn:disabled { opacity: .6; cursor: wait; }
        button:focus-visible, input:focus-visible, canvas:focus-visible { outline: 3px solid var(--teal); outline-offset: 2px; }
        #editor { max-width: 260px; margin: auto; text-align: center; }
        #editor .acciones { justify-content: center; }
        .ayuda { color: var(--muted); font-size: .85rem; }
        #estado:not(:empty) { margin-top: 10px; text-align: center; font-weight: 600; color: var(--teal); }
        #estado.error { color: #c0392b; }
        canvas { width: 200px; height: 200px; border-radius: 50%; background: var(--soft); cursor: grab; touch-action: none; margin: 12px 0 6px; }
        input[type=range] { width: 100%; accent-color: var(--teal); }

        .datos { display: grid; grid-template-columns: 1.7fr 1fr; gap: 10px; padding: 16px 24px 24px; border-top: 1px solid var(--line); }
        .dato { display: flex; gap: 12px; align-items: center; padding: 12px; background: var(--soft); border-radius: 12px; min-width: 0; }
        .dato > i { flex: none; width: 36px; height: 36px; border-radius: 10px; display: grid; place-items: center; background: #e5eef1; color: var(--teal); }
        .dato div { flex: 1; min-width: 0; overflow-wrap: anywhere; }
        .dato small { display: block; color: var(--muted); }
        .dato .btn { background: #fff; }

        @media (max-width: 640px) {
            body { padding: 14px 10px; }
            .identidad { padding: 20px 16px; }
            #vista { flex-direction: column; gap: 14px; text-align: center; }
            .quien { width: 100%; }
            .acciones .btn { flex: 1; min-height: 44px; }
            .datos { grid-template-columns: minmax(0, 1fr); padding: 14px 16px 18px; }
        }
        @media (max-width: 380px) { .dato > i { display: none; } }
    
        /* Ancho completo, igual que el panel de inicio */
        .perfil { max-width: 1440px; }
        .portada { height: 120px; background: linear-gradient(120deg, var(--navy), var(--teal)); }
        .identidad { padding: 0 32px 24px; }
        #vista { align-items: flex-end; gap: 24px; }
        .avatar { width: 156px; height: 156px; margin-top: -68px; font-size: 3.8rem; border: 5px solid #fff; box-shadow: 0 4px 14px rgba(30, 45, 60, .18); }
        .quien { flex: 1; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 0 4px; }
        .quien h2 { font-size: 1.8rem; }
        .acciones { margin-top: 0; }
        .btn { min-height: 44px; padding: 10px 18px; }
        #editor { padding-top: 20px; }
        #editor .acciones { margin-top: 12px; }
        .datos { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; padding: 22px 32px 30px; }
        .datos h3 { grid-column: 1 / -1; font-size: 1.2rem; }
        .dato { padding: 18px; }
        .dato > i { width: 44px; height: 44px; }

        @media (max-width: 1000px) {
            .datos { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            
        }
        @media (max-width: 640px) {
            .portada { height: 90px; }
            .identidad { padding: 0 16px 20px; }
            #vista { align-items: center; gap: 0; }
            .avatar { width: 128px; height: 128px; margin-top: -60px; }
            .quien { flex-direction: column; }
            .quien h2 { font-size: 1.5rem; }
            .acciones { width: 100%; }
            .datos { grid-template-columns: minmax(0, 1fr); gap: 10px; padding: 18px 16px; }
            .dato { padding: 12px; }
        }
        @media (max-width: 380px) { .dato > i { display: none; } }
    
        dialog { margin: auto; width: min(380px, calc(100% - 32px)); border: 0; border-radius: 14px; padding: 24px; color: var(--text); text-align: center; box-shadow: 0 16px 40px rgba(0, 0, 0, .25); }
        dialog::backdrop { background: rgba(35, 48, 61, .55); }
        dialog p { margin: 6px 0 18px; color: var(--muted); }
        dialog div { display: grid; gap: 8px; }
        .btn.peligro { background: #c0392b; color: #fff; }
        .datos { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (max-width: 640px) { .datos { grid-template-columns: minmax(0, 1fr); } }
    </style>
</head>
<body>
<main class="perfil">
    <div class="portada"></div>
    <section class="identidad">
        <div id="vista">
            <div class="avatar" id="avatar" title="Puedes arrastrar una imagen aquí">
                <?php if ($tieneFoto): ?>
                    <img src="<?= $e($self) ?>?foto=1&v=<?= filemtime($rutaFoto) ?>" alt="Tu foto de perfil">
                <?php else: ?>
                    <i class="fa-solid fa-user"></i>
                <?php endif; ?>
            </div>
            <div class="quien">
                <div>
                <h2><?= $e($nombreCompleto) ?></h2>
                <?php if ($idTipoUsuario === 2 && $estadoAcademico): ?>
                    <span class="badge"><i class="fa-solid fa-circle-check"></i> <?= $e($estadoAcademico) ?></span>
                <?php endif; ?>
                </div>
                <div class="acciones">
                    <button type="button" class="btn primary" id="elegir"><i class="fa-solid fa-camera"></i> Cambiar foto</button>
                    <?php if ($tieneFoto): ?>
                        <button type="button" class="btn" id="quitar">Quitar foto</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div id="editor" hidden>
            <h2>Ajusta tu foto</h2>
            <canvas id="lienzo" width="400" height="400" tabindex="0" aria-label="Vista previa. Arrastra o usa las flechas para moverla"></canvas>
            <p class="ayuda">Arrastra para mover y usa la barra para acercar.</p>
            <input type="range" id="zoom" min="1" max="3" step="0.01" value="1" aria-label="Acercar">
            <div class="acciones">
                <button type="button" class="btn primary" id="guardar">Guardar foto</button>
                <button type="button" class="btn" id="cancelar">Cancelar</button>
            </div>
        </div>

        <input type="file" id="archivo" accept="image/jpeg,image/png,image/webp" hidden>
        <p id="estado" role="status"></p>
    </section>

    <section class="datos" aria-label="Información personal">
        <h3>Información personal</h3>
        <div class="dato"><i class="fa-solid fa-user"></i><div><small>Nombre completo</small><?= $e($nombreCompleto) ?></div></div>
        <div class="dato"><i class="fa-solid fa-id-card"></i><div><small>Cédula</small><?= $e($cedula) ?></div></div>
        <div class="dato correo">
            <i class="fa-solid fa-envelope"></i>
            <div><small>Correo institucional</small><?= $e($correo) ?></div>
            <button type="button" class="btn" id="copiar" data-correo="<?= $e($correo) ?>">Copiar</button>
        </div>
        <div class="dato"><i class="fa-solid fa-user-tag"></i><div><small>Rol</small><?= $e($tipoUsuario) ?></div></div>
    </section>
</main>

<dialog id="confirmar" aria-labelledby="confirmarTitulo">
    <h2 id="confirmarTitulo">¿Quitar tu foto?</h2>
    <p>Se mostrará el icono predeterminado. También puedes cambiarla por otra.</p>
    <div>
        <button type="button" class="btn primary" id="modificar">Cambiar foto</button>
        <button type="button" class="btn peligro" id="confirmarQuitar">Sí, quitar foto</button>
        <button type="button" class="btn" id="noQuitar" autofocus>Cancelar</button>
    </div>
</dialog>

<script>
(() => {
    const $ = id => document.getElementById(id);
    const url = <?= json_encode($self) ?>;
    const csrf = <?= json_encode($_SESSION['csrf_perfil']) ?>;
    const lienzo = $('lienzo'), ctx = lienzo.getContext('2d');
    let img = null, x = 0, y = 0, previo = null;

    function avisar(texto, error = false) {
        $('estado').textContent = texto;
        $('estado').className = error ? 'error' : '';
    }

    function dibujar() {
        if (!img) return;
        const escala = Math.max(400 / img.width, 400 / img.height) * $('zoom').value;
        const w = img.width * escala, h = img.height * escala;
        // La imagen nunca deja huecos dentro del recorte
        x = Math.min(0, Math.max(400 - w, x));
        y = Math.min(0, Math.max(400 - h, y));
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, 400, 400);
        ctx.drawImage(img, x, y, w, h);
    }

    function abrir(file) {
        if (!file) return;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 10 * 1024 * 1024) {
            return avisar('Usa una imagen JPG, PNG o WEBP de hasta 10 MB.', true);
        }
        const nueva = new Image();
        nueva.onload = () => {
            img = nueva;
            $('zoom').value = 1;
            const escala = Math.max(400 / img.width, 400 / img.height);
            x = (400 - img.width * escala) / 2;
            y = (400 - img.height * escala) / 2;
            $('vista').hidden = true;
            $('editor').hidden = false;
            avisar('');
            dibujar();
            URL.revokeObjectURL(nueva.src);
        };
        nueva.onerror = () => avisar('No se pudo abrir esa imagen.', true);
        nueva.src = URL.createObjectURL(file);
    }

    async function enviar(datos) {
        datos.append('csrf', csrf);
        avisar('Guardando…');
        $('guardar').disabled = true;
        try {
            const r = await fetch(url, { method: 'POST', body: datos });
            const json = await r.json();
            if (!json.ok) throw new Error(json.mensaje);
            location.reload();
        } catch (err) {
            avisar(err instanceof SyntaxError ? 'El servidor no respondió correctamente.' : err.message, true);
            $('guardar').disabled = false;
        }
    }

    $('elegir').onclick = () => $('archivo').click();
    $('archivo').onchange = ev => { abrir(ev.target.files[0]); ev.target.value = ''; };

    const avatar = $('avatar');
    avatar.ondragover = ev => { ev.preventDefault(); avatar.classList.add('drop'); };
    avatar.ondragleave = () => avatar.classList.remove('drop');
    avatar.ondrop = ev => { ev.preventDefault(); avatar.classList.remove('drop'); abrir(ev.dataTransfer.files[0]); };

    lienzo.onpointerdown = ev => { previo = ev; lienzo.setPointerCapture(ev.pointerId); };
    lienzo.onpointerup = lienzo.onpointercancel = () => previo = null;
    lienzo.onpointermove = ev => {
        if (!previo) return;
        const k = 400 / lienzo.clientWidth;
        x += (ev.clientX - previo.clientX) * k;
        y += (ev.clientY - previo.clientY) * k;
        previo = ev;
        dibujar();
    };
    lienzo.onkeydown = ev => {
        const paso = { ArrowLeft: [-10, 0], ArrowRight: [10, 0], ArrowUp: [0, -10], ArrowDown: [0, 10] }[ev.key];
        if (!paso) return;
        ev.preventDefault();
        x += paso[0]; y += paso[1];
        dibujar();
    };
    $('zoom').oninput = dibujar;

    $('cancelar').onclick = () => { $('editor').hidden = true; $('vista').hidden = false; avisar(''); };
    $('guardar').onclick = () => lienzo.toBlob(blob => {
        const datos = new FormData();
        datos.append('foto', blob, 'perfil.jpg');
        enviar(datos);
    }, 'image/jpeg', 0.9);

    const dialogo = $('confirmar');
    if ($('quitar')) $('quitar').onclick = () => dialogo.showModal();
    $('noQuitar').onclick = () => dialogo.close();
    $('modificar').onclick = () => { dialogo.close(); $('archivo').click(); };
    $('confirmarQuitar').onclick = () => {
        dialogo.close();
        const datos = new FormData();
        datos.append('accion', 'quitar');
        enviar(datos);
    };

    $('copiar').onclick = async ev => {
        try {
            await navigator.clipboard.writeText(ev.target.dataset.correo);
            ev.target.textContent = 'Copiado';
        } catch {
            ev.target.textContent = 'No se pudo';
        }
        setTimeout(() => ev.target.textContent = 'Copiar', 1800);
    };
})();
</script>
</body>
</html>