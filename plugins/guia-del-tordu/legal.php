<?php
/** Aviso legal, privacidad y cookies. $d: datos del titular, escritos en Ajustes > Datos legales. */
namespace GuiaTordu;
if (!defined('ABSPATH')) exit;
$correo = '<a href="mailto:info@laquintanadeltordu.es">info@laquintanadeltordu.es</a>';
$quien = $d['titular'] !== '' ? esc_html($d['titular']) : 'La Quintana del Tordu';
?>
<div class="tordu-legal"><h1>Aviso legal, privacidad y cookies</h1>
<nav aria-label="En esta página"><a href="#aviso">Aviso legal</a><a href="#privacidad">Privacidad</a><a href="#cookies">Cookies</a></nav>

<?php if (en_ingles()): ?><p>This is a translation. If it differs from the Spanish version, the Spanish one applies.</p><?php endif ?>

<h2 id="aviso">Aviso legal</h2>
<h3>Quién está detrás de esta web</h3>
<dl>
<div><dt>Titular</dt><dd><?= $quien ?></dd></div>
<?php if ($d['nif'] !== ''): ?><div><dt>NIF</dt><dd><?= esc_html($d['nif']) ?></dd></div><?php endif ?>
<?php if ($d['domicilio'] !== ''): ?><div><dt>Domicilio</dt><dd><?= esc_html($d['domicilio']) ?></dd></div><?php endif ?>
<div><dt>Alojamientos</dt><dd>La Casona de Armanda, licencia VV1891<br>La Casina de Luis, licencia VV.2285.AS<br>Aldea Santa Marina, 33315 Oles, Villaviciosa, Asturias</dd></div>
<div><dt>Teléfono</dt><dd><a href="tel:+34686382544">686 38 25 44</a></dd></div>
<div><dt>Correo</dt><dd><?= $correo ?></dd></div></dl>
<h3>Para qué sirve</h3>
<p>Aquí presentamos nuestras dos viviendas vacacionales y atendemos consultas y solicitudes de reserva. Una solicitud no es una reserva firme: lo es cuando te la confirmamos.</p>
<p>Los precios de la web son orientativos. El que vale es el que te confirmamos para tus fechas.</p>
<h3>Textos, fotos y enlaces</h3>
<p>Los textos, las fotos y el logo son de La Quintana del Tordu o se usan con permiso. Pídenos permiso antes de reutilizarlos.</p>
<p>Enlazamos a webs de otros, como restaurantes y museos. No controlamos su contenido. Los horarios y precios de la guía pueden cambiar.</p>
<p>A esta web se le aplica la ley española.</p>

<h2 id="privacidad">Privacidad</h2>
<p>El responsable de tus datos es <span><?= $quien ?></span>. Para cualquier duda, escribe a <?= $correo ?>.</p>
<h3>Qué datos usamos y para qué</h3>
<dl>
<div><dt>Consultas</dt><dd>Tu nombre, correo, teléfono y mensaje, para responderte. Lo hacemos porque tú nos lo pides.</dd></div>
<div><dt>Tus reservas</dt><dd>Tu nombre, correo, teléfono, fechas y número de personas, para gestionar la estancia. Son necesarios para la reserva.</dd></div>
<div><dt>Estancia</dt><dd>Los datos de los viajeros que la ley obliga a recoger y comunicar a las autoridades (Real Decreto 933/2021).</dd></div>
<div><dt>Comentarios</dt><dd>El nombre, el correo y el texto que escribes en el blog, y tu dirección IP, para publicarlo y evitar el correo basura. Lo hacemos con tu consentimiento.</dd></div>
<div><dt>Seguridad</dt><dd>Tu dirección IP y las páginas que visitas quedan en los registros del servidor, para proteger la web. Es nuestro interés legítimo.</dd></div></dl>
<h3>Cuánto tiempo los guardamos</h3>
<p>Las consultas, mientras hagan falta para atenderte. Las reservas y facturas, los años que piden las leyes fiscales. El registro de viajeros, tres años desde el final de la estancia. Los comentarios, hasta que nos pidas borrarlos.</p>
<h3>Con quién los compartimos</h3>
<p>No vendemos tus datos. Solo acceden a ellos OVH, que aloja la web y el correo, y las autoridades cuando la ley lo exige.</p>
<p>Si nos escribes por WhatsApp, tus datos pasan también por WhatsApp. Si reservas en Airbnb o Booking, se aplican sus propias políticas. Google y WhatsApp pueden tratar datos en Estados Unidos.</p>
<h3>Tus derechos</h3>
<p>Puedes pedirnos ver, corregir, borrar o llevarte tus datos, limitar su uso u oponerte a él, y retirar tu consentimiento cuando quieras. Escribe a <?= $correo ?>.</p>
<p>Si crees que no lo hemos hecho bien, puedes reclamar ante la <a href="https://www.aepd.es/" target="_blank" rel="noopener">Agencia Española de Protección de Datos</a>.</p>

<h2 id="cookies">Cookies</h2>
<p>Una cookie es un archivo pequeño que una web guarda en tu navegador. Aquí no hay cookies de publicidad ni de estadísticas.</p>
<dl>
<div><dt>tordu_cookies</dt><dd>Nuestra. Recuerda si aceptaste o rechazaste. Dura un año.</dd></div>
<div><dt>SERVERID…</dt><dd>De OVH, el alojamiento. Necesaria para servir la web. Se borra al cerrar el navegador.</dd></div>
<div><dt>comment_author…</dt><dd>Nuestra. Solo si comentas en el blog y marcas que recordemos tus datos. Dura un año.</dd></div>
<div><dt>Google Maps</dt><dd>De Google. Solo si aceptas o abres el mapa de Ubicación. Google decide cuáles usa y cuánto duran: <a href="https://policies.google.com/technologies/cookies?hl=es" target="_blank" rel="noopener">ver su política</a>.</dd></div></dl>
<p>Puedes cambiar de idea cuando quieras. También puedes borrar las cookies en los ajustes de tu navegador.</p>
<p><button type="button" class="tordu-cambiar">Cambiar cookies</button></p>
<p class="fecha">Actualizado en enero de 2027.</p></div>
