// Actual PHP template under delayed assets/data; SDK fixture tests the label DOM contract.
const {chromium}=require('playwright'),{createServer}=require('node:http'),{readFileSync}=require('node:fs');
const {execFileSync}=require('node:child_process'),{join}=require('node:path'),assert=require('node:assert/strict');
const auth=require('node:crypto').createHash('sha256').update('a'.repeat(64)).digest('hex');
const php=process.env.DRIVER_QA_PHP||'C:/Users/Dell/AppData/Local/Temp/ctwpml-php-838-quote/php.exe';
const wait=ms=>new Promise(resolve=>setTimeout(resolve,ms)),calls=[];let base,html,slowHTML=false;
const dto=()=>({route_id:7,route_revision:1,access_context:auth,data_expires_at:Math.floor(Date.now()/1000)+86400,read_source:'mirror',slot:2,pending_dispatch:false,
 driver:{version:1,status:'started',current:0,devices:{},stops:[{id:201,state:'started'},{id:202,state:'ready'}]},
 stops:[201,202].map((id,i)=>({id,number:String(id),name:i?'Bruna · teste':'Aline · teste',address:'Avenida de teste, '+id,neighborhood:'Bairro teste',city:'Cidade teste',region:'SP',postcode:'00000-000',complement:'Portaria de teste',phone:'000000000',whatsapp:'https://wa.me/100000000',waze:'https://waze.com/ul?q=teste',maps:'https://www.google.com/maps/dir/?api=1&destination=teste'})),
 map_revision:'geometry-1',map_available:true,maps_key:'fixture-browser-key',map:{origin:{lat:-23,lng:-46},points:[{order_id:201,location:{lat:-23.1,lng:-46.1}},{order_id:202,location:{lat:-23.2,lng:-46.2}}],path:[]}});
const sdk=`window.google={maps:{SymbolPath:{CIRCLE:0},Map:class{constructor(el){this.el=el;el.replaceChildren();}fitBounds(){}panTo(){}setZoom(){}},LatLngBounds:class{extend(){}},Marker:class{constructor(o){this.o=o;this.el=document.createElement('span');o.map.el.append(this.el);if(o.label)this.setLabel(o.label);}setLabel(label){this.el.className=label.className;this.el.textContent=label.text;this.el.style.color=label.color;}setIcon(){}},Polyline:class{},event:{addListenerOnce(map,type,fn){setTimeout(fn,700);},trigger(){}}}};window.ctdrvMapsReady();`;
const server=createServer(async(req,res)=>{
 if(req.url==='/ajax'){
  let raw='';for await(const chunk of req)raw+=chunk;
  const input=JSON.parse(new URLSearchParams(raw).get('payload'));calls.push(input);
  if(input.access_context&&input.access_context!==auth){res.writeHead(403,{'Content-Type':'application/json'});res.end(JSON.stringify({success:false,data:{message:'Acesso mudou'}}));return;}
  await wait(input.view==='map'?900:80);let data=dto();
  if(input.known_revision===1)data={route_id:7,route_revision:1,access_context:auth,data_expires_at:data.data_expires_at,unchanged:true};
  else if(input.view==='basic'){delete data.map;delete data.maps_key;}
  else if(input.view==='map')data={route_id:7,route_revision:1,access_context:auth,map_revision:data.map_revision,map_only:true,map:data.map,maps_key:data.maps_key};
  res.writeHead(200,{'Content-Type':'application/json','Cache-Control':'no-store'});res.end(JSON.stringify({success:true,data}));return;
 }
 if(req.url==='/entregas/?ctdrv_worker=1'){
  res.writeHead(200,{'Content-Type':'application/javascript','Service-Worker-Allowed':'/entregas/'});
  res.end('self.CTDriverWorker='+JSON.stringify({page:base+'/entregas/',version:'3.4.61',assets:['app.js','state.js','driver.css'].map(name=>base+'/assets/driver/'+name+'?ver=3.4.61')})+';importScripts("/assets/driver/worker.js");');return;
 }
 if(req.url.startsWith('/assets/driver/')){
  const name=req.url.split('?')[0].split('/').pop();if(!['app.js','state.js','driver.css','worker.js'].includes(name)){res.writeHead(404).end();return;}
  if(name==='app.js'||name==='driver.css')await wait(1600);
  res.writeHead(200,{'Content-Type':name.endsWith('.css')?'text/css':'application/javascript','Cache-Control':'public,max-age=3600'});res.end(readFileSync(join(__dirname,'../assets/driver',name)));return;
 }
 if(req.url.startsWith('/entregas/')){if(slowHTML)await wait(5000);res.writeHead(200,{'Content-Type':'text/html; charset=UTF-8','Cache-Control':'no-store'});res.end(html);return;}
 res.writeHead(404).end();
});
(async()=>{
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));base='http://127.0.0.1:'+server.address().port;
 html=execFileSync(php,[join(__dirname,'driver-shell-fixture.php')],{env:{...process.env,DRIVER_QA_BASE:base},encoding:'utf8'});
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try{
  const context=await browser.newContext({viewport:{width:393,height:695},isMobile:true,hasTouch:true});
  const page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));
  await page.route('https://maps.googleapis.com/**',route=>route.fulfill({contentType:'application/javascript',body:sdk}));
  await page.goto(base+'/entregas/#rota=7&acesso='+'a'.repeat(64),{waitUntil:'commit'});
  await page.locator('.driver-loading .driver-spinner').waitFor({state:'visible'});
  assert.equal(await page.locator('.driver-loading .driver-spinner').evaluate(el=>getComputedStyle(el).animationName),'ctdrv-spin');
  await page.locator('.driver-early h1').waitFor({state:'visible'});
  assert.equal(await page.locator('.driver-app').count(),0,'authenticated text paints before delayed app and CSS');
  const early=await page.evaluate(()=>({at:performance.now(),text:document.querySelector('.driver-early').textContent}));assert.match(early.text,/Aline/);
  await page.locator('.driver-app').waitFor();assert.equal(await page.locator('.map-loading .driver-spinner').isVisible(),true);
  await page.locator('.ctdrv-map-label').first().waitFor();await page.waitForFunction(()=>document.querySelector('.map-loading').hidden);
  assert.deepEqual(calls.slice(0,2).map(input=>input.view),['basic','map']);
  await page.addStyleTag({content:'body .map-canvas span,body h1,body button,body label{color:#101010!important;-webkit-text-fill-color:#101010!important}body button{background:#ff00ff!important}'});
  for(const label of await page.locator('.ctdrv-map-label').all())assert.deepEqual(await label.evaluate(el=>[getComputedStyle(el).color,getComputedStyle(el).webkitTextFillColor]),['rgb(255, 255, 255)','rgb(255, 255, 255)']);
  assert.equal(await page.locator('.swipe-area label').evaluate(el=>getComputedStyle(el).color),'rgb(255, 255, 255)');
  for(const [width,height]of[[320,568],[393,695],[390,844],[736,390],[1280,900]]){
   await page.setViewportSize({width,height});
   const size=await page.evaluate(()=>({bottom:document.querySelector('.driver-actions').getBoundingClientRect().bottom,height:innerHeight,overflow:document.documentElement.scrollWidth>innerWidth,row:document.querySelector('.route-row').getBoundingClientRect().height}));
   assert.ok(size.bottom<=size.height+1,'reserved action footer stays visible at '+width+'x'+height+': '+JSON.stringify(size));assert.equal(size.overflow,false);assert.ok(size.row<=46,'pagination occupies one row');
  }
  await page.setViewportSize({width:393,height:695});
  await page.waitForFunction(()=>document.querySelector('.connection-banner').textContent.includes('disponível offline'));
  slowHTML=true;await page.reload({waitUntil:'domcontentloaded'});await page.locator('[data-name]').waitFor();
  const warm=await page.evaluate(()=>performance.getEntriesByType('navigation')[0].responseStart);assert.ok(warm<1500,'warm shell avoids delayed HTML request');
  await page.waitForFunction(()=>document.querySelector('[data-sync]').textContent==='Tudo sincronizado');
  await page.evaluate(()=>window.CTDriverBoot.promise);await wait(200);
  await page.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));
  for(let attempt=0;attempt<50&&!calls.some(input=>input.telemetry?.length);attempt++)await wait(20);
  const telemetry=calls.flatMap(input=>input.telemetry||[]);const first=telemetry.find(event=>event.event==='first_text_mirror'),ready=telemetry.find(event=>event.event==='app_ready');
  assert.ok(first&&ready&&first.elapsed<ready.elapsed,'first useful text measures early HTML paint, before app ready: '+JSON.stringify(telemetry.map(item=>({event:item.event,ms:item.elapsed}))));
  await page.evaluate(()=>sessionStorage.setItem(document.querySelector('#ctdrv-script').dataset.scope+':7','b'.repeat(64)));
  await page.reload({waitUntil:'domcontentloaded'});
  await page.waitForFunction(()=>document.querySelector('#ctwpml-driver').textContent.includes('revogado'));
  assert.equal(await page.locator('.driver-early').count(),0,'cookie-only bootstrap validates the tab context before early text');
  assert.deepEqual(errors,[]);console.log(JSON.stringify({early_text_ms:Math.round(early.at),app_ready_ms:ready.elapsed,warm_shell_ttfb_ms:Math.round(warm),assertions:'actual PHP shell, delayed assets, first text, separate geometry, marker contrast, reserved footer, cached reopen, timings'}));
  await context.close();
 }finally{await browser.close();server.closeAllConnections();await new Promise(resolve=>server.close(resolve));}
})().catch(error=>{console.error(error);process.exitCode=1;server.closeAllConnections();server.close();});
