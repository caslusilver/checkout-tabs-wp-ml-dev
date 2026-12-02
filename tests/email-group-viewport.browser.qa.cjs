// Real form renderer/scrolling/domain suggestions, simulated VisualViewport and keyboard footer geometry.
const {chromium}=require('playwright'),{readFileSync,mkdirSync}=require('node:fs'),assert=require('node:assert/strict');
const read=p=>readFileSync(p,'utf8'),source=read('assets/js/address-ml-modal.js');
const modal=source.slice(source.indexOf('    function ensureModal()'),source.indexOf('    function ensureWooNeighborhoodInputs()'));
const scrolling=source.slice(source.indexOf('    function ctwpmlVisibleFormBounds('),source.indexOf('    // Se o usuário alterar o CEP direto'));
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
 for(const width of [320,390,411]){
  const page=await browser.newPage({viewport:{width,height:844},hasTouch:true}),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.setContent('<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><div id="ctwpml-root"></div>');
  await page.addStyleTag({content:read('assets/css/address-ml-modal.css')+read('assets/css/email-domains.css')});await page.addScriptTag({content:read(require.resolve('jquery'))});
  await page.addScriptTag({content:`var $=jQuery,currentView='form',ctwpmlMobileForm=true,state={params:{},checkpoint:()=>{}};var viewport=new EventTarget();Object.assign(viewport,{offsetTop:0,height:410,width:innerWidth});Object.defineProperty(window,'visualViewport',{configurable:true,value:viewport});${modal}ensureModal();${scrolling}`});
  await page.addScriptTag({content:read('assets/js/email-domains.js')});
  await page.addStyleTag({content:'#ctwpml-address-modal-overlay{display:block!important;background:white!important}#ctwpml-address-modal-overlay .ctwpml-modal-header{display:none!important}#ctwpml-address-modal-overlay .ctwpml-modal-body{position:fixed!important;top:70px!important;left:0;right:0;min-height:0!important;max-height:none!important;height:260px!important;padding:12px 16px;box-sizing:border-box;overflow:auto!important}#ctwpml-address-modal-overlay .ctwpml-footer{position:fixed!important;top:330px!important;bottom:auto!important;height:80px!important;box-sizing:border-box}#ctwpml-view-form{display:block!important}body{margin:0}'});
  await page.evaluate(()=>{
   document.body.insertAdjacentHTML('afterbegin','<div class="ctwpml-footer" style="position:fixed;top:390px;height:20px;width:100%">Segundo rodapé</div>');
   jQuery('#ctwpml-address-modal-overlay,#ctwpml-view-form').show();
   document.querySelectorAll('.ctwpml-modal-body>div').forEach(n=>{if(n.id!=='ctwpml-view-form')n.style.display='none';});
   document.getElementById('ctwpml-form-address-fields').style.display='none';document.querySelector('.ctwpml-contact-section').hidden=false;document.querySelector('.ctwpml-contact-section').style.display='block';
   document.getElementById('ctwpml-group-email').insertAdjacentHTML('afterend','<div style="height:300px"></div>');
  });
  const input=page.locator('#ctwpml-input-email');await input.fill('nickname@');
  const fits=()=>page.evaluate(()=>{const g=document.getElementById('ctwpml-group-email').getBoundingClientRect(),f=document.querySelector('#ctwpml-address-modal-overlay .ctwpml-footer').getBoundingClientRect(),v=visualViewport;return g.top>=v.offsetTop+70-1&&g.bottom<=Math.min(f.top,v.offsetTop+v.height)-17+1;});
  await page.waitForFunction(()=>{const g=document.getElementById('ctwpml-group-email').getBoundingClientRect(),f=document.querySelector('#ctwpml-address-modal-overlay .ctwpml-footer').getBoundingClientRect();return g.bottom<=f.top-16&&g.top>=70;});assert.equal(await fits(),true);
  assert.equal(await page.locator('.ctwpml-email-domains button').count(),3);assert.equal(await input.inputValue(),'nickname@');
  // Filtering changes the dependent group's size, without replacing the active input/draft.
  await page.evaluate(()=>window.originalEmail=document.getElementById('ctwpml-input-email'));await input.fill('nickname@out');await page.waitForTimeout(180);assert.equal(await fits(),true);assert.equal(await page.locator('.ctwpml-email-domains button').count(),1);
  await page.evaluate(()=>{viewport.offsetTop=35;viewport.height=375;document.querySelector('.ctwpml-modal-body').style.setProperty('top','105px','important');document.querySelector('.ctwpml-modal-body').style.setProperty('height','225px','important');viewport.dispatchEvent(new Event('scroll'));});await page.waitForTimeout(180);assert.equal(await fits(),true);
  // Autofill/change also creates the group, then selecting a domain keeps the same input and value.
  await page.evaluate(()=>{const n=document.getElementById('ctwpml-input-email');n.value='saved@';n.dispatchEvent(new Event('change',{bubbles:true}));});await page.waitForTimeout(180);assert.equal(await fits(),true);
  if(process.env.AUTH_QA_OUTPUT){mkdirSync(process.env.AUTH_QA_OUTPUT,{recursive:true});await page.screenshot({path:process.env.AUTH_QA_OUTPUT+'/email-group-'+width+'.png'});}
  await page.locator('.ctwpml-email-domains button').first().tap();assert.equal(await input.inputValue(),'saved@gmail.com');assert.equal(await page.evaluate(()=>originalEmail===document.getElementById('ctwpml-input-email')),true);assert.deepEqual(errors,[]);await page.close();
 }
}finally{await browser.close();}console.log('Email group 320/390/411: actual form, wrapped suggestions, 17px multi-footer clearance, focus/filter/change, viewport pan and preserved draft passed.');})().catch(e=>{console.error(e);process.exitCode=1;});
