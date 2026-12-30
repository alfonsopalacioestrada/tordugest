const {chromium}=require('/opt/node22/lib/node_modules/playwright');const {execSync}=require('child_process');(async()=>{
const br=await chromium.launch();const B='http://127.0.0.1:8098';const errs=[];const c=await br.newContext({viewport:{width:1280,height:900},locale:'es-ES'});const p=await c.newPage();const c2=await br.newContext({viewport:{width:390,height:844}});const g=await c2.newPage();
for(const x of[p,g]){x.on('console',m=>m.type()=='error'&&errs.push(x.url()+' '+m.text()));x.on('pageerror',e=>errs.push(''+e))}
const d=n=>new Date(Date.now()+n*864e5).toISOString().slice(0,10);const say=async(t,x=p)=>console.log(t,'|',(await x.locator('.flash,.alert').allTextContents()).join(' / '));
await g.goto(B+'/reservar/panel/');console.log('anónimo ->',g.url().slice(0,60));await g.goto(B+'/reservar/');console.log('portada',await g.title());
await g.goto(B+'/reservas/');console.log('reservas sin redirigir',g.url());
await p.goto(B+'/reservar/panel/');await p.fill('#user_login',process.env.WP_USUARIO);await p.fill('#user_pass',process.env.WP_CLAVE);await p.click('#wp-submit');console.log('tras login',p.url());
const add=async(src,house,a,b,n)=>{await p.goto(B+'/reservar/panel/');const f=p.locator('form[action*="/nueva"]');await f.locator('[name=source]').selectOption(src);await f.locator('[name=house]').selectOption(house);await f.locator('[name=in]').fill(d(a));await f.locator('[name=out]').fill(d(b));await f.locator('[name=name]').fill(n);await f.locator('button').click();await say(src)};
await add('manual','1',9,13,"Familia d'Exemplo");await add('manual','1',11,14,'x');await add('block','2',24,27,'');
await g.goto(B+'/reservar/');await g.fill('[name=in]',d(16));await g.fill('[name=out]',d(20));await g.click('.search button');console.log('buscar',(await g.locator('.price').allInnerTexts()).join(' | ').replace(/\n/g,' '));
await g.click('.house >> nth=0');await g.fill('[name=name]',"<b>O'Neill</b> 100%");await g.fill('[name=email]','huesped@example.com');await g.fill('[name=phone]','600000000');await g.check('[name=privacy]');await g.click('text=Solicitar reserva');await say('solicitud',g);console.log(g.url());
console.log('huésped al panel por POST',(await c2.request.post(B+'/reservar/panel/cancelar/',{form:{id:'1'}})).url().slice(0,50));console.log('sin nonce',(await c.request.post(B+'/reservar/panel/cancelar/',{form:{id:'1'}})).status());
await p.goto(B+'/reservar/panel/');await p.screenshot({path:'panel.png',fullPage:true});await p.click('button:text-is("Confirmar")');await say('confirmar');
await p.goto(B+'/reservar/panel/ajustes/');await p.check('[name=redirect]');await p.click('form[action*="/general"] button');await say('general');
const f=p.locator('form[action*="/canal"]').first();const feed=await f.locator('input[readonly]').inputValue();await f.locator('[name=import_url]').fill('https://evil.example/x.ics');await f.locator('button').click();await say('url mala');
await p.locator('form[action*="/canal"]').first().locator('[name=import_url]').fill('https://www.airbnb.es/calendar/ical/1.ics?s=a&t=%20');await p.locator('form[action*="/canal"]').first().locator('button').click();await p.click('text=Sincronizar ahora');await say('sync');
const r=await c2.request.get(feed);console.log(r.status(),r.headers()['content-type'],(await r.text()).match(/DTSTART.*/g));
await g.goto(B+'/reservas/');console.log('reservas redirigida',g.url());console.log('404',(await c2.request.get(B+'/reservar/nada')).status(),'| resto de la web',(await c2.request.get(B+'/')).status(),'| reservarx',(await c2.request.get(B+'/reservarx')).status());
await p.setViewportSize({width:390,height:844});for(const u of['/reservar/','/reservar/casa/casina-de-luis/','/reservar/panel/','/reservar/panel/ajustes/']){await p.goto(B+u);console.log(u,await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth))}
await p.goto(B+'/reservar/panel/ajustes/');await p.screenshot({path:'aj.png'});await p.goto(B+'/wp-admin/admin.php?page=tordugest');console.log('menú',await p.locator('.button-hero').getAttribute('href'));
console.log('errores',errs);await br.close()})().catch(e=>{console.error(e);process.exit(1)})
