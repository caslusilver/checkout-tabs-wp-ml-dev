// DOM/CSS e renderizador reais; transporte Woo simulado, sem pedidos ou site de produção.
const {chromium}=require('playwright'),{readFileSync}=require('node:fs'),assert=require('node:assert/strict');
const read=path=>readFileSync(path,'utf8');
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try{
  const page=await browser.newPage({viewport:{width:1280,height:900}}),errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  await page.route('https://fixture.test/**',route=>route.fulfill({contentType:'image/svg+xml',body:read('assets/shield-lock.svg')}));
  await page.setContent('<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body class="ctwpml-ml-open ctwpml-ml-open--root"><form class="checkout"><input id="terms" type="checkbox"></form><div id="ctwpml-root" class="ctwpml-root" style="width:350px"><div id="ctwpml-address-modal-overlay" class="ctwpml-modal-overlay ctwpml-modal-overlay--root" style="display:block"><div class="ctwpml-modal" role="dialog"><div class="ctwpml-modal-header"><button type="button" class="ctwpml-modal-back">Voltar</button><div class="ctwpml-modal-title">Confira sua compra</div></div><div class="ctwpml-modal-body"><div id="view"></div><input id="fixture-draft" value="Complemento em edição"></div><div class="ctwpml-footer"><button type="button" class="ctwpml-btn-primary">Continuar</button></div></div></div></div>');
  for(const file of ['address-ml-modal.css','checkout-ml-root.css','login-popup.css','checkout-desktop.css','passkeys.css'])await page.addStyleTag({content:read('assets/css/'+file)});
  await page.addScriptTag({content:read(require.resolve('jquery/dist/jquery.js'))});
  await page.evaluate(()=>{
   window.cc_params={privacy_policy_url:'https://fixture.test/privacidade/',plugin_url:'https://fixture.test/'};
   window.ctwpmlDesktopConfig={name:'Loja de teste',logo:'https://fixture.test/logo.svg',home:'https://fixture.test/',logoHeight:28};
   window.fixtureState={view:'review',shipping:{id:'motoboy'},address:{address_1:'Rua de teste',number:'12',city:'São Paulo'}};
   window.fixtureTotals={subtotalText:'R$ 100,00',shippingText:'R$ 10,00',totalText:'R$ 110,00'};
   window.fixtureCoupons=[];window.fixtureCalls=0;window.fixtureActive=0;window.fixtureMax=0;
   window.CCCheckoutTabsState={desktopSnapshot:()=>window.fixtureState};
   window.CCCheckoutTabs={WooHost:{readTotals:()=>window.fixtureTotals,readCoupons:()=>window.fixtureCoupons,getCartThumbs:async()=>{
    window.fixtureCalls++;window.fixtureMax=Math.max(window.fixtureMax,++window.fixtureActive);
    await new Promise(resolve=>setTimeout(resolve,30));window.fixtureActive--;
    return {items:[{name:'Produto de teste',quantity:2,grams_total:24,price:'R$ 100,00'}],subtotal:'R$ 100,00',total:'R$ 110,00'};
   }}};
  });
  await page.addScriptTag({content:read('assets/js/address-ml-screens.js')});
  await page.evaluate(()=>{
   document.querySelector('#view').innerHTML=CCCheckoutTabs.AddressMlScreens.renderReviewConfirmScreen({items:[{key:'a'.repeat(32),name:'Produto de referência',price:'R$ 100,00',quantity:2}],productCount:2,subtotalText:'R$ 100,00',shippingText:'R$ 10,00',totalText:'R$ 110,00',paymentLabel:'Pix',billingName:'Cliente fictício',addressSubtitle:'Rua de teste, 12'});
   window.originalTerms=document.querySelector('#ctwpml-review-terms');window.originalDraft=document.querySelector('#fixture-draft');
   window.nativeClicks=0;document.querySelector('#ctwpml-review-change-payment').addEventListener('click',e=>{e.preventDefault();window.nativeClicks++;});
  });
  await page.addScriptTag({content:read('assets/js/checkout-desktop.js')});
  await page.waitForSelector('.ctwpml-desktop-item');
  assert.equal(await page.locator('.ctwpml-desktop-item small').textContent(),'Quantidade: 2 · Gr: 24 g');
  await page.addStyleTag({content:'body.hostile small{color:white!important;-webkit-text-fill-color:white!important;opacity:.2!important}'});await page.evaluate(()=>document.body.classList.add('hostile'));
  assert.deepEqual(await page.locator('.ctwpml-desktop-item small').evaluate(n=>{const s=getComputedStyle(n);return [s.color,s.webkitTextFillColor,s.opacity];}),['rgb(83, 104, 121)','rgb(83, 104, 121)','1']);
  assert.equal(await page.locator('.ctwpml-desktop-home').first().getAttribute('href'),'https://fixture.test/');
  assert.equal(await page.locator('.ctwpml-desktop-home img').first().evaluate(el=>getComputedStyle(el).height),'28px');
  const shape=()=>page.evaluate(()=>{const o=document.querySelector('#ctwpml-address-modal-overlay').getBoundingClientRect(),a=document.querySelector('.ctwpml-desktop-summary').getBoundingClientRect(),b=document.querySelector('.ctwpml-modal-body').getBoundingClientRect();return {x:o.x,width:o.width,asideRight:a.right,bodyX:b.x,overflow:document.documentElement.scrollWidth>innerWidth};});
  for(const width of [1024,1280,1440]){await page.setViewportSize({width,height:900});const r=await shape();assert.equal(r.x,0);assert.equal(r.width,width);assert.ok(r.asideRight<r.bodyX);assert.equal(r.overflow,false);}
  for(const width of [320,390,1280]){await page.setViewportSize({width,height:844});const remove=page.locator('.ctwpml-review-remove-item');assert.equal(await remove.getAttribute('data-cart-key'),'a'.repeat(32));assert.equal(await remove.evaluate(n=>getComputedStyle(n).color),'rgb(23, 37, 58)');assert.equal(await remove.locator('span').evaluate(n=>getComputedStyle(n).color),'rgb(192, 55, 49)');assert.ok(await remove.evaluate(n=>n.getBoundingClientRect().height)>=44);assert.equal(await page.locator('.ctwpml-review-product-price button').count(),0);assert.ok(await remove.evaluate(n=>{const q=n.parentElement.querySelector(':scope>span').getBoundingClientRect(),b=n.getBoundingClientRect();return Math.abs((q.top+q.height/2)-(b.top+b.height/2))<1}));assert.ok(await remove.evaluate(n=>n.getBoundingClientRect().right<=n.closest('.ctwpml-review-product-item').querySelector('.ctwpml-review-product-price').getBoundingClientRect().left-4),'Quantity/remove overlaps price');if(width===390&&process.env.TRACKING_QA_OUTPUT)await page.screenshot({path:process.env.TRACKING_QA_OUTPUT+'/checkout-3434-review-mobile.png'});assert.equal(await page.locator('.ctwpml-review-products-list script').count(),0);}
  await page.setViewportSize({width:1280,height:900});
  const policy=page.locator('.ctwpml-review-summary-top .ctwpml-privacy-link');assert.equal(await policy.getAttribute('href'),'https://fixture.test/privacidade/');assert.equal(await policy.getAttribute('target'),'_blank');
  await page.locator('#ctwpml-review-terms').check();await page.locator('#fixture-draft').focus();
  await page.evaluate(()=>{jQuery(document.body).trigger('update_checkout');fixtureTotals.totalText='R$ 105,00';fixtureCoupons=[{code:'TESTE',amountText:'R$ 5,00'}];jQuery(document.body).trigger('updated_checkout');jQuery(document.body).trigger('ctwpml_woo_updated');});
  await page.waitForFunction(()=>document.querySelector('[data-desktop-value=total] strong').textContent==='R$ 105,00');
  assert.equal(await page.locator('[data-desktop-value=discount]').isVisible(),true);
  assert.equal(await page.evaluate(()=>originalTerms===document.querySelector('#ctwpml-review-terms')&&originalTerms.checked&&originalDraft===document.querySelector('#fixture-draft')&&document.activeElement===originalDraft),true);
  assert.equal(await page.locator('#fixture-draft').inputValue(),'Complemento em edição');
  await page.locator('[data-desktop-step=payment]').click();assert.equal(await page.evaluate(()=>nativeClicks),1);
  // Nav não permite pular validações de uma etapa anterior.
  await page.evaluate(()=>{fixtureState.view='form';document.querySelector('#view').style.padding='1px';});
  await page.waitForFunction(()=>document.querySelector('[data-desktop-step=payment]').disabled);
  for(const width of [390,768,1023]){await page.setViewportSize({width,height:844});assert.equal(await page.locator('.ctwpml-desktop-summary').isVisible(),false);assert.equal(await page.evaluate(()=>originalTerms===document.querySelector('#ctwpml-review-terms')&&originalTerms.checked),true);}
  const stickySource=read('assets/js/address-ml-modal.js');
  await page.addScriptTag({content:stickySource.slice(stickySource.indexOf('    function bindReviewStickyFooter()'),stickySource.indexOf('    function ctwpmlSetReviewCtaEnabled'))+'\nbindReviewStickyFooter();'});
  await page.setViewportSize({width:390,height:844});
  assert.equal(await page.locator('#ctwpml-review-sticky-footer').evaluate(el=>getComputedStyle(el).visibility),'hidden');
  await page.waitForTimeout(50);
  await page.evaluate(()=>{document.querySelector('.ctwpml-review-screen').style.paddingBottom='1200px';window.scrollTo(0,1200);jQuery('.ctwpml-modal-body').scrollTop(1200).trigger('scroll');jQuery(window).trigger('scroll');});
  assert.equal(await page.locator('#ctwpml-review-sticky-footer').evaluate(el=>getComputedStyle(el).visibility),'visible');
  assert.equal(await page.locator('#ctwpml-review-sticky-footer').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(255, 255, 255)');
  await page.waitForTimeout(350);
  assert.equal(await page.locator('#ctwpml-review-sticky-footer').evaluate(el=>el.getBoundingClientRect().bottom>=innerHeight+119),true);
  assert.equal(await page.locator('#ctwpml-review-confirm-sticky').evaluate(el=>el.getBoundingClientRect().bottom<=innerHeight),true);
  await page.setViewportSize({width:1280,height:900});
  if(process.env.TRACKING_QA_OUTPUT)await page.screenshot({path:process.env.TRACKING_QA_OUTPUT+'/checkout-desktop-real-review.png',fullPage:true});
  for(const stage of ['initial','shipping','payment']){
   await page.evaluate(stage=>{
    fixtureState.view=stage;const screens=CCCheckoutTabs.AddressMlScreens;
    const html=stage==='initial'?screens.renderInitial(fixtureState.address):stage==='shipping'?screens.renderShippingOptions(fixtureState.address,[{id:'flat_rate:3',label:'Motoboy',cost:'10.00',price:'R$ 10,00'}],{}):screens.renderPaymentScreen({totalText:'R$ 105,00',subtotalText:'R$ 100,00'});
    document.querySelector('#view').innerHTML=html;
   },stage);
   await page.waitForTimeout(40);const r=await shape();assert.ok(r.asideRight<r.bodyX);assert.equal(r.overflow,false);
   const footer=page.locator('.ctwpml-payment-footer');if(await footer.count())assert.equal(await footer.evaluate(el=>getComputedStyle(el).position),'static');
  }
  // Modo tardio de autenticação: função real escolhe o popup prioritário e a alternativa.
  await page.evaluate(()=>{
   window.state={params:{google_login_enabled:0}};window.currentView='review';window.persistModalState=()=>{};window.setFooterVisible=()=>{};
   document.querySelector('.ctwpml-modal-body').insertAdjacentHTML('beforeend','<div id="ctwpml-view-auth"></div><div id="ctwpml-auth-template"><div class="ctwpml-login-popup"><section class="ctwpml-passkey-card ctwpml-passkey-card--late"><h2>Entre para concluir sua compra</h2><button data-ctwpml-passkey-login class="ctwpml-passkey-primary">Entrar com acesso rápido</button><p class="ctwpml-passkey-message"></p></section><button data-ctwpml-passkey-password>Entrar de outra forma</button><form id="ctwpml-auth-form"><input id="ctwpml-login-email"><input id="ctwpml-login-password"><button id="ctwpml-auth-submit">Entrar</button></form></div></div>');
   window.ctwpmlPasskeyConfig={ajax:'/ajax',checkout:true,loggedIn:false};
  });
  await page.addScriptTag({content:read('assets/js/passkeys.js')});
  await page.evaluate(()=>{CTWPMLPasskeys.supported=()=>true});
  const authStart=stickySource.indexOf('    function showAuthView(opts)');
  await page.addScriptTag({content:stickySource.slice(authStart,stickySource.indexOf('    function ',authStart+10))});
  await page.evaluate(()=>showAuthView({mode:'login',authMethod:'passkey',email:'fixture@example.test',preserveView:true,returnView:'review'}));
  await page.waitForTimeout(80);
  assert.equal(await page.locator('#ctwpml-auth-form').isVisible(),false);
  const modalBox=await page.locator('.ctwpml-login-popup').boundingBox();assert.equal(modalBox.x,0);assert.equal(modalBox.width,1280);
  assert.equal(await page.evaluate(()=>document.activeElement.hasAttribute('data-ctwpml-passkey-login')),true);
  await page.locator('[data-ctwpml-passkey-password]').click();assert.equal(await page.locator('#ctwpml-auth-form').isVisible(),true);
  assert.equal(await page.locator('#ctwpml-login-email').inputValue(),'fixture@example.test');
  await page.evaluate(()=>showAuthView({mode:'login',authMethod:'password',email:'fixture@example.test',preserveView:true,returnView:'review'}));
  await page.waitForTimeout(80);
  assert.equal(await page.locator('#ctwpml-view-auth .ctwpml-passkey-card').isVisible(),false);
  assert.equal(await page.locator('#ctwpml-auth-form').isVisible(),true);
  assert.equal(await page.evaluate(()=>document.activeElement.id),'ctwpml-login-password');
  await page.evaluate(()=>document.querySelector('#ctwpml-view-auth').style.display='none');
  // Oferta antecipada usa os mesmos nós, sem duplicar CTA ou interferir com o handler nativo.
  await page.evaluate(()=>{document.body.insertAdjacentHTML('beforeend','<div id="ctwpml-passkey-entry"><div class="ctwpml-passkey-dialog"><section class="ctwpml-passkey-card"><h2>Não preencha tudo de novo</h2><p>Já comprou aqui? Recupere seu nome, telefone e endereço salvos.</p><button class="ctwpml-passkey-primary" id="fixture-login">Usar meus dados salvos</button></section><button class="ctwpml-passkey-other">Continuar sem recuperar meus dados</button></div></div>');window.originalLogin=document.querySelector('#fixture-login');});
  await page.waitForSelector('.ctwpml-desktop-entry-actions');assert.equal(await page.evaluate(()=>originalLogin===document.querySelector('#fixture-login')&&document.querySelectorAll('#fixture-login').length===1),true);
  if(process.env.TRACKING_QA_OUTPUT)await page.screenshot({path:process.env.TRACKING_QA_OUTPUT+'/checkout-desktop-real-entry.png',fullPage:true});
  await page.setViewportSize({width:390,height:844});assert.equal(await page.locator('.ctwpml-desktop-entry-actions').evaluate(el=>getComputedStyle(el).display),'contents');
  await page.waitForTimeout(400);assert.equal(await page.evaluate(()=>fixtureMax),1);assert.ok(await page.evaluate(()=>fixtureCalls)<6,'Sem loop de requisições');assert.deepEqual(errors,[]);
  console.log('Edge: 1024/1280/1440 em duas colunas, mobile 390/768/1023 preservado, link real de privacidade, identidade de termos/rascunho/foco preservada em AJAX, valores/cupom sincronizados, navegação nativa, oferta sem duplicar controles e sem requisições sobrepostas.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
