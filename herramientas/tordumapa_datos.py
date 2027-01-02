#!/usr/bin/env python3
"""Descarga los datos del Tordumapa: Overture Maps (OpenStreetMap) y relieve (teselas Terrarium). Uso: python3 herramientas/tordumapa_datos.py <carpeta>"""
import sys, urllib.request
from pathlib import Path
import pyarrow.compute as pc, pyarrow.dataset as ds, pyarrow.fs as fs, pyarrow.parquet as pq

VERSION = '2026-12-16.0'   # Overture solo guarda las últimas: lista en https://docs.overturemaps.org
COMARCA, VILLA = (-5.76, 43.36, -5.24, 43.58), (-5.4405, 43.474, -5.4255, 43.4845)
D = Path(sys.argv[1]); (D / 't').mkdir(parents=True, exist_ok=True)
proxy = urllib.request.getproxies().get('https')
s3 = fs.S3FileSystem(anonymous=True, region='us-west-2', **({'proxy_options': proxy} if proxy else {}))
for tema, tipo, cols, (x0, y0, x1, y1) in [
        ('base', 'water', ['subtype', 'class', 'geometry'], COMARCA), ('base', 'land', ['subtype', 'class', 'geometry'], COMARCA),
        ('transportation', 'segment', ['class', 'geometry'], COMARCA), ('buildings', 'building', ['subtype', 'class', 'geometry'], VILLA)]:
    b = lambda k: pc.field('bbox', k)
    t = ds.dataset(f'overturemaps-us-west-2/release/{VERSION}/theme={tema}/type={tipo}/', filesystem=s3, format='parquet').to_table(
        columns=cols, filter=(b('xmin') < x1) & (b('xmax') > x0) & (b('ymin') < y1) & (b('ymax') > y0))
    pq.write_table(t, D / f'{tipo}.parquet'); print(tipo, t.num_rows)
for x in range(1984, 1988):
    for y in range(1496, 1499):
        urllib.request.urlretrieve(f'https://s3.amazonaws.com/elevation-tiles-prod/terrarium/12/{x}/{y}.png', D / 't' / f'{x}_{y}.png')
