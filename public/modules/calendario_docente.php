<?php
session_start();
require_once __DIR__ . '/../../config.php';
if (!isset($_SESSION['cedula'])) {
    header("Location: /AsistenciaVirtual-UTP/View/login.php");
    exit();
}
require_once __DIR__ . '/../../app/modules/user/userRepository.php';

$cedula = $_SESSION['cedula'];
$perfil = (new UserRepository())->getProfileByCedula($cedula);
if ($perfil === null || (int) $perfil['id_tipoUsuario'] !== 3) {
    http_response_code(403);
    exit('Acceso solo para docentes.');
}

$dias = ['lunes' => 'Lun', 'martes' => 'Mar', 'miércoles' => 'Mié', 'jueves' => 'Jue',
    'viernes' => 'Vie', 'sábado' => 'Sáb', 'domingo' => 'Dom'];
$normalizar = fn($d) => str_replace(['miercoles', 'sabado'], ['miércoles', 'sábado'], mb_strtolower(trim($d)));

// Consulta preparada con la conexión $conn de config.php
function consulta(mysqli $db, string $sql, array $p = [])
{
    $st = $db->prepare($sql);
    if ($p) {
        $st->bind_param(str_repeat('s', count($p)), ...$p);
    }
    $st->execute();
    return $st->get_result(); // false en INSERT y UPDATE
}

// ---------- Horario del docente ----------
$semana = array_fill_keys(array_keys($dias), []);
$filas = consulta($conn, 'SELECT cl.id_curso, cl.dia_semana, cl.hora_clase, c.nombre_curso
    FROM clases cl JOIN cursos c ON c.id_curso = cl.id_curso
    WHERE cl.cedula = ? ORDER BY cl.hora_clase', [$cedula])->fetch_all(MYSQLI_ASSOC);
foreach ($filas as $f) {
    $semana[$normalizar($f['dia_semana'])][] = $f;
}

// Un color por curso y la próxima clase (el horario se repite cada semana)
$paleta = ['#2E86C1', '#27AE60', '#E67E22', '#8E44AD', '#16A085', '#C0392B', '#B7950B', '#2C3E50'];
$ids = array_values(array_unique(array_column($filas, 'id_curso')));
sort($ids);
$colores = [];
foreach ($ids as $i => $id) {
    $colores[$id] = $paleta[$i % count($paleta)];
}

$ahora = new DateTimeImmutable('now', new DateTimeZone('America/Panama'));
$proxima = null;
foreach ($filas as $f) {
    $n = array_search($normalizar($f['dia_semana']), array_keys($dias), true);
    $faltan = ($n - ((int) $ahora->format('N') - 1) + 7) % 7;
    [$h, $m] = array_map('intval', explode(':', $f['hora_clase']));
    $inicio = $ahora->modify("+$faltan days")->setTime($h, $m);
    if ($inicio->modify('+1 hour') <= $ahora) {
        $inicio = $inicio->modify('+7 days');
    }
    if (!$proxima || $inicio < $proxima['inicio']) {
        $proxima = $f + ['inicio' => $inicio, 'dia' => array_keys($dias)[$n]];
    }
}

$hoy = array_keys($dias)[(int) (new DateTime('now', new DateTimeZone('America/Panama')))->format('N') - 1];
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loodle | Mi horario docente</title>
    <style>
        :root { --navy: #283442; --teal: #3b6f82; --text: #23303d; --muted: #6b7885; --soft: #f4f6f7; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: "Segoe UI", system-ui, sans-serif; color: var(--text); background: #edf0f1; padding: 30px 20px; }
        .horario { max-width: 1440px; margin: auto; background: #fff; border-radius: 14px; box-shadow: 0 4px 16px rgba(30, 45, 60, .07); padding: 18px; }
        header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; }
        h2 { font-size: 1.25rem; }
        .semana { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 8px; }
        .dia { background: var(--soft); border-radius: 12px; padding: 8px; min-height: 260px; }
        h3 { text-align: center; font-size: .95rem; padding: 6px; margin-bottom: 8px; border-radius: 8px; }
        .hoy h3 { background: var(--navy); color: #fff; }
        .clase { padding: 9px 10px; margin-bottom: 8px; background: #fff; border-left: 4px solid var(--teal); border-radius: 8px; overflow-wrap: anywhere; font-size: .9rem; font-weight: 600; }
        .clase small { display: block; color: var(--muted); font-weight: 400; }
        .libre { text-align: center; color: var(--muted); font-size: .82rem; }
        @media (max-width: 900px) {
            body { padding: 14px 10px; }
            .semana { grid-template-columns: minmax(0, 1fr); }
            .dia { min-height: 0; }
            .dia.vacio:not(.hoy) { display: none; }
            h3 { text-align: left; }
        }
    
        /* Aprovechar toda la pantalla */
        html, body { height: 100%; }
        body { padding: 24px 20px; background-image: linear-gradient(#e6eaeb 1px, transparent 1px), linear-gradient(90deg, #e6eaeb 1px, transparent 1px); background-size: 42px 42px; }
        .horario { display: flex; flex-direction: column; gap: 16px; min-height: 100%; padding: 22px; }
        header { margin: 0; }
        header p { color: var(--muted); }
        .proxima { display: flex; align-items: center; flex-wrap: wrap; gap: 6px 18px; padding: 16px 20px; border-radius: 12px; background: var(--navy); color: #fff; border-left: 6px solid var(--c); }
        .proxima strong { font-size: 1.25rem; flex: 1; min-width: 200px; }
        .semana { flex: 1; }
        .dia { min-height: 340px; }
        .hoy { background: #e5eef1; box-shadow: inset 0 0 0 2px var(--teal); }
        h3 { font-size: 1.05rem; }
        .clase { padding: 14px 12px; border-left: 0; border-top: 4px solid var(--c); font-size: 1rem; box-shadow: 0 2px 8px rgba(30, 45, 60, .07); }
        .clase small { font-size: .82rem; margin-bottom: 4px; }
        @media (max-width: 900px) {
            html, body { height: auto; }
            .dia { min-height: 0; }
            .clase { border-top: 0; border-left: 5px solid var(--c); }
        }
    
        /* Panel superior */
        .horario { min-height: 0; }
        .dia { min-height: 360px; }
        .panel { display: grid; gap: 14px; justify-content: stretch; padding: 16px; border-radius: 12px; background: var(--soft); }
        .cifras { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
        .cifras div { display: flex; align-items: center; gap: 12px; padding: 12px 16px; border-radius: 10px; background: #fff; }
        .cifras strong { font-size: 1.8rem; color: var(--teal); }
        .cifras span { color: var(--muted); font-size: .9rem; }
        .filtros { display: flex; flex-wrap: wrap; gap: 8px; }
        .filtros button { border: 2px solid var(--c, var(--navy)); border-radius: 30px; padding: 7px 14px; background: #fff; color: var(--text); font: inherit; font-weight: 600; font-size: .9rem; cursor: pointer; }
        .filtros button[aria-pressed="true"] { background: var(--c, var(--navy)); color: #fff; }
        .filtros button:focus-visible { outline: 3px solid var(--teal); outline-offset: 2px; }
        .clase { transition: opacity .2s, transform .2s; }
        .clase:hover { transform: translateY(-2px); }
        .clase.apagada { opacity: .25; }
        @media (max-width: 900px) {
            .dia { min-height: 0; }
            .cifras div { flex-direction: column; gap: 0; padding: 8px; text-align: center; }
        }
    </style>
</head>
<body>
<main class="horario">
    <header class="panel">
        <div class="cifras">
            <div><strong><?= count($filas) ?></strong><span>Clases por semana</span></div>
            <div><strong><?= count($ids) ?></strong><span>Cursos</span></div>
            <div><strong><?= count($semana[$hoy]) ?></strong><span>Clases hoy</span></div>
        </div>
        <div class="filtros" aria-label="Resaltar un curso">
            <button type="button" data-curso="" aria-pressed="true">Todos</button>
            <?php foreach (array_column($filas, 'nombre_curso', 'id_curso') as $id => $nombre): ?>
                <button type="button" data-curso="<?= (int) $id ?>" aria-pressed="false" style="--c: <?= $colores[$id] ?>"><?= $e($nombre) ?></button>
            <?php endforeach; ?>
        </div>
    </header>

    <?php if ($proxima): ?>
        <section class="proxima" style="--c: <?= $colores[$proxima['id_curso']] ?>">
            <span><?= $proxima['inicio'] <= $ahora ? 'En curso ahora' : 'Próxima clase' ?></span>
            <strong><?= $e($proxima['nombre_curso']) ?></strong>
            <span><?= ucfirst($proxima['dia']) ?>, <?= $proxima['inicio']->format('g:i a') ?></span>
        </section>
    <?php endif; ?>

    <div class="semana">
        <?php foreach ($semana as $dia => $lista): ?>
            <section class="dia <?= $dia === $hoy ? 'hoy' : '' ?> <?= $lista ? '' : 'vacio' ?>">
                <h3><?= $dias[$dia] ?></h3>
                <?php if (!$lista): ?><p class="libre">Sin clases</p><?php endif; ?>
                <?php foreach ($lista as $c): ?>
                    <article class="clase" data-curso="<?= (int) $c['id_curso'] ?>" style="--c: <?= $colores[$c['id_curso']] ?>">
                        <small><?= date('g:i a', strtotime($c['hora_clase'])) ?> – <?= date('g:i a', strtotime($c['hora_clase'] . ' +1 hour')) ?></small><?= $e($c['nombre_curso']) ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    </div>
</main>
<script>
(() => {
    const botones = document.querySelectorAll('.filtros button');
    botones.forEach(boton => boton.addEventListener('click', () => {
        const curso = boton.dataset.curso;
        botones.forEach(b => b.setAttribute('aria-pressed', b === boton));
        document.querySelectorAll('.clase').forEach(c => c.classList.toggle('apagada', curso !== '' && c.dataset.curso !== curso));
    }));
})();
</script>
</body>
</html>