<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Loodle | Monitoreo y Control de Asistencia</title>
<meta name="description" content="Loodle es un SaaS en desarrollo que centraliza la gestión de asistencia y el seguimiento académico de las instituciones educativas en una sola plataforma web.">
<link rel="icon" href="/AsistenciaVirtual-UTP/public/assets/img/Logo-icono.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,500;12..96,700;12..96,800&display=swap" rel="stylesheet">
<style>
:root{--navy:#0a2342;--slate:#283442;--ink:#141c26;--muted:#586474;--line:#d9e0e8;--paper:#f4f6f9;--white:#fff;--wrap:1080px}
*{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth;scroll-padding-top:72px}
body{font-family:'Bricolage Grotesque',system-ui,sans-serif;color:var(--ink);background:var(--white);line-height:1.65;font-size:17px;overflow-x:hidden}
img{max-width:100%;display:block}
a{color:inherit}
:focus-visible{outline:3px solid #8fb8ff;outline-offset:3px}
.wrap{max-width:var(--wrap);margin:0 auto;padding:0 24px}
h1,h2,h3{color:var(--navy);line-height:1.1;letter-spacing:-.025em}
h2{font-size:clamp(1.9rem,4vw,2.8rem);font-weight:800;margin-bottom:14px}
.lede{color:var(--muted);max-width:58ch}
section{padding:88px 0}

/* Header */
.top{position:fixed;inset:0 0 auto 0;z-index:50;background:var(--white);border-bottom:1px solid var(--line);transition:box-shadow .2s}
.top.scrolled{box-shadow:0 2px 14px rgba(10,35,66,.12)}
.top .wrap{display:flex;align-items:center;justify-content:space-between;height:64px}
.brand{display:flex;align-items:center;gap:10px;color:var(--white);font-weight:800;font-size:1.2rem;text-decoration:none}
.brand img{height:32px}
.top .brand img{height:38px}
.menu{display:flex;gap:26px;align-items:center;list-style:none}
.menu a{color:var(--muted);text-decoration:none;font-size:.95rem;font-weight:500}
.menu a:hover{color:var(--navy)}
.menu .go{background:var(--navy);color:var(--white);padding:9px 18px;border-radius:8px;font-weight:700}
.menu .go:hover{background:var(--slate);color:var(--white)}
.burger{display:none;background:none;border:0;color:var(--navy);font:inherit;font-weight:700;padding:8px;cursor:pointer}

/* Botones */
.btn{display:inline-block;font:inherit;font-weight:700;text-decoration:none;padding:14px 26px;border-radius:8px;border:2px solid transparent;cursor:pointer}
.btn-light{background:var(--white);color:var(--navy)}
.btn-light:hover{background:var(--paper)}
.btn-line{border-color:rgba(255,255,255,.45);color:var(--white)}
.btn-line:hover{border-color:var(--white)}
.acts{display:flex;gap:12px;flex-wrap:wrap}

/* Hero */
.hero{background:var(--navy);color:var(--white);padding:136px 0 0}
.hero h1{color:var(--white);font-size:clamp(2.5rem,6vw,4.4rem);font-weight:800;max-width:17ch}
.hero p{color:rgba(255,255,255,.82);max-width:50ch;font-size:1.12rem;margin:24px 0 30px}
.hero small{display:block;margin-top:18px;color:rgba(255,255,255,.6);font-size:.88rem}
.hero-shot{margin-top:56px;margin-bottom:-110px;position:relative}

/* Marco de captura */
.frame{background:var(--slate);border-radius:12px;overflow:hidden;box-shadow:0 24px 60px rgba(5,15,30,.35)}
.frame-bar{height:30px;background:#1d2733;display:flex;align-items:center;gap:6px;padding:0 14px}
.frame-bar i{width:10px;height:10px;border-radius:50%;background:#4a5a6e}
.frame-body{position:relative;min-height:220px;display:grid;place-items:center;color:rgba(255,255,255,.55);font-size:.9rem;text-align:center}
.frame-body .ph{position:absolute;inset:0;display:grid;place-items:center;padding:16px}
.frame-body img{position:relative;z-index:1;display:block;width:100%;height:auto;background:var(--slate)}

/* Beneficios */
.benefits{padding-top:200px}
.ben-grid{margin-top:44px;display:grid;grid-template-columns:repeat(3,1fr);gap:40px}
.ben{border-top:2px solid var(--navy);padding-top:18px}
.ben h3{font-size:1.25rem;margin-bottom:8px}
.ben p{color:var(--muted)}

/* Qué incluye */
.incl{background:var(--paper)}
.incl-grid{margin-top:40px;display:grid;grid-template-columns:repeat(2,1fr);gap:0 56px}
.item{padding:20px 0;border-bottom:1px solid var(--line)}
.item:nth-child(-n+2){border-top:1px solid var(--line)}
.item h3{font-size:1.1rem;margin-bottom:4px}
.item p{color:var(--muted);font-size:.97rem}

/* Banda */
.band{background:var(--slate)}
.band h2{color:var(--white)}
.band p{color:rgba(255,255,255,.82);max-width:60ch}
.band p+p{margin-top:14px}

/* Recorrido */
.tour{margin-top:56px;display:grid;gap:80px}
.show{display:grid;grid-template-columns:1fr 1.5fr;gap:56px;align-items:center}
.show.rev{grid-template-columns:1.5fr 1fr}
.show.rev .show-text{order:2}
.show-text h3{font-size:1.6rem;margin-bottom:12px}
.show-text p{color:var(--muted);max-width:42ch}
.show .frame{box-shadow:0 14px 36px rgba(10,35,66,.2)}
.note{margin-top:56px;color:var(--muted);font-size:.9rem}

/* FAQ */
.faq{background:var(--paper)}
.faq-list{margin-top:36px;max-width:760px}
details{border-bottom:1px solid var(--line);padding:18px 0}
details:first-child{border-top:2px solid var(--navy)}
summary{cursor:pointer;font-weight:700;color:var(--navy);list-style:none;display:flex;justify-content:space-between;gap:16px}
summary::-webkit-details-marker{display:none}
summary::after{content:"+";font-size:1.4rem;line-height:1}
details[open] summary::after{content:"\2212"}
details p{margin-top:10px;color:var(--muted);max-width:60ch}

/* CTA */
.cta{background:var(--navy);text-align:center}
.cta h2{color:var(--white)}
.cta p{color:rgba(255,255,255,.82);max-width:50ch;margin:0 auto 30px}
.cta .acts{justify-content:center}
.cta .phone{margin-top:22px;color:rgba(255,255,255,.7);font-size:.95rem}
.cta .phone a{color:var(--white)}

/* Footer */
footer{background:#06172e;color:rgba(255,255,255,.7);padding:44px 0 26px;font-size:.95rem}
.foot{display:flex;justify-content:space-between;gap:32px;flex-wrap:wrap;padding-bottom:26px;border-bottom:1px solid rgba(255,255,255,.12)}
footer .brand{margin-bottom:8px}
footer a{text-decoration:none}
footer a:hover{color:var(--white)}
.contact{font-style:normal;display:grid;gap:4px;align-content:start}
.contact strong{color:var(--white)}
.copy{padding-top:20px;font-size:.85rem}

/* Responsive */
@media(max-width:900px){
  .ben-grid{grid-template-columns:1fr;gap:28px}
  .incl-grid{grid-template-columns:1fr}
  .item:nth-child(2){border-top:0}
  .hero-shot{margin-bottom:-70px}
  .benefits{padding-top:140px}
  .show,.show.rev{grid-template-columns:1fr;gap:24px}
  .show.rev .show-text{order:0}
  .tour{gap:56px}
}
@media(max-width:820px){
  .burger{display:block}
  .menu{display:none;position:absolute;top:64px;left:0;right:0;background:var(--white);border-bottom:1px solid var(--line);flex-direction:column;align-items:flex-start;gap:0;padding:8px 24px 20px}
  .menu.open{display:flex}
  .menu li{width:100%}
  .menu a{display:block;padding:12px 0}
  .menu .go{display:inline-block;margin-top:8px;padding:10px 18px}
  section{padding:68px 0}
  .hero{padding-top:108px}
}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}}
</style>
</head>
<body>

<header class="top" id="top">
  <div class="wrap">
    <a class="brand" href="#inicio" aria-label="Loodle, inicio"><img src="/AsistenciaVirtual-UTP/public/assets/img/Logo-loodle.png" alt="Loodle"></a>
    <button class="burger" id="burger" aria-expanded="false" aria-controls="menu">Menú</button>
    <ul class="menu" id="menu">
      <li><a href="#beneficios">Por qué Loodle</a></li>
      <li><a href="#incluye">Qué incluye</a></li>
      <li><a href="#recorrido">Recorrido</a></li>
      <li><a href="#preguntas">Preguntas</a></li>
      <li><a class="go" href="#contacto">Contacto</a></li>
    </ul>
  </div>
</header>

<main id="inicio">
  <div class="hero">
    <div class="wrap">
      <h1>La asistencia y el rendimiento académico, claros y en un solo lugar.</h1>
      <p>Loodle centraliza la gestión de asistencia y el seguimiento académico de tu institución en una sola plataforma web, facilitando la consulta, supervisión y análisis de la información estudiantil.</p>
      <div class="acts">
        <a class="btn btn-light" href="#contacto">Quiero saber más</a>
        <a class="btn btn-line" href="#recorrido">Ver la plataforma</a>
      </div>
      <small>Una plataforma SaaS en desarrollo, con una base funcional que sigue evolucionando</small>
      <div class="hero-shot">
        <div class="frame">
          <div class="frame-bar"><i></i><i></i><i></i></div>
          <div class="frame-body"><span class="ph">Dashboard de Loodle</span><img src="/AsistenciaVirtual-UTP/public/assets/img/Dashboard-vista.png" alt="Dashboard de Loodle" onerror="this.remove()"></div>
        </div>
      </div>
    </div>
  </div>

  <section class="benefits" id="beneficios">
    <div class="wrap">
      <h2>Menos dispersión, más claridad</h2>
      <p class="lede">Lo que cambia cuando la información académica deja de estar repartida.</p>
      <div class="ben-grid">
        <div class="ben"><h3>Una sola fuente de información</h3><p>La asistencia, el historial y los accesos viven en el mismo sistema, en lugar de repartirse entre distintas herramientas.</p></div>
        <div class="ben"><h3>Seguimiento continuo</h3><p>El historial y las alertas facilitan la identificación y el seguimiento de situaciones de asistencia que requieren atención.</p></div>
        <div class="ben"><h3>Datos listos para usar</h3><p>Los reportes ordenan lo registrado y la exportación permite llevarlo a otros procesos de la institución.</p></div>
      </div>
    </div>
  </section>

  <section class="incl" id="incluye">
    <div class="wrap">
      <h2>Lo que incluye</h2>
      <p class="lede">Lo esencial para el seguimiento académico.</p>
      <div class="incl-grid">
        <div class="item"><h3>Registro de asistencia</h3><p>Control de la asistencia de los estudiantes.</p></div>
        <div class="item"><h3>Historial académico</h3><p>Los datos registrados, disponibles a lo largo del tiempo.</p></div>
        <div class="item"><h3>Notificaciones y alertas</h3><p>Avisos sobre novedades de asistencia.</p></div>
        <div class="item"><h3>Reportes y estadísticas</h3><p>Tendencias de asistencia de un vistazo.</p></div>
        <div class="item"><h3>Exportación de datos</h3><p>Para usar la información en otros procesos.</p></div>
        <div class="item"><h3>Accesos por perfil</h3><p>Cada persona ve las herramientas que le corresponden.</p></div>
      </div>
    </div>
  </section>

  <section class="band">
    <div class="wrap">
      <h2>Una plataforma en desarrollo, con una base funcional</h2>
      <p>Las pantallas de esta página corresponden a la plataforma real. Loodle ya cuenta con funcionalidades operativas y continúa evolucionando hacia una solución integral de gestión y seguimiento académico.</p>
      <p>Si tu institución quiere conocer el proyecto y explorar sus posibilidades, conversemos.</p>
    </div>
  </section>

  <section id="recorrido">
    <div class="wrap">
      <h2>Conoce Loodle por dentro.</h2>
      <p class="lede">Capturas reales de la plataforma.</p>

      <div class="tour">
        <div class="show">
          <div class="show-text">
            <h3>Inicio de sesión</h3>
            <p>Acceso según el perfil de cada usuario.</p>
          </div>
          <div class="frame"><div class="frame-bar"><i></i><i></i><i></i></div>
            <div class="frame-body"><span class="ph">Inicio de sesión</span><img src="/AsistenciaVirtual-UTP/public/assets/img/login-vista.png" alt="Pantalla de inicio de sesión de Loodle" loading="lazy" onerror="this.remove()"></div></div>
        </div>

        <div class="show rev">
          <div class="show-text">
            <h3>Dashboard</h3>
            <p>La vista general al ingresar.</p>
          </div>
          <div class="frame"><div class="frame-bar"><i></i><i></i><i></i></div>
            <div class="frame-body"><span class="ph">Dashboard</span><img src="/AsistenciaVirtual-UTP/public/assets/img/Dashboard-vista.png" alt="Dashboard de Loodle" loading="lazy" onerror="this.remove()"></div></div>
        </div>

        <div class="show">
          <div class="show-text">
            <h3>Notificaciones</h3>
            <p>Avisos y alertas en un solo lugar.</p>
          </div>
          <div class="frame"><div class="frame-bar"><i></i><i></i><i></i></div>
            <div class="frame-body"><span class="ph">Notificaciones</span><img src="/AsistenciaVirtual-UTP/public/assets/img/notificaciones-vista.png" alt="Sección de notificaciones de Loodle" loading="lazy" onerror="this.remove()"></div></div>
        </div>

        <div class="show rev">
          <div class="show-text">
            <h3>Historial de asistencias</h3>
            <p>Los registros, a lo largo del tiempo.</p>
          </div>
          <div class="frame"><div class="frame-bar"><i></i><i></i><i></i></div>
            <div class="frame-body"><span class="ph">Historial de asistencias</span><img src="/AsistenciaVirtual-UTP/public/assets/img/historial-vista.png" alt="Historial de asistencias en Loodle" loading="lazy" onerror="this.remove()"></div></div>
        </div>

        <div class="show">
          <div class="show-text">
            <h3>Reportes</h3>
            <p>Tendencias y estadísticas.</p>
          </div>
          <div class="frame"><div class="frame-bar"><i></i><i></i><i></i></div>
            <div class="frame-body"><span class="ph">Reportes</span><img src="/AsistenciaVirtual-UTP/public/assets/img/reportes-vista.png" alt="Reportes y estadísticas en Loodle" loading="lazy" onerror="this.remove()"></div></div>
        </div>
      </div>
      <p class="note">Capturas de la versión en desarrollo. Pueden cambiar a medida que la plataforma evoluciona.</p>
    </div>
  </section>

  <section class="faq" id="preguntas">
    <div class="wrap">
      <h2>Preguntas frecuentes</h2>
      <div class="faq-list">
        <details>
          <summary>¿Loodle ya está disponible?</summary>
          <p>Loodle se encuentra en desarrollo y cuenta con una base funcional que continúa evolucionando. Si deseas conocer la plataforma o conversar sobre su propuesta, puedes contactarnos.</p>
        </details>
        <details>
          <summary>¿A quién está dirigido?</summary>
          <p>A instituciones educativas que quieren centralizar la gestión de asistencia y el seguimiento académico.</p>
        </details>
        <details>
          <summary>¿Cómo puedo conocer más?</summary>
          <p>Escríbenos por correo, LinkedIn o teléfono. Los datos están en la sección de contacto.</p>
        </details>
      </div>
    </div>
  </section>

  <section class="cta" id="contacto">
    <div class="wrap">
      <h2>¿Te interesa Loodle?</h2>
      <p>Conoce una plataforma que busca simplificar la gestión de asistencia y el seguimiento académico. Loodle continúa evolucionando y nos interesa conocer las necesidades de las instituciones educativas.</p>
      <div class="acts">
        <a class="btn btn-light" href="mailto:jasonarena.business@gmail.com">Escribir un correo</a>
        <a class="btn btn-line" href="https://www.linkedin.com/in/jason-arena-679466333/" target="_blank" rel="noopener">LinkedIn</a>
      </div>
      <p class="phone">También por teléfono: <a href="tel:+50762106364">+507 6210-6364</a></p>
    </div>
  </section>
</main>

<footer>
  <div class="wrap">
    <div class="foot">
      <div>
        <a class="brand" href="#inicio"><img src="/AsistenciaVirtual-UTP/public/assets/img/Logo-icono.png" alt="">Loodle</a>
        <p>Gestión de asistencia y seguimiento académico.<br>SaaS en desarrollo.</p>
      </div>
      <address class="contact">
        <strong>Jason Arena</strong>
        <a href="mailto:jasonarena.business@gmail.com">jasonarena.business@gmail.com</a>
        <a href="tel:+50762106364">+507 6210-6364</a>
        <a href="https://www.linkedin.com/in/jason-arena-679466333/" target="_blank" rel="noopener">LinkedIn</a>
      </address>
    </div>
    <p class="copy">&copy; 2026 Loodle. Todos los derechos reservados.</p>
  </div>
</footer>

<script>
  const topbar = document.getElementById('top');
  addEventListener('scroll', () => topbar.classList.toggle('scrolled', scrollY > 30), {passive:true});
  const burger = document.getElementById('burger'), menu = document.getElementById('menu');
  burger.addEventListener('click', () => {
    const open = menu.classList.toggle('open');
    burger.setAttribute('aria-expanded', open);
  });
  menu.addEventListener('click', e => {
    if (e.target.tagName === 'A') { menu.classList.remove('open'); burger.setAttribute('aria-expanded', false); }
  });
</script>
</body>
</html>
