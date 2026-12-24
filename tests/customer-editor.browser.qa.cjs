const {chromium}=require('playwright'),{readFileSync}=require('node:fs'),assert=require('node:assert/strict');
const source=path=>readFileSync(path,'utf8');
const jq=source(require.resolve('jquery')),css=source('packing-panel-woo-dev/assets/css/customer-editor.css'),panelCSS=source('packing-panel-woo-dev/assets/css/panel.css');
const panelJS=source('packing-panel-woo-dev/assets/js/panel.js'),editorJS=source('packing-panel-woo-dev/assets/js/customer-editor.js');
let state={order_id:7239,number:'7239',revision:'first',postcode:'01000000',fields:{first_name:'Cliente',last_name:'Teste',recipient_first_name:'Cliente',recipient_last_name:'Teste',dial_code:'+55',phone:'11988887777',address_1:'Rua de teste',number:'12',neighborhood:'Bairro',city:'Cidade',state:'SP',complement:'Casa'}};
let fail=false,saves=0,reads=0;
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try{
  const context=await browser.newContext({viewport:{width:390,height:695},isMobile:true,hasTouch:true}),page=await context.newPage(),errors=[];
  page.on('pageerror',error=>errors.push(error.message));
  await page.route('https://shop.example.test/admin-ajax.php',async route=>{
   const data=new URLSearchParams(route.request().postData());assert.equal(data.get('action'),'ppwoo_customer_edit');
   if(data.get('command')==='read')reads++;else saves++;
   await new Promise(resolve=>setTimeout(resolve,180));
   if(data.get('command')==='save'&&fail){await route.fulfill({status:409,contentType:'application/json',body:JSON.stringify({success:false,data:{message:'O pedido mudou em outra tela. Confira os dados.'}})});return;}
   if(data.get('command')==='save'){const input=JSON.parse(data.get('payload'));state={...state,fields:input.fields,revision:'second'};}
   await route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data:state})});
  });
  await page.route('https://shop.example.test/pack',route=>route.fulfill({contentType:'text/html',body:`<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><style>${panelCSS}${css}</style><div class="painel-empacotamento"><button class="ppwoo-refresh-button">Atualizar</button><p class="ppwoo-refresh-status"></p><nav class="painel-tabs"><button class="tab-button active" data-tab="motoboy">Motoboy</button></nav><section class="tab-content active" id="tab-motoboy"><div class="motoboy-orders"><article class="motoboy-order" data-order-id="7239"><input class="tracking-link" value=""><div class="order-header"></div></article></div></section></div><script>${jq}</script><script>packingPanelVars={ajaxurl:'/admin-ajax.php',nonce:'fixture',ajax_action:'fixture'};PPWOO={ajax_url:'/admin-ajax.php',nonce:'fixture'};window.refreshRequests=[];jQuery.ajax=options=>{refreshRequests.push(options);return {};};</script><script>${panelJS}</script><script>${editorJS}</script>`}));
  await page.goto('https://shop.example.test/pack');
  await page.locator('.order-header').evaluate(el=>el.innerHTML='<button data-customer-edit="7239">Editar dados do pedido</button>');
  await page.locator('.tracking-link').fill('Texto do operador preservado');
  // Leave an old refresh in flight, then open an editor inserted after script initialization.
  await page.locator('.ppwoo-refresh-button').click();await page.waitForFunction(()=>refreshRequests.length===1);
  await page.getByRole('button',{name:'Editar dados do pedido'}).click();
  await page.locator('.ppwoo-editor-spinner').waitFor({state:'visible'});await page.waitForFunction(()=>!document.querySelector('[name=dial_code]').disabled);
  assert.equal(await page.locator('[name=dial_code]').inputValue(),'+55');
  await page.locator('[name=dial_code]').fill('+33');await page.locator('[name=phone]').fill('612345678');
  await page.evaluate(()=>{refreshRequests[0].success({success:true,data:{html:'<div class="painel-empacotamento"><section id="tab-motoboy"><p>Resposta antiga</p></section></div>'}});refreshRequests[0].complete();});
  assert.equal(await page.locator('[name=phone]').inputValue(),'612345678','in-flight panel refresh never replaces an open editor');
  await page.addStyleTag({content:'body input,body label,body p,body button,body h2{color:white!important;-webkit-text-fill-color:white!important;background:magenta!important;opacity:.1!important}'});
  for(const [width,height]of[[320,568],[390,695],[768,800],[1280,900]]){
   await page.setViewportSize({width,height});await page.locator('dialog').evaluate(el=>el.scrollTop=el.scrollHeight);
   const save=page.getByRole('button',{name:'Salvar no pedido'});assert.equal(await save.isVisible(),true);
   const rect=await save.boundingBox();assert.ok(rect.y>=0&&rect.y+rect.height<=height+1,'save fits visible viewport '+width);
   assert.equal(await page.locator('[name=phone]').evaluate(el=>getComputedStyle(el).color),'rgb(23, 36, 45)');
   assert.equal(await save.evaluate(el=>getComputedStyle(el).color),'rgb(255, 255, 255)');
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
  }
  await page.setViewportSize({width:390,height:695});fail=true;
  await page.getByRole('button',{name:'Salvar no pedido'}).click();await page.waitForFunction(()=>document.querySelector('[data-editor-status]').textContent.includes('mudou'));
  assert.equal(await page.locator('[name=dial_code]').inputValue(),'+33');assert.equal(await page.locator('[name=phone]').inputValue(),'612345678');
  assert.equal(await page.getByRole('button',{name:'Salvar no pedido'}).isDisabled(),false);
  fail=false;await page.getByRole('button',{name:'Salvar no pedido'}).click();
  await page.locator('dialog').waitFor({state:'detached'});await page.waitForFunction(()=>refreshRequests.length>=2);
  assert.equal(saves,2,'one rejected save and one accepted save, no duplicate submission');assert.equal(state.fields.dial_code,'+33');
  assert.equal(await page.locator('.tracking-link').inputValue(),'Texto do operador preservado');
  await page.evaluate(()=>{const latest=refreshRequests.at(-1);latest.success({success:true,data:{html:'<div class="painel-empacotamento"><section class="tab-content" id="tab-motoboy"><div class="motoboy-orders"><article class="motoboy-order" data-order-id="7239"><input class="tracking-link" value=""><button data-customer-edit="7239">Editar dados do pedido</button><p>Contato corrigido</p></article></div></section></div>'}});latest.complete();});
  assert.equal(await page.locator('.tracking-link').inputValue(),'Texto do operador preservado','save refresh restores other editable values');
  await page.getByRole('button',{name:'Editar dados do pedido'}).click();await page.waitForFunction(()=>document.querySelector('[name=phone]')?.value==='612345678');
  assert.match(await page.locator('[data-phone-preview]').textContent(),/\+33 612345678/);
  await page.getByRole('button',{name:'Cancelar',exact:true}).click();assert.equal(saves,2);assert.equal(reads,2);
  assert.deepEqual(errors,[]);console.log('Customer editor Edge: late insertion/AJAX, DDI preview, conflict preserves edits, single save, refresh preservation, mobile/desktop contrast and visible actions passed.');await context.close();
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
