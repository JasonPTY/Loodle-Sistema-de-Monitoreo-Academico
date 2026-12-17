<?php
session_start();
require_once __DIR__ . '/../../app/core/auth/auth.php';
Auth::checkRole(2);
if (!isset($_SESSION['cedula'])) {
    header("Location: /AsistenciaVirtual-UTP/View/login.php");
    exit();
}

require_once __DIR__ . '/../../app/modules/students/studentsRepository.php';

$repo   = new StudentsRepository();
$clases = $repo->getClasesByEstudiante($_SESSION['cedula']);

// 0 = lunes ... 6 = domingo (con y sin tilde)
$mapDias = ['lunes' => 0, 'martes' => 1, 'miércoles' => 2, 'miercoles' => 2, 'jueves' => 3,
    'viernes' => 4, 'sábado' => 5, 'sabado' => 5, 'domingo' => 6];

// Un color fijo por curso
$paleta = ['#2E86C1', '#27AE60', '#E67E22', '#8E44AD', '#16A085', '#C0392B', '#B7950B', '#2C3E50'];
$ids = array_values(array_unique(array_map(fn($c) => (int) $c['id_curso'], $clases)));
sort($ids);
$colores = [];
foreach ($ids as $i => $id) {
    $colores[$id] = $paleta[$i % count($paleta)];
}

$eventos = array_map(fn($c) => [
    'titulo' => $c['nombre_curso'],
    'dia'    => $mapDias[mb_strtolower(trim($c['dia_semana']))] ?? 0,
    'hora'   => substr($c['hora_clase'], 0, 5),
    'color'  => $colores[(int) $c['id_curso']],
], $clases);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loodle | Mis clases</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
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
        .horario { max-width: 1440px; margin: auto; background: #fff; border-radius: 14px; box-shadow: 0 4px 16px rgba(30, 45, 60, .07); padding: 18px; }
        header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; }
        h2 { font-size: 1.25rem; }
        nav { display: flex; gap: 6px; }
        button { min-width: 42px; height: 40px; padding: 0 14px; border: 0; border-radius: 10px; background: var(--soft); color: var(--text); font: inherit; font-weight: 600; cursor: pointer; }
        button:hover { background: #e5eef1; }
        button:focus-visible { outline: 3px solid var(--teal); outline-offset: 2px; }

        .semana { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 8px; }
        .dia { background: var(--soft); border-radius: 12px; padding: 8px; min-height: 260px; }
        .dia h3 { text-align: center; font-size: .95rem; font-weight: 600; padding: 6px; margin-bottom: 8px; border-radius: 8px; }
        .dia.hoy h3 { background: var(--navy); color: #fff; }
        .clase { background: #fff; border-left: 4px solid var(--c); border-radius: 8px; padding: 9px 10px; margin-bottom: 8px; overflow-wrap: anywhere; }
        .clase time { display: block; font-size: .8rem; color: var(--muted); }
        .clase strong { display: block; font-size: .9rem; line-height: 1.3; }
        .clase em { display: inline-block; margin-top: 4px; font-style: normal; font-size: .75rem; font-weight: 700; color: var(--teal); }
        .clase.pasada { opacity: .65; }
        .clase.activa { box-shadow: 0 0 0 2px var(--c); }
        .libre { text-align: center; color: var(--muted); font-size: .82rem; }

        /* Tablet y celular: lista por día */
        @media (max-width: 900px) {
            body { padding: 14px 10px; }
            .horario { padding: 14px; }
            header { justify-content: center; text-align: center; }
            .semana { grid-template-columns: minmax(0, 1fr); }
            .dia { min-height: 0; }
            .dia.vacio:not(.hoy) { display: none; }
            .dia h3 { text-align: left; padding: 6px 10px; }
            .clase { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; padding: 12px; }
            .clase time { width: 82px; }
            .clase strong { flex: 1; min-width: 150px; }
            .clase em { margin: 0; }
        }
    </style>
</head>
<body>
<main class="horario">
    <header>
        <h2 id="titulo" aria-live="polite"></h2>
        <nav aria-label="Cambiar semana">
            <button type="button" id="antes" aria-label="Semana anterior"><i class="fa-solid fa-chevron-left"></i></button>
            <button type="button" id="hoy">Hoy</button>
            <button type="button" id="despues" aria-label="Semana siguiente"><i class="fa-solid fa-chevron-right"></i></button>
        </nav>
    </header>
    <div class="semana" id="semana"></div>
</main>

<script>
(() => {
    const EVENTOS = <?= json_encode($eventos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const DIAS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    const $ = id => document.getElementById(id);
    let desfase = 0;

    function el(tag, cls, texto) {
        const n = document.createElement(tag);
        if (cls) n.className = cls;
        if (texto) n.textContent = texto;
        return n;
    }

    function render() {
        const ahora = new Date();
        const lunes = new Date(ahora.getFullYear(), ahora.getMonth(), ahora.getDate() - (ahora.getDay() + 6) % 7 + desfase * 7);
        const fecha = (dia, h = 0, m = 0) => new Date(lunes.getFullYear(), lunes.getMonth(), lunes.getDate() + dia, h, m);
        const lista = EVENTOS.map(e => {
            const [h, m] = e.hora.split(':').map(Number);
            const ini = fecha(e.dia, h, m);
            return { ...e, ini, fin: new Date(ini.getTime() + 3600000) };
        }).sort((a, b) => a.ini - b.ini);

        // Próxima clase: el horario se repite cada semana
        const siguientes = EVENTOS.map(e => {
            const [h, m] = e.hora.split(':').map(Number);
            const d = new Date(ahora.getFullYear(), ahora.getMonth(), ahora.getDate() + (e.dia - (ahora.getDay() + 6) % 7 + 7) % 7, h, m);
            if (d <= ahora) d.setDate(d.getDate() + 7);
            return d.getTime();
        });
        const proxima = Math.min(...siguientes);

        const a = fecha(0), b = fecha(6);
        $('titulo').textContent = a.getDate() + (a.getMonth() === b.getMonth() ? '' : ' ' + MESES[a.getMonth()]) +
            ' – ' + b.getDate() + ' ' + MESES[b.getMonth()] + ' ' + b.getFullYear();

        const hora = d => d.toLocaleTimeString('es-PA', { hour: 'numeric', minute: '2-digit', hour12: true });

        $('semana').replaceChildren(...DIAS.map((nombre, i) => {
            const delDia = lista.filter(c => c.dia === i);
            const esHoy = fecha(i).toDateString() === ahora.toDateString();
            const col = el('section', 'dia' + (esHoy ? ' hoy' : '') + (delDia.length ? '' : ' vacio'));
            col.append(el('h3', '', nombre + ' ' + fecha(i).getDate()));
            if (!delDia.length) col.append(el('p', 'libre', 'Sin clases'));
            delDia.forEach(c => {
                const activa = ahora >= c.ini && ahora < c.fin;
                const card = el('article', 'clase' + (c.fin <= ahora ? ' pasada' : '') + (activa ? ' activa' : ''));
                card.style.setProperty('--c', c.color);
                card.append(el('time', '', hora(c.ini)), el('strong', '', c.titulo));
                if (activa || c.ini.getTime() === proxima) card.append(el('em', '', activa ? 'En curso' : 'Próxima'));
                col.append(card);
            });
            return col;
        }));
    }

    $('antes').onclick = () => { desfase--; render(); };
    $('despues').onclick = () => { desfase++; render(); };
    $('hoy').onclick = () => { desfase = 0; render(); };
    setInterval(render, 60000);
    render();
})();
</script>
</body>
</html>