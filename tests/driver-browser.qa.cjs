// Smoke real no Edge: shell offline, gestos nativos e layout. Somente fixtures locais.
const {chromium}=require('playwright');
const {createServer}=require('node:http');
const {readFileSync}=require('node:fs');
const {join,resolve}=require('node:path');
const assert=require('node:assert/strict');
const engine=require('../assets/driver/state.js');
const repo=resolve(__dirname,'..'), screenshots=process.env.DRIVER_QA_OUTPUT;
let state={version:0,current:0,status:'ready',stops:[{id:201,state:'ready'},{id:202,state:'ready'}],devices:[]};
state=engine.apply(state,{device:'operator',type:'start',stop_id:201,seq:1,version:0});
const receipts=new Set(), calls=[];
const dto=()=>({route_id:7,route_revision:state.version,read_source:'mirror',slot:2,pending_dispatch:false,driver:state,stops:[201,202].map((id,i)=>({id,number:String(id),position:i+1,name:i?'Marina · demonstração':'Lucas · demonstração',address:i?'Rua das Acácias, 52':'Avenida dos Jardins, 120',detail:'Endereço fictício',neighborhood:'Jardim de demonstração',city:'São Paulo',region:'SP',postcode:'00000-000',complement:'Apto 12 · interfone 201, portaria ao lado',phone:'+33 6 12 34 56 78',whatsapp:'https://wa.me/33612345678',waze:'https://waze.com/ul?q=Parada'+id+'&navigate=yes',maps:'https://www.google.com/maps/dir/?api=1&destination=Parada'+id,confirmed:false})),map:{points:[]},maps_key:''});
let base;
const server=createServer(async(req,res)=>{
 if(req.url==='/ajax' && req.method==='POST'){
  let text='';for await(const chunk of req)text+=chunk;
  const body=JSON.parse(new URLSearchParams(text).get('payload'));calls.push(body);
  for(const event of body.events)if(!receipts.has(event.id)){state=engine.apply(state,event);receipts.add(event.id);}
  res.writeHead(200,{'Content-Type':'application/json','Cache-Control':'no-store'});res.end(JSON.stringify({success:true,data:dto()}));return;
 }
 if(req.url==='/entregas/?ctdrv_worker=1'){
  res.writeHead(200,{'Content-Type':'application/javascript','Service-Worker-Allowed':'/entregas/'});
  res.end('self.CTDriverWorker='+JSON.stringify({page:base+'/entregas/',version:'qa',assets:['state.js','app.js','driver.css'].map(x=>base+'/assets/driver/'+x+'?ver=qa')})+';importScripts("/assets/driver/worker.js");');return;
 }
 if(req.url.startsWith('/assets/driver/')){
  const name=req.url.split('?')[0].split('/').pop();if(!['state.js','app.js','driver.css','worker.js'].includes(name)){res.writeHead(404).end();return;}
  res.writeHead(200,{'Content-Type':(name.endsWith('.css')?'text/css':'application/javascript')+'; charset=UTF-8'});res.end(readFileSync(join(repo,'assets/driver',name)));return;
 }
 if(req.url.startsWith('/entregas/')){
  res.writeHead(200,{'Content-Type':'text/html; charset=UTF-8','Cache-Control':'no-store'});res.end('<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no"><link rel="stylesheet" href="/assets/driver/driver.css?ver=qa"></head><body><main id="ctwpml-driver"></main><script defer src="/assets/driver/state.js?ver=qa"></script><script defer id="ctdrv-script" src="/assets/driver/app.js?ver=qa" data-scope="qa" data-endpoint="/ajax" data-worker="/entregas/?ctdrv_worker=1"></script></body></html>');return;
 }
 res.writeHead(404).end();
});
(async()=>{
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));base='http://127.0.0.1:'+server.address().port;
 const browser=await chromium.launch({executablePath:'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true});
 try{
  const context=await browser.newContext({viewport:{width:390,height:844},isMobile:true,hasTouch:true});const page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto(base+'/entregas/#rota=7&acesso='+'a'.repeat(64));await page.waitForFunction(()=>document.querySelector('[data-name]')?.textContent.includes('Lucas'));
  try { await page.waitForFunction(()=>document.querySelector('.connection-banner').textContent.includes('disponível offline'),null,{timeout:10000}); }
  catch(error) { console.log('Offline diagnostic:',await page.locator('.connection-banner').textContent(),await page.locator('[data-message]').textContent(),await page.evaluate(async()=>({regs:(await navigator.serviceWorker.getRegistrations()).map(r=>({scope:r.scope,active:r.active?.state,installing:r.installing?.state})),caches:await caches.keys()})));throw error; }
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
  const view=()=>page.locator('[data-name]').textContent();
  await page.locator('[data-next]').click();await page.waitForFunction(()=>document.querySelector('[data-name]').textContent.includes('Marina'));assert.match(await view(),/Marina/);assert.equal(state.version,1,'viewing a stop never changes active driver state');
  assert.equal(await page.locator('#driver-slide').isDisabled(),true);assert.equal(await page.locator('[data-current]').isVisible(),true);
  assert.match(await page.locator('[data-waze]').getAttribute('href'),/202/);assert.match(await page.locator('[data-maps]').getAttribute('href'),/202/);
  const current=async()=>{await page.locator('[data-current]').click();await page.waitForFunction(()=>document.querySelector('[data-name]').textContent.includes('Lucas'));};
  await current();assert.match(await view(),/Lucas/);
  async function cardDrag(ratio,release=true){const b=await page.locator('.stop-card').boundingBox();const x=b.x+b.width*.85,y=b.y+b.height*.35;await page.mouse.move(x,y);await page.mouse.down();await page.mouse.move(x-b.width*ratio,y,{steps:10});if(release)await page.mouse.up();}
  await cardDrag(.49);assert.match(await view(),/Lucas/,'49% returns without navigation');
  await cardDrag(.55,false);assert.match(await view(),/Lucas/,'holding past threshold does not change viewed stop');await page.mouse.up();await page.waitForFunction(()=>document.querySelector('[data-name]').textContent.includes('Marina'));
  assert.equal(state.version,1);await current();
  const cdp=await context.newCDPSession(page), cb=await page.locator('.stop-card').boundingBox(), tx=cb.x+cb.width*.85,ty=cb.y+cb.height*.35;
  await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:tx,y:ty}]});
  for(let i=1;i<=12;i++)await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:tx-cb.width*.55*i/12,y:ty}]});
  assert.match(await view(),/Lucas/);await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await page.waitForFunction(()=>document.querySelector('[data-name]').textContent.includes('Marina'));
  await current();
  await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:tx,y:ty}]});await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:tx-10,y:ty+70}]});await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});assert.match(await view(),/Lucas/,'vertical scroll never changes stop');
  await cdp.detach();
  await page.addStyleTag({content:'body button,body a,body h1,body p,body span,body small,body strong{color:#fff!important;-webkit-text-fill-color:#fff!important}body button{background:#ff00ff!important}'});
  async function contrast(){const color=await page.locator('[data-name]').evaluate(e=>({color:getComputedStyle(e).color,fill:getComputedStyle(e).webkitTextFillColor,font:getComputedStyle(e).fontSize}));assert.equal(color.color,'rgb(23, 36, 45)');assert.equal(color.fill,color.color);assert.equal(color.font,'23px');assert.equal(await page.locator('[data-next]').evaluate(e=>getComputedStyle(e).backgroundColor),'rgb(255, 255, 255)');}
  await contrast();
  for(const width of [320,393,736,1024]){await page.setViewportSize({width,height:844});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,'no horizontal overflow at '+width);await page.locator('#driver-slide').scrollIntoViewIfNeeded();assert.equal(await page.locator('#driver-slide').isVisible(),true);}
  await page.setViewportSize({width:390,height:844});await page.locator('.driver-sheet').evaluate(e=>e.scrollTop=0);
  const slide=page.locator('#driver-slide'), box=await slide.boundingBox();
  assert.match(await page.locator('.swipe-area label').textContent(),/confirmar chegada/);
  await page.mouse.click(box.x+box.width-12,box.y+box.height/2);await page.waitForTimeout(80);assert.equal(state.version,1,'tap at end does not apply');
  if(screenshots)await page.screenshot({path:join(screenshots,'driver-production-start-mobile.png')});
  await context.setOffline(true);
  await page.waitForFunction(()=>!navigator.onLine);
  await page.mouse.move(box.x+22,box.y+box.height/2);await page.mouse.down();await page.mouse.move(box.x+box.width-10,box.y+box.height/2,{steps:12});await page.mouse.up();
  await page.waitForFunction(()=>document.querySelector('[data-stage]').textContent==='Chegada registrada');
  assert.equal(state.version,1,'offline gesture does not pretend to notify server');
  await page.reload();await page.waitForFunction(()=>document.querySelector('[data-stage]')?.textContent==='Chegada registrada');
  try{await page.waitForFunction(()=>document.querySelector('.connection-banner')?.textContent.includes('Sem internet'),null,{timeout:5000});}catch(error){console.log('Offline reopen state:',await page.evaluate(()=>({online:navigator.onLine,banner:document.querySelector('.connection-banner')?.textContent,stage:document.querySelector('[data-stage]')?.textContent})));throw error;}
  assert.match(await page.locator('.connection-banner').textContent(),/Sem internet/);
  await context.setOffline(false);await page.evaluate(()=>window.dispatchEvent(new Event('online')));await page.waitForFunction(()=>document.querySelector('[data-sync]').textContent==='Tudo sincronizado');assert.equal(state.version,2);
  await contrast();
  const nextbox=await slide.boundingBox();await page.mouse.move(nextbox.x+22,nextbox.y+nextbox.height/2);await page.mouse.down();await page.mouse.move(nextbox.x+nextbox.width-10,nextbox.y+nextbox.height/2,{steps:12});await page.mouse.up();
  await page.waitForFunction(()=>document.querySelector('[data-name]').textContent.includes('Marina'));
  assert.equal(await page.locator('.driver-app').evaluate(e=>e.style.getPropertyValue('--dm-state')),'#9a5700');
  if(screenshots)await page.screenshot({path:join(screenshots,'driver-production-arrived-mobile.png')});
  const cacheKeys=await page.evaluate(async()=>{const keys=await caches.keys();return (await Promise.all(keys.map(async k=>(await(await caches.open(k)).keys()).map(r=>r.url)))).flat();});
  assert.ok(cacheKeys.every(url=>url.includes('/assets/driver/')||url===base+'/entregas/'),'SW caches only shell and own assets');
  assert.equal(cacheKeys.some(url=>url.includes('acesso=')||url.includes('/ajax')),false);
  await page.setViewportSize({width:1280,height:900});if(screenshots)await page.screenshot({path:join(screenshots,'driver-production-desktop.png')});
  const boxes=await page.evaluate(()=>{const map=document.querySelector('.driver-map').getBoundingClientRect(),sheet=document.querySelector('.driver-sheet').getBoundingClientRect();return {mapRight:map.right,sheetLeft:sheet.left};});assert.ok(boxes.mapRight<=boxes.sheetLeft+1,'desktop map is alongside the card');
  const pack=await context.newPage();await pack.setContent('<div class="painel-empacotamento"><div class="ppwoo-route-card ppwoo-route-settled" style="min-height:900px"><strong>✓ Rota atualizada</strong><p>Concluído. Consulte Em rota.</p></div></div>');await pack.addStyleTag({content:readFileSync(join(repo,'packing-panel-woo-dev/assets/css/routes.css'),'utf8')});await pack.addStyleTag({content:'.elementor-widget p,.elementor-widget strong{color:#fff!important;-webkit-text-fill-color:#fff!important}'});
  assert.ok((await pack.locator('.ppwoo-route-settled').boundingBox()).height<120,'success container is compact too');assert.equal(await pack.locator('.ppwoo-route-settled p').evaluate(e=>getComputedStyle(e).color),'rgb(23, 36, 45)');await pack.close();
  assert.ok(calls.some(call=>call.telemetry?.some(event=>event.event==='first_text_mirror')),'first useful text event survives the outgoing collector: '+JSON.stringify(calls.map(call=>call.telemetry?.map(event=>event.event))));
  assert.deepEqual(errors,[]);await context.close();console.log('Edge: mobile/desktop, gesto nativo, reabertura offline real, reconexão e cache restrito passaram.');
 }finally{await browser.close();await new Promise(resolve=>server.close(resolve));}
})().catch(error=>{console.error(error);process.exitCode=1;server.close();});
