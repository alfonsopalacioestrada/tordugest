# Páginas de la web

Copia de las páginas rediseñadas que viven en la base de datos de WordPress, no en un plugin. **Fusionar cambios aquí no actualiza la web:** hay que pegarlos a mano.

| Fichero | Página en la web | ID |
|---|---|---|
| `inicio.html` | Portada (`/`) | 517 |
| `historia.html` | `/historia/` | 13 |
| `tarifas.html` | `/tarifas/` | 18 |
| `casas.html` | `/habitaciones/` | 10 |
| `ubicacion.html` | `/ubicacion/` | 22 |
| `reservas.html` | `/reservas/` | 20 |
| `blog.html` | `/blog/` | 369 |
| `articulos.css` | Todos los artículos, más dos ajustes para móvil | Apariencia > Personalizar > CSS adicional |

## Cómo aplicar un cambio

1. En WordPress, abre la página y elige «Editor de código» en el menú de los tres puntos.
2. Sustituye todo el contenido por el del fichero y guarda.

Si el cambio se hace directamente en WordPress, copia el resultado aquí.

## A tener en cuenta

- Cada página lleva su propio CSS. Las siete repiten el bloque común (`.qt`): si cambia, hay que cambiarlo en todas.
- Los precios de `tarifas.html`, `inicio.html` y `reservas.html` están escritos a mano. Si cambian en Tordugest, hay que cambiarlos también aquí.
- La letra Figtree sale del plugin `guia-del-tordu`, y Vollkorn (blog y artículos), del tema Twenty Twenty-Five. Si se borra alguno, se verá otra letra.
- El blog se llena solo con las entradas. Para que funcione, Ajustes > Lectura > «Página de entradas» debe estar vacío.
- El tema activo es Hello Elementor.
- La portada se elige en Ajustes > Lectura > «Página de inicio». La anterior, hecha con Elementor, es la página «Home» (ID 248).
