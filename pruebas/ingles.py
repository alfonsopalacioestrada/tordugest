#!/usr/bin/env python3
"""Compara cada página con su versión en inglés y lista lo que ha quedado en español o enlaza a la web española.

Uso: python3 pruebas/ingles.py [http://127.0.0.1:8098]. Solo lee páginas; sirve también contra la web real.
"""
import re, sys, urllib.request
from concurrent.futures import ThreadPoolExecutor
from html import unescape

B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8098').rstrip('/')
LEGAL = 'politica-de-privacidad-politica-de-cookies-aviso-legal/'
PAGINAS = ['', 'habitaciones/', 'historia/', 'tarifas/', 'reservas/', 'ubicacion/', 'contacto/', 'guia-del-tordu/', LEGAL,
           'reservar/', 'reservar/casa/casona-de-armanda/', 'reservar/casa/casina-de-luis/']
# Nombres propios, direcciones y siglas que se quedan igual.
IGUAL = re.compile(r'''^(La (Quintana del Tordu|Casona de Armanda|Casina de Luis|Guerrera|Llosa|Jaula de los 3 Grillos)|Casa (Nino|Kilo)|Les Nueves Mestes|Sidra Coro|Soda 917|Tierra Astur Poniente
|(Las )?Cercanías del Cielo|Coral|El (Gaitero|Malaín|Portal|Tonel)|Los Caserinos|Nachón|Oles|Rodiles|OpenStreetMap|Sidra (Castañón|Cortina)|Valdediós|Maoxu.*|Villaviciosa|Valdediós, Villaviciosa|Amandi, Villaviciosa|Tazones|Argüero|Picos de Europa|Gijón|Persona de Prueba|Calle Falsa 1|Aldea Santa Marina|José Noval y Noval|Ana M\. Gonzalez|Jorge Arriaga|Javier G\.
|[^.]*, \d+(, [\wüóé ]+)?|Instagram|Facebook|WhatsApp|Google Maps|Cookies|tordu_cookies|SERVERID…|comment_author…|Feb|Mar|VV.*|info@.*|©.*|English|Español|ES|EN|min|La Quintana|00000000T|Home|La Cas(ona de Armanda|ina de Luis) · La Quintana del Tordu|[FMASOND]|eb|ar|ay|J|un|ul|ep|ct|ov|laquintanadeltordu|Barnes.*|Menu|\W*|[\d\W]*)$'''.replace('\n', ''))


def leer(ruta):
    with urllib.request.urlopen(f'{B}/{ruta}', timeout=30) as r:
        return r.status, r.url, r.read().decode()


def textos(h):
    h = re.sub(r'<(script|style|svg)\b.*?</\1>|<!--.*?-->|<link\b[^>]*>|<a class="skip-link.*?</a>', '', h, flags=re.S | re.I)
    t = re.findall(r'>([^<>]+)<', h) + [a for _, a in re.findall(r'\s(alt|title|aria-label|placeholder)="([^"]*)"', h)]
    t += re.findall(r'<meta (?:name="description"|property="og:(?:title|description)") content="([^"]*)"', h)
    return {re.sub(r'\s+', ' ', unescape(x)).strip() for x in t}


def revisar(p):
    (_, _, es), (estado, url, en) = leer(p), leer('en/' + p)
    a, mal = textos(es), []
    mal += [f'sin traducir: {x[:110]}' for x in sorted(a & textos(en)) if not IGUAL.match(x)]
    cuerpo = re.sub(r'<a [^>]*data-idioma[^>]*>', '', en)
    enlaces = {u for u in re.findall(r'<a [^>]*href="([^"]*)"', cuerpo) if re.match(rf'({re.escape(B)})?/(?!/)', u)}
    mal += [f'enlace a la web española: {u}' for u in sorted(enlaces) if not re.match(rf'({re.escape(B)})?/(en/|wp-content/|blog/|jose-noval)', u)]
    if not re.search(r'<html lang="en', en): mal.append('falta lang="en"')
    if not p.startswith('reservar') and f'<link rel="canonical" href="{B}/en/{p}"' not in en: mal.append('canonical incorrecto')
    for h in (es, en):
        for l, u in (('es', p), ('en', 'en/' + p)):
            if f'hreflang="{l}" href="{B}/{u}"' not in h: mal.append(f'falta hreflang {l}')
    if url != f'{B}/en/{p}': mal.append(f'redirigida a {url}')
    return p, estado, mal


total = 0
with ThreadPoolExecutor(2) as x:
    for p, estado, mal in x.map(revisar, PAGINAS):
        total += len(mal)
        print('en/' + p, estado, 'bien' if not mal else '')
        for m in mal: print('   ', m)
sys.exit(1 if total else 0)
