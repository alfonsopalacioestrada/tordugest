#!/usr/bin/env python3
"""Prepara publicado/ (los zips y versiones.json) a partir de plugins/ y cambios/.

La web instala lo que haya en publicado/ de la rama main. Una versión ya publicada no se puede cambiar:
hay que subir el número. Uso: git fetch origin main && python3 herramientas/publicar.py
"""
import hashlib, io, json, re, subprocess, sys, zipfile
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
PUB = RAIZ / 'publicado'
PLUGINS = ['tordugest', 'guia-del-tordu']


def en_main(ruta):
    r = subprocess.run(['git', 'show', f'origin/main:{ruta}'], cwd=RAIZ, capture_output=True)
    return r.stdout if r.returncode == 0 else None


def contenido(datos):
    with zipfile.ZipFile(io.BytesIO(datos)) as z:
        return {i.filename: z.read(i) for i in z.infolist()}


def main():
    if subprocess.run(['git', 'rev-parse', '-q', '--verify', 'origin/main'], cwd=RAIZ, capture_output=True).returncode:
        sys.exit('Falta origin/main: ejecuta antes «git fetch origin main».')
    if len({(RAIZ / 'plugins' / s / 'actualizar.php').read_bytes() for s in PLUGINS}) != 1:
        sys.exit('actualizar.php tiene que ser idéntico en todos los plugins.')
    publicadas = json.loads(en_main('publicado/versiones.json') or '{}')
    lista, zips = {}, {}
    for s in PLUGINS:
        base = RAIZ / 'plugins' / s
        php = (base / f'{s}.php').read_text()
        cab = {k: re.search(rf'^ \* {k}: (\S+)$', php, re.M).group(1) for k in ('Version', 'Requires at least', 'Requires PHP')}
        v = cab['Version']
        if f"const VERSION = '{v}';" not in php:
            sys.exit(f'{s}: la versión de la cabecera y la de const VERSION no coinciden.')
        m = re.search(r'^## (\S+)\n(.*?)(?=^## |\Z)', (RAIZ / 'cambios' / f'{s}.md').read_text(), re.M | re.S)
        notas = re.findall(r'^- (.+)$', m.group(2), re.M) if m else []
        if not m or m.group(1) != v or not notas:
            sys.exit(f'{s}: cambios/{s}.md tiene que empezar por la versión {v} y decir qué cambia.')

        archivos = {f'{s}/{f.relative_to(base).as_posix()}': f.read_bytes() for f in sorted(base.rglob('*')) if f.is_file()}
        antes = publicadas.get(s, {}).get('version')
        num = lambda x: [int(n) for n in x.split('.')]
        if antes and num(v) < num(antes):
            sys.exit(f'{s}: la {v} es anterior a la publicada ({antes}).')
        nombre = f'{s}-{v}.zip'
        if v == antes:
            datos = en_main(f'publicado/{nombre}')
            if contenido(datos) != archivos:
                sys.exit(f'{s}: la {v} ya está publicada y el código ha cambiado. Sube el número de versión.')
        else:
            b = io.BytesIO()
            with zipfile.ZipFile(b, 'w', zipfile.ZIP_DEFLATED) as z:
                for n, d in archivos.items():
                    i = zipfile.ZipInfo(n, (2027, 1, 1, 0, 0, 0))
                    i.compress_type, i.external_attr = zipfile.ZIP_DEFLATED, 0o644 << 16
                    z.writestr(i, d)
            datos = b.getvalue()
        zips[nombre] = datos
        lista[s] = {'version': v, 'wordpress': cab['Requires at least'], 'php': cab['Requires PHP'],
                    'sha256': hashlib.sha256(datos).hexdigest(), 'cambios': notas}

    PUB.mkdir(exist_ok=True)
    for f in PUB.glob('*.zip'):
        if f.name not in zips:
            f.unlink()
    for n, d in zips.items():
        (PUB / n).write_bytes(d)
    (PUB / 'versiones.json').write_text(json.dumps(lista, ensure_ascii=False, indent=2) + '\n')
    for s, d in lista.items():
        print(s, d['version'], '' if d['version'] != publicadas.get(s, {}).get('version') else '(sin cambios)')


main()
