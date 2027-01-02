# Tordugest

Plugins de WordPress de [La Quintana del Tordu](https://laquintanadeltordu.es):

- `plugins/tordugest`: reservas directas en `/reservar/`, con panel y calendarios conectados a Airbnb y Booking.com.
- `plugins/guia-del-tordu`: la guía de recomendaciones de `/guia-del-tordu/`. Su `web.php` lleva lo común a toda la web: aviso legal, cookies, WhatsApp y logo al compartir; `ventajas.php`, las ventajas de reservar directamente y la nota de Google (Ajustes > Nota de Google). Desactivarlo lo quita todo.

La web en inglés está en `/en/…`. No son páginas de WordPress: `ingles.php` (en la Guía) sirve la página española y cambia sus frases por las de `en/web.php` y `en/guia.php`. Una frase que no esté en esas listas sale en español, así que al cambiar un texto hay que cambiarlo también allí; los números se copian solos. Tordugest lleva su propia lista, `en.php`. `python3 pruebas/ingles.py https://laquintanadeltordu.es` dice qué falta por traducir. El blog está solo en español.

En `paginas/` hay una copia de las páginas de la web (Portada, Historia, Tarifas, Casas, Ubicación y Blog). Se publican a mano: ver `paginas/README.md`.

Este repositorio es público. Aquí solo va código: nunca reservas, datos de clientes, enlaces de calendario ni contraseñas. Todo eso vive en la base de datos de la web.

## Cómo llega un cambio a la web

La web lee `publicado/versiones.json` de la rama `main`. Si hay una versión mayor que la instalada, WordPress lo avisa en Plugins. No se instala nada hasta que el administrador pulsa «Actualizar».

1. Cambiar el código en `plugins/`, en una rama.
2. Subir el número de versión en la cabecera del plugin y en `const VERSION`.
3. Añadir arriba de `cambios/<plugin>.md` la versión nueva y qué cambia, en frases para el propietario.
4. Ejecutar `git fetch origin main && python3 herramientas/publicar.py`, que rehace `publicado/`.
5. Probar el zip de `publicado/` en un WordPress 5.7 con PHP 7.3 (imagen de Docker `wordpress:5.7-php7.3-apache`).
6. Abrir una pull request. **Fusionarla en `main` es publicar la versión.**

El aviso tarda como mucho unas 12 horas. Para verlo antes: Escritorio > Actualizaciones > «Comprobar de nuevo» (GitHub puede tardar 5 minutos en servir lo recién publicado).

## A tener en cuenta

- Tordumapa: cada sitio de `datos.php` necesita su línea en `mapa.php`; el nombre tiene que coincidir. Los fondos `assets/mapa-*.svg` solo hay que rehacerlos si cambian los límites: `pip install pyarrow numpy pillow shapely contourpy`, `python3 herramientas/tordumapa_datos.py datos` y `python3 herramientas/tordumapa.py datos`.
- El PDF de la guía es la propia página en español impresa a A4 desde Chromium. Hay que rehacerlo si cambian los sitios.
- El nombre, NIF y domicilio del titular se escriben en WordPress (Ajustes > Datos legales). No van en este repositorio.
- `assets/compartir.jpg` e `icono.png` están en los dos plugins: si cambia el logo, cambiarlos en ambos.
- `actualizar.php` es idéntico en los dos plugins. Si falla en una versión publicada, la siguiente habrá que subirla a mano: probarlo siempre.
- WordPress sustituye la carpeta entera del plugin al actualizar. No guardar ahí nada que deba conservarse.
- Al actualizar no se ejecuta el código de activación (`Db::install`). Si una versión cambia las tablas, tiene que comprobarlo y hacerlo al cargar.
- Las pruebas de `pruebas/` necesitan un WordPress local en `/home/user/wp` (puerto 8098), nunca la web real. Borran y crean tablas con el prefijo `test_`.
