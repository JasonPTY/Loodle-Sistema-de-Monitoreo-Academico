<?php
/*
 * estudiante_modal.php
 * Todo lo visual de las acciones del módulo Estudiantes: estilos, modales y su JS.
 * Se incluye desde estudiantes.php DESPUÉS de bootstrap.bundle.js:
 *     <?php require __DIR__ . '/estudiante_modal.php'; ?>
 *
 *  - Ver perfil            → solo visualizar: datos del estudiante + notificaciones que ya se le enviaron.
 *  - Consultar rendimiento → solo visualizar: asistencia general y por curso.
 *  - Notificar rendimiento → única acción: redactar y enviar.
 *
 * Funciones globales: abrirPerfil(tr), abrirRendimiento(tr), abrirNotificacion([tr, ...]).
 * Cada <tr> trae data-: cedula, nombre, correo, grupo, curso, pct, nivel, estado.
 * Los datos de perfil/rendimiento se piden a estudiantes.php (accion=detalle_estudiante).
 */
?>
<style>
    /* ================= Barra de selección ================= */
    .selection-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        background: #fff;
        border-left: 4px solid #3498db;
        border-radius: 10px;
        padding: .75rem 1.25rem;
        margin-bottom: 1rem;
        box-shadow: 0 2px 6px rgba(0, 0, 0, .08);
    }

    .selection-bar.d-none {
        display: none !important;
    }

    .table .form-check-input {
        cursor: pointer;
    }

    /* ================= Botón y menú de acciones ================= */
    .btn-actions {
        display: inline-flex;
        align-items: center;
        gap: .5rem;
        padding: .45rem 1rem;
        font-family: inherit;
        font-size: .85rem;
        font-weight: 600;
        line-height: 1;
        color: #2c3e50;
        background: #fff;
        border: 1px solid #cfd8dc;
        border-radius: 999px;
        cursor: pointer;
        transition: all .2s ease;
    }

    .btn-actions i {
        font-size: .65rem;
        transition: transform .2s ease;
    }

    .btn-actions:hover,
    .btn-actions.show {
        color: #fff;
        background: #2c3e50;
        border-color: #2c3e50;
    }

    .btn-actions.show i {
        transform: rotate(180deg);
    }

    .actions-menu {
        min-width: 290px;
        padding: .5rem;
        border: 0;
        border-radius: 14px;
        box-shadow: 0 12px 32px rgba(44, 62, 80, .2);
    }

    .actions-menu .actions-header {
        padding: .4rem .75rem .6rem;
        margin-bottom: .25rem;
        font-size: .72rem;
        font-weight: 700;
        letter-spacing: .05em;
        text-transform: uppercase;
        text-align: left;
        color: #7f8c8d;
        border-bottom: 1px solid #ecf0f1;
    }

    .actions-menu .dropdown-divider {
        margin: .35rem .5rem;
    }

    .actions-menu .action-item {
        display: flex;
        align-items: center;
        gap: .85rem;
        width: 100%;
        padding: .6rem .75rem;
        border-radius: 10px;
        white-space: normal;
        text-align: left;
    }

    .actions-menu .action-item:hover,
    .actions-menu .action-item:focus {
        background: #f1f4f6;
    }

    .action-icon {
        flex: 0 0 40px;
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 12px;
        font-size: 1rem;
    }

    .icon-profile {
        color: #2471a3;
        background: rgba(52, 152, 219, .15);
    }

    .icon-performance {
        color: #1e8449;
        background: rgba(39, 174, 96, .15);
    }

    .icon-notify {
        color: #b9770e;
        background: rgba(241, 196, 15, .25);
    }

    .action-text {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 2px;
        line-height: 1.15;
    }

    .action-text strong {
        font-size: .92rem;
        font-weight: 600;
        color: #2c3e50;
    }

    .action-text small {
        font-size: .76rem;
        color: #7f8c8d;
    }

    /* ================= Modales (compactos, anchos y sin scroll) ================= */
    .modal-dialog.sm-w-md {
        max-width: 780px;
    }

    .modal-dialog.sm-w-lg {
        max-width: 880px;
    }

    .sm-modal {
        border: 0;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 16px 40px rgba(0, 0, 0, .25);
    }

    .sm-header {
        display: flex;
        align-items: center;
        gap: .85rem;
        padding: .85rem 1.25rem;
        color: #fff;
        background: linear-gradient(135deg, #2c3e50, #34495e);
    }

    .sm-avatar {
        flex: 0 0 44px;
        width: 44px;
        height: 44px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        font-weight: 700;
        color: #fff;
        background: rgba(255, 255, 255, .15);
        border: 2px solid rgba(255, 255, 255, .45);
        border-radius: 50%;
    }

    .sm-avatar.sm-avatar-icon {
        font-size: 1.05rem;
    }

    .sm-heading {
        flex: 1;
        min-width: 0;
    }

    .sm-title {
        margin: 0;
        font-size: 1.05rem;
        font-weight: 600;
    }

    .sm-sub {
        font-size: .8rem;
        opacity: .75;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .sm-body {
        padding: 1rem 1.25rem;
    }

    .sm-footer {
        display: flex;
        justify-content: flex-end;
        gap: .5rem;
        padding: .65rem 1.25rem;
        background: #f8f9fa;
        border-top: 1px solid #ecf0f1;
    }

    .sm-section {
        display: flex;
        align-items: center;
        gap: .75rem;
        margin: .9rem 0 .5rem;
        font-size: .7rem;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #7f8c8d;
    }

    .sm-section::after {
        content: "";
        flex: 1;
        height: 1px;
        background: #e5e8ea;
    }

    .sm-section:first-child {
        margin-top: 0;
    }

    /* Dos columnas: datos a la izquierda, notificaciones a la derecha */
    .sm-cols {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0 1.5rem;
    }

    .sm-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: .5rem;
    }

    .sm-field {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: .1rem;
        padding: .45rem .75rem;
        background: #f6f8fa;
        border-radius: 10px;
        min-width: 0;
    }

    .sm-label {
        font-size: .66rem;
        font-weight: 600;
        letter-spacing: .04em;
        text-transform: uppercase;
        color: #7f8c8d;
    }

    .sm-value {
        font-size: .9rem;
        font-weight: 600;
        color: #2c3e50;
        word-break: break-word;
    }

    .sm-chips {
        display: flex;
        flex-wrap: wrap;
        gap: .35rem;
    }

    .sm-chip {
        padding: .2rem .65rem;
        font-size: .78rem;
        font-weight: 500;
        color: #2471a3;
        background: rgba(52, 152, 219, .12);
        border-radius: 999px;
    }

    .sm-empty {
        padding: .6rem .9rem;
        font-size: .85rem;
        color: #7f8c8d;
        background: #f6f8fa;
        border-radius: 10px;
        text-align: center;
    }

    /* Notificaciones previas */
    .sm-notif {
        display: flex;
        align-items: center;
        gap: .7rem;
        padding: .45rem 0;
        border-bottom: 1px solid #f0f2f4;
    }

    .sm-notif:last-child {
        border-bottom: 0;
    }

    .sm-notif-icon {
        flex: 0 0 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #2471a3;
        background: rgba(52, 152, 219, .12);
        border-radius: 9px;
    }

    .sm-notif-text {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        line-height: 1.2;
    }

    .sm-notif-text strong {
        font-size: .85rem;
        color: #2c3e50;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .sm-notif-text small {
        font-size: .75rem;
        color: #7f8c8d;
    }

    .sm-notif-badges {
        display: flex;
        gap: .25rem;
    }

    /* Rendimiento */
    .sm-stats {
        display: grid;
        grid-template-columns: 1.4fr 1fr 1fr 1fr;
        gap: .6rem;
    }

    .sm-stat {
        display: flex;
        flex-direction: column;
        gap: .1rem;
        padding: .6rem .85rem;
        background: #f6f8fa;
        border-radius: 12px;
        border-top: 4px solid #cfd8dc;
    }

    .sm-stat strong {
        font-size: 1.4rem;
        line-height: 1.1;
        color: #2c3e50;
    }

    .sm-stat span {
        font-size: .68rem;
        font-weight: 600;
        letter-spacing: .04em;
        text-transform: uppercase;
        color: #7f8c8d;
    }

    .sm-stat em {
        font-size: .75rem;
        font-style: normal;
        font-weight: 600;
    }

    .sm-stat.lvl-critico {
        border-top-color: #dc3545;
    }

    .sm-stat.lvl-riesgo {
        border-top-color: #ffc107;
    }

    .sm-stat.lvl-aldia {
        border-top-color: #28a745;
    }

    .sm-stat.st-presente {
        border-top-color: #28a745;
    }

    .sm-stat.st-ausente {
        border-top-color: #dc3545;
    }

    .sm-stat.st-tardanza {
        border-top-color: #ffc107;
    }

    /* Cursos en cuadrícula de dos columnas */
    .sm-courses {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: .6rem;
    }

    .sm-course {
        padding: .55rem .8rem;
        background: #f6f8fa;
        border-radius: 10px;
        min-width: 0;
    }

    .sm-course-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        margin-bottom: .35rem;
    }

    .sm-course-top strong {
        font-size: .88rem;
        color: #2c3e50;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .sm-bar {
        height: 7px;
        background: #e1e5e8;
        border-radius: 999px;
        overflow: hidden;
    }

    .sm-bar-fill {
        height: 100%;
        border-radius: 999px;
        transition: width .4s ease;
    }

    .sm-meta {
        display: block;
        margin-top: .3rem;
        font-size: .72rem;
        color: #7f8c8d;
    }

    .sm-legend {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem;
        margin-top: .7rem;
        font-size: .74rem;
        color: #7f8c8d;
    }

    .sm-legend span::before {
        content: "";
        display: inline-block;
        width: 9px;
        height: 9px;
        margin-right: .35rem;
        border-radius: 50%;
        background: var(--dot);
    }

    /* Estados de carga / error */
    .sm-state {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: .75rem;
        padding: 1.75rem 1rem;
        color: #7f8c8d;
    }

    .sm-state.sm-error {
        flex-direction: column;
        text-align: center;
        color: #c0392b;
    }

    .sm-state.sm-error i {
        font-size: 1.5rem;
    }

    /* Notificar */
    .recipient-list {
        max-height: 64px;
        overflow-y: auto;
        padding: .4rem .5rem;
        border: 1px solid #dee2e6;
        border-radius: 10px;
        background: #f8f9fa;
    }

    .recipient-list .badge {
        color: #2c3e50;
        font-weight: 500;
    }

    .recipient-chip {
        display: inline-flex;
        align-items: center;
    }

    .chip-x {
        margin-left: .4rem;
        padding: 0;
        border: 0;
        background: transparent;
        color: #95a5a6;
        font-size: .7rem;
        line-height: 1;
        cursor: pointer;
    }

    .chip-x:hover {
        color: #dc3545;
    }

    #formularioNotificar .form-label {
        margin-bottom: .25rem;
        font-size: .88rem;
    }

    /* Pestañas por nivel (notificar a varios) */
    .sm-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: .4rem;
        margin-bottom: .5rem;
    }

    .sm-tab {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        padding: .25rem .8rem;
        font-size: .78rem;
        font-weight: 600;
        color: #2c3e50;
        background: #fff;
        border: 1px solid #cfd8dc;
        border-radius: 999px;
        cursor: pointer;
        transition: all .15s ease;
    }

    .sm-tab::before {
        content: "";
        width: 9px;
        height: 9px;
        border-radius: 50%;
        background: var(--dot);
    }

    .sm-tab.active {
        color: #fff;
        background: #2c3e50;
        border-color: #2c3e50;
    }

    @media (max-width: 768px) {

        .sm-cols,
        .sm-courses {
            grid-template-columns: 1fr;
        }

        .sm-cols>div+div .sm-section:first-child {
            margin-top: .9rem;
        }
    }

    @media (max-width: 576px) {
        .sm-stats {
            grid-template-columns: 1fr 1fr;
        }

        .sm-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<!-- ============ Modal: Ver perfil (solo visualizar) ============ -->
<div class="modal fade" id="perfilModal" tabindex="-1" aria-labelledby="perfilModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered sm-w-md">
        <div class="modal-content sm-modal">
            <div class="sm-header">
                <div class="sm-avatar" id="perfilAvatar">?</div>
                <div class="sm-heading">
                    <h5 class="sm-title" id="perfilModalLabel">Perfil del estudiante</h5>
                    <div class="sm-sub" id="perfilSub"></div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="sm-body" id="perfilBody"></div>
            <div class="sm-footer">
                <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ============ Modal: Consultar rendimiento (solo visualizar) ============ -->
<div class="modal fade" id="rendimientoModal" tabindex="-1" aria-labelledby="rendimientoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered sm-w-lg">
        <div class="modal-content sm-modal">
            <div class="sm-header">
                <div class="sm-avatar sm-avatar-icon"><i class="fa-solid fa-chart-line"></i></div>
                <div class="sm-heading">
                    <h5 class="sm-title" id="rendimientoModalLabel">Rendimiento</h5>
                    <div class="sm-sub" id="rendSub"></div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="sm-body" id="rendBody"></div>
            <div class="sm-footer">
                <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ============ Modal: Notificar rendimiento (individual o múltiple) ============ -->
<div class="modal fade" id="notificarModal" tabindex="-1" aria-labelledby="notificarModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered sm-w-md">
        <div class="modal-content sm-modal">
            <form id="formularioNotificar" method="POST">
                <div class="sm-header">
                    <div class="sm-avatar sm-avatar-icon"><i class="fa-solid fa-bell"></i></div>
                    <div class="sm-heading">
                        <h5 class="sm-title" id="notificarModalLabel">Notificar rendimiento</h5>
                        <div class="sm-sub" id="notifSub"></div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="sm-body">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES) ?>">
                    <input type="hidden" name="accion" value="notificar_rendimiento">
                    <input type="hidden" name="urgente_modo" id="notifUrgenteModo" value="">

                    <div class="mb-2">
                        <label class="form-label fw-bold">Destinatarios</label>
                        <div id="notifDestinatarios" class="recipient-list"></div>
                    </div>

                    <div class="row g-2 mb-2 align-items-end">
                        <div class="col-md-8">
                            <label for="notifAsunto" class="form-label fw-bold">Asunto</label>
                            <input type="text" class="form-control form-control-sm" id="notifAsunto" name="asunto" maxlength="255" required>
                        </div>
                        <div class="col-md-4">
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="checkbox" id="notifUrgente" name="urgente" value="1">
                                <label class="form-check-label" for="notifUrgente" id="notifUrgenteLabel">Marcar como urgente</label>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="notifMensaje" class="form-label fw-bold">Mensaje</label>
                        <div class="sm-tabs d-none" id="notifTabs"></div>
                        <textarea class="form-control form-control-sm" id="notifMensaje" name="mensaje" rows="5" style="resize:none" required></textarea>
                        <div class="form-text" id="notifAyuda"></div>
                    </div>
                </div>

                <div class="sm-footer">
                    <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-paper-plane"></i> Enviar notificación
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    (function() {
        const perfilModal = new bootstrap.Modal(document.getElementById('perfilModal'));
        const rendModal = new bootstrap.Modal(document.getElementById('rendimientoModal'));
        const notifModal = new bootstrap.Modal(document.getElementById('notificarModal'));

        const notifForm = document.getElementById('formularioNotificar');
        const csrf = notifForm.querySelector('input[name="csrf_token"]').value;
        const cache = new Map();

        const NIVELES = {
            critico: { etiqueta: 'Crítico', clase: 'bg-danger', color: '#dc3545' },
            riesgo: { etiqueta: 'En riesgo', clase: 'bg-warning', color: '#ffc107' },
            aldia: { etiqueta: 'Al día', clase: 'bg-success', color: '#28a745' }
        };

        // Mismos umbrales que los colores de la tabla
        function nivelDe(pct) {
            if (pct === null || pct === undefined) return null;
            return pct > 80 ? 'aldia' : (pct < 50 ? 'critico' : 'riesgo');
        }

        function claseEstado(estado) {
            if (estado === 'Activo') return 'bg-success';
            if (estado === 'Retirado') return 'bg-danger';
            return 'bg-warning';
        }

        function el(tag, cls, text) {
            const n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text !== undefined && text !== null) n.textContent = text;
            return n;
        }

        function iniciales(nombre) {
            const p = (nombre || '').trim().split(/\s+/);
            return ((p[0] || '?')[0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase();
        }

        function fecha(s) {
            const d = new Date(String(s).replace(' ', 'T'));
            return isNaN(d) ? '' : d.toLocaleDateString('es-PA', { day: '2-digit', month: 'short', year: 'numeric' });
        }

        function cargando(body) {
            body.replaceChildren();
            const w = el('div', 'sm-state');
            w.append(el('div', 'spinner-border spinner-border-sm text-primary'), el('span', null, 'Cargando información…'));
            body.append(w);
        }

        function errorEn(body, msg) {
            body.replaceChildren();
            const w = el('div', 'sm-state sm-error');
            w.append(el('i', 'fa-solid fa-triangle-exclamation'), el('span', null, msg));
            body.append(w);
        }

        async function cargarDetalle(cedula) {
            if (cache.has(cedula)) return cache.get(cedula);
            const fd = new FormData();
            fd.append('csrf_token', csrf);
            fd.append('accion', 'detalle_estudiante');
            fd.append('cedula', cedula);
            let data;
            try {
                const r = await fetch(window.location.href, { method: 'POST', body: fd });
                data = await r.json();
            } catch (e) {
                throw new Error('Error al procesar la solicitud.');
            }
            if (data.status !== 'success') throw new Error(data.message || 'No se pudo cargar la información.');
            cache.set(cedula, data.data);
            return data.data;
        }

        function campo(grid, etiqueta, valor) {
            const f = el('div', 'sm-field');
            f.append(el('span', 'sm-label', etiqueta));
            if (valor instanceof Node) f.append(valor);
            else f.append(el('span', 'sm-value', valor || '—'));
            grid.append(f);
        }

        // ================= Ver perfil =================
        let tokPerfil = 0;
        window.abrirPerfil = function(tr) {
            const d = tr.dataset;
            const body = document.getElementById('perfilBody');
            const tok = ++tokPerfil;

            document.getElementById('perfilAvatar').textContent = iniciales(d.nombre);
            document.getElementById('perfilModalLabel').textContent = d.nombre || 'Perfil del estudiante';
            document.getElementById('perfilSub').textContent = d.correo || '';
            cargando(body);
            perfilModal.show();

            if (!d.cedula) {
                return errorEn(body, 'No se pudo identificar la cédula de este estudiante.');
            }

            cargarDetalle(d.cedula)
                .then(det => { if (tok === tokPerfil) renderPerfil(body, det); })
                .catch(err => { if (tok === tokPerfil) errorEn(body, err.message); });
        };

        function renderPerfil(body, det) {
            const p = det.perfil;
            body.replaceChildren();

            const cols = el('div', 'sm-cols');
            const izq = el('div');
            const der = el('div');

            // Columna izquierda: datos y cursos
            izq.append(el('div', 'sm-section', 'Datos del estudiante'));
            const grid = el('div', 'sm-grid');
            campo(grid, 'Cédula', p.cedula);
            campo(grid, 'Grupo', p.nombre_grupo || p.id_grupo);
            campo(grid, 'Carrera', p.nombre_carrera);
            campo(grid, 'Estado de cuenta', el('span', 'badge ' + claseEstado(p.estado_academico), p.estado_academico || '—'));
            izq.append(grid);

            izq.append(el('div', 'sm-section', 'Cursos en común'));
            if (det.cursos.length) {
                const chips = el('div', 'sm-chips');
                det.cursos.forEach(c => chips.append(el('span', 'sm-chip', c.nombre_curso)));
                izq.append(chips);
            } else {
                izq.append(el('div', 'sm-empty', 'Sin cursos asignados.'));
            }

            // Columna derecha: últimas 3 notificaciones
            der.append(el('div', 'sm-section', 'Últimas notificaciones'));
            if (det.notificaciones.length) {
                det.notificaciones.slice(0, 3).forEach(n => {
                    const it = el('div', 'sm-notif');
                    const ic = el('div', 'sm-notif-icon');
                    ic.append(el('i', 'fa-regular fa-envelope'));
                    const tx = el('div', 'sm-notif-text');
                    tx.append(el('strong', null, n.asunto), el('small', null, fecha(n.fecha_envio)));
                    const bd = el('div', 'sm-notif-badges');
                    if (Number(n.es_urgente) === 1) bd.append(el('span', 'badge bg-danger', 'Urgente'));
                    bd.append(n.estado === 'no_leida' ? el('span', 'badge bg-warning', 'No leída') : el('span', 'badge bg-success', 'Leída'));
                    it.append(ic, tx, bd);
                    der.append(it);
                });
            } else {
                der.append(el('div', 'sm-empty', 'No tiene notificaciones.'));
            }

            cols.append(izq, der);
            body.append(cols);
        }

        // ================= Consultar rendimiento =================
        let tokRend = 0;
        window.abrirRendimiento = function(tr) {
            const d = tr.dataset;
            const body = document.getElementById('rendBody');
            const tok = ++tokRend;

            document.getElementById('rendSub').textContent = d.nombre || '';
            cargando(body);
            rendModal.show();

            if (!d.cedula) {
                return errorEn(body, 'No se pudo identificar la cédula de este estudiante.');
            }

            cargarDetalle(d.cedula)
                .then(det => { if (tok === tokRend) renderRendimiento(body, det); })
                .catch(err => { if (tok === tokRend) errorEn(body, err.message); });
        };

        function stat(cls, etiqueta, valor, extra) {
            const s = el('div', 'sm-stat ' + cls);
            s.append(el('span', null, etiqueta), el('strong', null, valor));
            if (extra) s.append(extra);
            return s;
        }

        function renderRendimiento(body, det) {
            const r = det.resumen;
            const nv = nivelDe(r.pct);
            body.replaceChildren();

            body.append(el('div', 'sm-section', 'Resumen de asistencia'));
            const stats = el('div', 'sm-stats');
            let extra = null;
            if (nv) {
                extra = el('em', null, NIVELES[nv].etiqueta);
                extra.style.color = NIVELES[nv].color;
            }
            stats.append(
                stat('lvl-' + (nv || ''), 'Asistencia general', r.pct === null ? '—' : r.pct.toFixed(2) + '%', extra),
                stat('st-presente', 'Presentes', String(r.presentes)),
                stat('st-ausente', 'Ausencias', String(r.ausentes)),
                stat('st-tardanza', 'Tardanzas', String(r.tardanzas))
            );
            body.append(stats);

            body.append(el('div', 'sm-section', 'Por curso'));
            if (r.total === 0) {
                body.append(el('div', 'sm-empty', 'Todavía no hay sesiones de asistencia registradas para este estudiante.'));
            }

            // Primero los cursos con peor asistencia: son los que requieren seguimiento
            const lista = el('div', 'sm-courses');
            const cursos = det.cursos.slice().sort((a, b) => (a.pct === null) - (b.pct === null) || (a.pct ?? 0) - (b.pct ?? 0));
            cursos.forEach(c => {
                const cn = nivelDe(c.pct);
                const row = el('div', 'sm-course');
                const top = el('div', 'sm-course-top');
                const nombre = el('strong', null, c.nombre_curso);
                nombre.title = c.nombre_curso;
                top.append(nombre);
                top.append(c.pct === null ? el('span', 'badge bg-secondary', 'Sin sesiones') : el('span', 'badge ' + NIVELES[cn].clase, c.pct.toFixed(2) + '%'));

                const bar = el('div', 'sm-bar');
                const fill = el('div', 'sm-bar-fill ' + (cn ? NIVELES[cn].clase : ''));
                fill.style.width = (c.pct || 0) + '%';
                bar.append(fill);

                row.append(top, bar, el('small', 'sm-meta',
                    c.presentes + ' pres. · ' + c.ausentes + ' aus. · ' + c.tardanzas + ' tard. · ' + c.total + ' sesiones'));
                lista.append(row);
            });
            body.append(lista);

            const lg = el('div', 'sm-legend');
            [['Crítico (< 50%)', '#dc3545'], ['En riesgo (50–80%)', '#ffc107'], ['Al día (> 80%)', '#28a745']].forEach(([t, c]) => {
                const s = el('span', null, t);
                s.style.setProperty('--dot', c);
                lg.append(s);
            });
            body.append(lg);
        }

        // ================= Notificar rendimiento =================
        const notifMsg = document.getElementById('notifMensaje');
        const notifAsunto = document.getElementById('notifAsunto');
        const notifDest = document.getElementById('notifDestinatarios');
        const notifAyuda = document.getElementById('notifAyuda');
        const notifUrgente = document.getElementById('notifUrgente');
        const notifUrgenteLabel = document.getElementById('notifUrgenteLabel');
        const notifUrgenteModo = document.getElementById('notifUrgenteModo');
        const notifTabs = document.getElementById('notifTabs');

        // Un texto base por nivel de asistencia
        const PLANTILLAS = {
            critico: (n, p) => 'Estimado/a ' + n + ':\n\n' +
                'Le escribo porque su porcentaje de asistencia general actual es de ' + p + '%, un nivel crítico ' +
                'que pone en riesgo su aprobación. Es importante que se comunique conmigo lo antes posible ' +
                'para revisar su situación y buscar la forma de apoyarle.\n\nSaludos cordiales.',
            riesgo: (n, p) => 'Estimado/a ' + n + ':\n\n' +
                'Le escribo para informarle que su porcentaje de asistencia general actual es de ' + p + '%. ' +
                'Se encuentra en zona de riesgo, por lo que le invito a mejorar su asistencia en las próximas ' +
                'sesiones y a comunicarse conmigo si tiene alguna dificultad.\n\nSaludos cordiales.',
            aldia: (n, p) => 'Estimado/a ' + n + ':\n\n' +
                'Quiero reconocer su buena asistencia: su porcentaje general actual es de ' + p + '%. ' +
                'Le animo a mantener este ritmo.\n\nSaludos cordiales.'
        };
        const ORDEN = ['critico', 'riesgo', 'aldia'];
        const ETIQUETA = { critico: 'Crítico', riesgo: 'En riesgo', aldia: 'Al día' };
        const COLOR = { critico: '#dc3545', riesgo: '#ffc107', aldia: '#28a745' };

        let multi = false;
        let msgs = {};
        let nivelActual = null;
        let nivelesPresentes = [];
        let dest = [];

        function seleccionarTab(nivel) {
            if (nivelActual) msgs[nivelActual] = notifMsg.value;
            nivelActual = nivel;
            notifMsg.value = msgs[nivel] || '';
            notifTabs.querySelectorAll('.sm-tab').forEach(t => t.classList.toggle('active', t.dataset.nivel === nivel));
        }

        function limpiarHidden() {
            notifForm.querySelectorAll('input[name="cedulas[]"], input[name^="niveles["], input[name^="mensajes["]').forEach(i => i.remove());
        }

        function hidden(name, value) {
            const h = document.createElement('input');
            h.type = 'hidden';
            h.name = name;
            h.value = value;
            notifForm.append(h);
        }

        // Chips de destinatarios: con "x" para quitar mientras quede más de uno
        function renderDestinatarios() {
            notifDest.innerHTML = '';
            limpiarHidden();
            dest.forEach(tr => {
                const d = tr.dataset;
                const chip = el('span', 'badge text-bg-light border me-1 mb-1 recipient-chip', d.nombre + ' · ' + d.pct + '%');
                if (dest.length > 1) {
                    const x = el('button', 'chip-x');
                    x.type = 'button';
                    x.title = 'Quitar a ' + d.nombre;
                    x.setAttribute('aria-label', 'Quitar a ' + d.nombre);
                    x.append(el('i', 'fa-solid fa-xmark'));
                    x.addEventListener('click', () => quitar(tr));
                    chip.append(x);
                }
                notifDest.append(chip);
                hidden('cedulas[]', d.cedula);
                hidden('niveles[' + d.cedula + ']', d.nivel);
            });
        }

        function quitar(tr) {
            dest = dest.filter(x => x !== tr);
            // también se desmarca en la tabla
            const cb = tr.querySelector('.row-check');
            if (cb) cb.checked = false;
            if (typeof refreshSelection === 'function') refreshSelection();
            actualizar(false);
        }

        // Reconstruye el modal según los destinatarios que quedan
        function actualizar(primera) {
            const eraMulti = multi;
            if (eraMulti && nivelActual) msgs[nivelActual] = notifMsg.value;

            renderDestinatarios();

            // ---- Queda un solo estudiante: modo individual ----
            if (dest.length === 1) {
                const d = dest[0].dataset;
                const base = PLANTILLAS[d.nivel] || PLANTILLAS.riesgo;

                if (primera) {
                    notifMsg.value = base(d.nombre, d.pct);
                    notifUrgente.checked = d.nivel === 'critico';
                } else if (eraMulti) {
                    // conserva lo que el docente editó en la pestaña de ese nivel
                    const texto = msgs[d.nivel] || base('{nombre}', '{asistencia}');
                    notifMsg.value = texto.split('{nombre}').join(d.nombre).split('{asistencia}').join(d.pct);
                }

                multi = false;
                nivelActual = null;
                nivelesPresentes = [];
                notifTabs.innerHTML = '';
                notifTabs.classList.add('d-none');
                notifUrgenteModo.value = '';
                notifUrgenteLabel.textContent = 'Marcar como urgente';
                notifAyuda.textContent = 'Revisa y edita el mensaje antes de enviarlo.';
                document.getElementById('notifSub').textContent = d.nombre;
                return;
            }

            // ---- Varios estudiantes: una pestaña por nivel ----
            const conteo = { critico: 0, riesgo: 0, aldia: 0 };
            dest.forEach(tr => { if (conteo[tr.dataset.nivel] !== undefined) conteo[tr.dataset.nivel]++; });

            nivelesPresentes = ORDEN.filter(n => conteo[n] > 0);
            nivelesPresentes.forEach(n => {
                if (msgs[n] === undefined) msgs[n] = PLANTILLAS[n]('{nombre}', '{asistencia}');
            });
            if (!nivelesPresentes.includes(nivelActual)) nivelActual = null;
            multi = true;

            notifTabs.innerHTML = '';
            nivelesPresentes.forEach(n => {
                const t = el('button', 'sm-tab', ETIQUETA[n] + ' · ' + conteo[n]);
                t.type = 'button';
                t.dataset.nivel = n;
                t.style.setProperty('--dot', COLOR[n]);
                t.addEventListener('click', () => seleccionarTab(n));
                notifTabs.append(t);
            });
            notifTabs.classList.remove('d-none');
            seleccionarTab(nivelActual || nivelesPresentes[0]);

            notifUrgenteModo.value = 'criticos';
            notifUrgenteLabel.textContent = 'Marcar como urgente a los de nivel crítico';
            if (primera) notifUrgente.checked = conteo.critico > 0;
            else if (conteo.critico === 0) notifUrgente.checked = false;
            notifAyuda.textContent = 'Cada estudiante recibe el mensaje de su nivel (pestañas). {nombre} y {asistencia} se reemplazan por sus datos.';
            document.getElementById('notifSub').textContent = dest.length + ' estudiantes seleccionados';
        }

        window.abrirNotificacion = function(filas) {
            dest = filas.slice();
            msgs = {};
            nivelActual = null;
            nivelesPresentes = [];
            multi = false;
            notifAsunto.value = 'Seguimiento de asistencia';
            actualizar(true);
            notifModal.show();
        };

        notifForm.addEventListener('submit', function(e) {
            e.preventDefault();

            if (multi) {
                msgs[nivelActual] = notifMsg.value;
                const vacio = nivelesPresentes.find(n => !(msgs[n] || '').trim());
                if (vacio) {
                    seleccionarTab(vacio);
                    notifForm.reportValidity();
                    return;
                }
                notifForm.querySelectorAll('input[name^="mensajes["]').forEach(i => i.remove());
                nivelesPresentes.forEach(n => hidden('mensajes[' + n + ']', msgs[n]));
            }

            fetch(window.location.href, { method: 'POST', body: new FormData(this) })
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'success') {
                        notifModal.hide();
                        cache.clear(); // el historial de notificaciones cambió
                        if (typeof limpiarSeleccion === 'function') limpiarSeleccion();
                        mostrarModal('success', data.message);
                    } else {
                        mostrarModal('error', data.message || 'No se pudo enviar la notificación.');
                    }
                })
                .catch(() => mostrarModal('error', 'Error al procesar la solicitud.'));
        });
    })();
</script>