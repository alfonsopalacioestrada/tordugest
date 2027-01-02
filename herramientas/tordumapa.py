"""Dibuja los tres fondos del Tordumapa (assets/mapa-*.svg). Datos: Overture Maps 2026-12-16 (OpenStreetMap) y relieve EU-DEM (teselas Terrarium).
Los límites salen de mapa.php. Uso: python3 herramientas/tordumapa.py <carpeta con los datos de tordumapa_datos.py>"""
import re,sys,math,numpy as np,pyarrow.parquet as pq,shapely,contourpy
from shapely.geometry import box,Polygon,MultiPolygon,LineString
from shapely.ops import unary_union,linemerge
from PIL import Image
from pathlib import Path
RAIZ=Path(__file__).resolve().parent.parent
D,OUT=sys.argv[1],f'{RAIZ}/plugins/guia-del-tordu/assets'
PHP=open(f'{RAIZ}/plugins/guia-del-tordu/mapa.php').read()
PAN={n:(*map(float,v.split(',')),1000) for n,v in re.findall(r"'(comarca|oles|villa)' => \[([-\d., ]+)\]",PHP)}
R={f:[(r.get('subtype'),r['class'],shapely.from_wkb(r['geometry'])) for r in pq.read_table(f'{D}/{f}.parquet').to_pylist()] for f in ('water','land','segment','building')}
une=lambda u:linemerge(u) if u.geom_type=='MultiLineString' else u
Z=12;N=2**Z
xs,ys=range(1984,1988),range(1496,1499)
im=np.vstack([np.hstack([np.asarray(Image.open(f'{D}/t/{x}_{y}.png').convert('RGB')).astype(float) for x in xs]) for y in ys])
H=im[...,0]*256+im[...,1]+im[...,2]/256-32768
def suave(a,k):
    for _ in range(k):
        p=np.pad(a,1,mode='edge'); a=(p[:-2,1:-1]+p[2:,1:-1]+p[1:-1,:-2]+p[1:-1,2:]+2*p[1:-1,1:-1])/6
    return a
lon=(1984+(np.arange(H.shape[1])+.5)/256)/N*360-180
lat=np.degrees(np.arctan(np.sinh(np.pi*(1-2*(1496+(np.arange(H.shape[0])+.5)/256)/N))))
SEA,COAST='#d5e3ee','#1b2244'
# Dibujos sueltos: faro, barcas, gaviotas y rosa de los vientos.
barca=lambda x,y,e=1:f'<g transform="translate({x} {y}) scale({e})"><path d="M-20 4h40l-7 12h-26z" fill="#1b2244"/><path d="M-2-32v33h-17z" fill="#f69d02"/><path d="M2-26v27h15z" fill="#fff"/><path d="M-34 22q8-6 16 0t16 0 16 0 16 0" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round"/></g>'
gaviota=lambda x,y,e=1:f'<path transform="translate({x} {y}) scale({e})" d="M-16-4Q-7-12 0 0 7-12 16-4" fill="none" stroke="#1b2244" stroke-width="3" stroke-linecap="round"/>'
faro=lambda x,y,e=1:f'<g transform="translate({x} {y}) scale({e})"><path d="M-7 0l3-34h8l3 34z" fill="#fff" stroke="#1b2244" stroke-width="2"/><path d="M-5-12h10l1 8h-12z" fill="#f69d02"/><path d="M-6-34h12v-9l-6-6-6 6z" fill="#f69d02" stroke="#1b2244" stroke-width="2"/></g>'
rosa=lambda x,y,e=1:f'<g transform="translate({x} {y}) scale({e})"><circle r="25" fill="#f69d02"/><path d="M0-38L8-8 38 0 8 8 0 38-8 8-38 0-8-8z" fill="#fff"/><path d="M0-38L8-8 0 0zM38 0L8 8 0 0zM0 38L-8 8 0 0zM-38 0L-8-8 0 0z" fill="#1b2244"/></g>'
ADORNOS={'comarca':rosa(945,55,.9)+barca(200,48,.9)+gaviota(300,35)+gaviota(335,50,.7)+barca(770,40,.7)+gaviota(700,48,.7),'oles':barca(130,45,1.3)+gaviota(260,50,1.3)+gaviota(310,70)+barca(930,210,1.2)+rosa(930,70,1.1),'villa':''}
TONOS=['#fff4de','#fdebc9','#fbdfae','#f8d193','#f4c178','#eeb061']
for n,(x0,y0,x1,y1,W) in PAN.items():
    k=math.cos(math.radians((y0+y1)/2)); S=W/((x1-x0)*k); h=round((y1-y0)*S)
    B=box(x0,y0,x1,y1); BB=B.buffer((x1-x0)*.03)
    T=lambda g:shapely.transform(g,lambda p:np.c_[(p[:,0]-x0)*k*S,(y1-p[:,1])*S])
    def d(g,tol=.6,c=True):
        g=T(g).simplify(tol); o=[]
        for q in getattr(g,'geoms',[g]):
            if q.is_empty: continue
            for r in ([q.exterior,*q.interiors] if q.geom_type=='Polygon' else [q] if q.geom_type=='LineString' else []):
                p=[f'{a:.0f} {b:.0f}' if n!='villa' else f'{a:.1f} {b:.1f}' for a,b in r.coords]
                p=[v for i,v in enumerate(p) if i==0 or v!=p[i-1]]
                if len(p)>1:o.append('M'+'L'.join(p)+('Z' if r.is_ring else ''))
        return ''.join(o)
    g=lambda f,t:[a.intersection(BB) for s,c,a in R[f] if t(s,c,a) and a.intersects(BB)]
    poly=lambda s,c,a:'Poly' in a.geom_type
    mar=unary_union(g('water',lambda s,c,a:poly(s,c,a) and s=='ocean'))
    agua=unary_union([a for a in g('water',lambda s,c,a:poly(s,c,a) and s in('river','water','lake')) ])
    tierra=BB.difference(mar)
    o=[f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {h}" width="{W}" height="{h}"><rect width="{W}" height="{h}" fill="{SEA}"/>']
    # olas: la costa repetida mar adentro
    if not mar.is_empty:
        for i,r in enumerate((26,15,6)):
            o.append(f'<path d="{d(tierra,1)}" fill="none" stroke="#fff" stroke-opacity="{.3+.15*i}" stroke-width="{2*r}" stroke-linejoin="round"/>')
    o.append(f'<path d="{d(tierra)}" fill="{TONOS[0]}"/>')
    if n!='villa':
        cg=contourpy.contour_generator(lon,lat,suave(H,10 if n=='comarca' else 6),fill_type='OuterOffset')
        niv=[60,130,210,300,400] if n=='comarca' else [50,90,125,160,9000]
        for i,v in enumerate(niv):
            ps,of=cg.filled(v,9999); pp=[]
            for p,f in zip(ps,of):
                q=Polygon(p[f[0]:f[1]],[p[f[j]:f[j+1]] for j in range(1,len(f)-1)]).buffer(0).intersection(tierra)
                if not q.is_empty: pp.append(q)
            u=unary_union(pp); u=MultiPolygon([q for q in getattr(u,'geoms',[u]) if q.geom_type=='Polygon' and T(q).area>220])
            o.append(f'<path d="{d(u,.9)}" fill="{TONOS[i+1]}"/>')
    bosque=unary_union(g('land',lambda s,c,a:poly(s,c,a) and s=='forest')+([] if n!='villa' else []))
    bosque=MultiPolygon([q for q in getattr(bosque,'geoms',[bosque]) if q.geom_type=='Polygon' and T(q).area>150])
    o.append(f'<path d="{d(bosque,1)}" fill="#7f9a4f" fill-opacity=".34"/>')
    o.append(f'<path d="{d(unary_union(g("land",lambda s,c,a:poly(s,c,a) and s=="sand")))}" fill="#fff" stroke="#fff" stroke-width="2"/>')
    if not agua.is_empty:o.append(f'<path d="{d(agua)}" fill="{SEA}"/>')
    f=lambda cl:une(unary_union(g('water' if 'river' in cl else 'segment',lambda s,c,a:c in cl and a.geom_type=='LineString' ))) if g('water' if 'river' in cl else 'segment',lambda s,c,a:c in cl and a.geom_type=='LineString') else LineString()
    ln=lambda cl,w,c,ex='':o.append(f'<path d="{d(f(cl),.8)}" fill="none" stroke="{c}" stroke-width="{w}" stroke-linecap="round" stroke-linejoin="round"{ex}/>')
    ln(('river','stream'),{'comarca':3,'oles':4,'villa':9}[n],'#a9c5da')
    if n=='comarca':
        ln(('secondary','tertiary'),3,'#fff'); ln(('trunk','primary'),5,'#fff'); ln(('motorway',),8,'#c9a25e'); ln(('motorway',),4,'#fff')
    elif n=='oles':
        ln(('residential','living_street','service','track'),1.6,'#fff',' stroke-opacity=".75"'); ln(('unclassified','tertiary'),4,'#fff'); ln(('secondary','primary','trunk'),8,'#fff')
    else:
        o.append(f'<path d="{d(MultiPolygon([q for a in g("building",poly) for q in getattr(a,"geoms",[a]) if q.geom_type=="Polygon" and T(q).area>40]),1)}" fill="#f3cf96"/>')
        ln(('footway','path','steps','track','service'),2.5,'#fff'); ln(('residential','living_street','unclassified','pedestrian'),9,'#fff'); ln(('tertiary','secondary'),13,'#fff'); ln(('primary','trunk'),17,'#fff')
    if not mar.is_empty:o.append(f'<path d="{d(tierra)}" fill="none" stroke="{COAST}" stroke-width="2.5" stroke-linejoin="round"/>')
    o.append(ADORNOS[n]); o.append('</svg>'); s=''.join(o); open(f'{OUT}/mapa-{n}.svg','w').write(s); print(n,W,h,len(s)//1024,'KB')
