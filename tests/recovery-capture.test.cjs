const {test}=require('node:test'),assert=require('node:assert/strict'),{readFileSync}=require('node:fs'),{JSDOM}=require('jsdom');
const source=readFileSync('assets/js/recovery-capture.js','utf8');
const until=async check=>{for(let i=0;i<200&&!check();i++)await new Promise(r=>setTimeout(r,5));assert.ok(check());};
function setup(t,{checkout=true,saved=null,offline=false,defer=false,snapshot=null,path=null,authPage=false,testMode=null}={}){
 const dom=new JSDOM('<form class="checkout"><input id="ctwpml-input-nome" value="Fixture"><input id="ctwpml-input-email" value="fixture@example.test"><input id="ctwpml-phone-full" value="+5511999990000"><input type="password" value="private-password"><input id="billing_cpf" value="private-cpf"><button id="ctwpml-review-confirm" type="button">Confirmar</button></form>',{url:'https://shop.example.test/'+(path??(checkout?'checkout/':'')),runScripts:'outside-only',pretendToBeVisual:true});
 t.after(()=>dom.window.close());const w=dom.window,calls=[],pending=[];const nativeTimer=w.setTimeout.bind(w);w.setTimeout=(fn,ms,...a)=>nativeTimer(fn,Math.min(ms,15),...a);
 Object.defineProperty(w.navigator,'onLine',{value:!offline,configurable:true});
 w.ctwpmlRecoveryCapture={url:'/ajax',nonce:'fixture-public',version:'3.4.22',checkout,authPage,authContext:authPage?{trace:'12345678-1234-1234-1234-123456789abc',proof:'fixture-write-only'}:{}};
 if(snapshot)w.CCCheckoutTabsState={desktopSnapshot:()=>snapshot};
 if(saved)w.sessionStorage.setItem('ctwpml_recovery_v1',JSON.stringify(saved));
 if(testMode!==null)w.sessionStorage.setItem('ctwpml_test_mode_v1',testMode);
 w.fetch=async(url,opts)=>{
  if(opts.body?.get?.('action')==='ctwpml_recovery_capture'){
   const batch=JSON.parse(opts.body.get('batch'));calls.push(batch);
   const result={ok:true,json:async()=>({success:true,data:{trace:'12345678-1234-1234-1234-123456789abc',proof:'fixture-write-only'}})};
   if(defer)return new Promise(resolve=>pending.push(()=>resolve(result)));
   return result;
  }
  return {ok:false,status:500,headers:{get:()=> 'application/json'},clone:()=>({json:async()=>({success:false,message:'private-message',token:'secret-token'})})};
 };
 w.eval(source);w.document.dispatchEvent(new w.Event('DOMContentLoaded'));return {w,calls,pending};
}
test('capture isolates contact from events and never captures typed password/CPF/payment data',async t=>{
 const c=setup(t);await until(()=>c.calls.length&&c.w.document.querySelector('[name="ctwpml_recovery_trace"]'));
 c.w.CTWPMLRecovery.checkpoint('CHK_RUNTIME_ERROR',false,{email:'private-log-email',password:'private-password',payload_pix:'private-pix',request:'bad',nonce:'secret',status:500});
 await until(()=>c.calls.some(b=>b.events.some(e=>e.name==='CHK_RUNTIME_ERROR')));
 const batch=c.calls.find(b=>b.events.some(e=>e.name==='CHK_RUNTIME_ERROR'));assert.equal(batch.contact.email,'fixture@example.test');
 const events=JSON.stringify(batch.events);for(const secret of ['private-log-email','private-password','private-pix','private-cpf','secret'])assert.equal(events.includes(secret),false);
 assert.ok(batch.events.every(e=>e.key));assert.ok(c.calls[0].device.width>0);assert.equal(c.w.document.querySelector('input[type=password]').value,'private-password');
});

test('authentication boundaries also reach the general logger with filtered versioned details',async t=>{
 const c=setup(t),logs=[];c.w.CCCheckoutTabsState={log:(name,detail)=>logs.push({name,detail})};await until(()=>c.calls.length);
 c.w.CTWPMLRecovery.checkpoint('AUTH_RESET_WAIT_EMAIL',true,{attempt:2,reason:'waiting_email',email:'private@example.test',password:'private-password'});
 assert.equal(logs.length,1);assert.equal(logs[0].detail.version,'3.4.22');assert.equal(logs[0].detail.attempt,2);
 assert.equal(JSON.stringify(logs).includes('private'),false);
});
test('slow observation does not stop checkout or overwrite fields; replaced Woo form retains correlation',async t=>{
 const c=setup(t,{defer:true});await until(()=>c.pending.length>0);let clicked=0;c.w.document.querySelector('button').addEventListener('click',()=>clicked++);
 c.w.document.querySelector('button').click();assert.equal(clicked,1);assert.equal(c.w.document.querySelector('input[type=password]').value,'private-password');
 c.pending.shift()();await until(()=>c.w.document.querySelector('[name="ctwpml_recovery_trace"]'));
 c.w.document.querySelector('form').outerHTML='<form class="checkout"><input id="fixture-kept" value="edited"></form>';
 await until(()=>c.w.document.querySelector('[name="ctwpml_recovery_proof"]'));assert.equal(c.w.document.querySelector('#fixture-kept').value,'edited');
});
test('home observes only a prior attempt landing, and never starts visitor tracking or sends contact',async t=>{
 const a=setup(t,{checkout:false});await new Promise(r=>setTimeout(r,25));assert.equal(a.calls.length,0);
 const b=setup(t,{checkout:false,saved:{trace:'prior',proof:'scoped',page:'prior-page',at:Date.now()}});await until(()=>b.calls.length===1);
 assert.equal(b.calls[0].operation,'append');assert.equal(b.calls[0].events[0].detail.navigation,'home');assert.equal(b.calls[0].contact,undefined);
});
test('readiness is not an error; network failure is correlated without raw response content',async t=>{
 const c=setup(t);await until(()=>c.calls.length);
 c.w.CTWPMLRecovery.checkpoint('CHK_REVIEW_GATE_BILLING_READY',false,{billingReady:false});
 const req=new c.w.URLSearchParams({action:'ctwpml_login',password:'private-password'});
 const response=await c.w.fetch('/ajax',{method:'POST',body:req});assert.equal(response.status,500);
 await until(()=>c.calls.some(b=>b.events.some(e=>e.name==='REQUEST_REJECTED')));
 const all=c.calls.flatMap(b=>b.events);assert.equal(all.find(e=>e.name==='CHK_REVIEW_GATE_BILLING_READY').ok,true);
 const rejected=all.find(e=>e.name==='REQUEST_REJECTED');assert.equal(rejected.ok,false);assert.equal(rejected.detail.action,'ctwpml_login');assert.ok(rejected.detail.request);
 assert.equal(JSON.stringify(all).includes('private-message'),false);assert.equal(JSON.stringify(all).includes('secret-token'),false);
});
test('offline capture leaves the form usable and resumes when connection returns',async t=>{
 const c=setup(t,{offline:true});await new Promise(r=>setTimeout(r,25));assert.equal(c.calls.length,0);
 c.w.document.querySelector('button').click();assert.equal(c.w.document.querySelector('button').disabled,false);
 Object.defineProperty(c.w.navigator,'onLine',{value:true});c.w.dispatchEvent(new c.w.Event('online'));await until(()=>c.calls.length>0);
});
test('origin comes from the checkout snapshot with empty Woo fields; selected IDs carry no client-side price',async t=>{
 const snap={address:{id:'address-a',city:'Cidade exemplo',state:'SP',neighborhood:'Bairro exemplo',cep:'01000-000'},shipping:{methodId:'flat_rate:3',label:'Motoboy',priceText:'R$ 0,01'}};
 const c=setup(t,{snapshot:snap});await until(()=>c.calls.length>0);
 const first=c.calls[0];assert.equal(first.contact.city,'Cidade exemplo');assert.equal(first.contact.region,'SP');assert.equal(first.contact.neighborhood,'Bairro exemplo');assert.equal(first.contact.postcode,'01000-000');
 assert.deepEqual(first.checkout,{address_id:'address-a',method_id:'flat_rate:3'});assert.equal(JSON.stringify(first.events).includes('Cidade exemplo'),false);assert.equal(JSON.stringify(first).includes('0,01'),false);
 snap.address={id:'address-b',city:'Outra cidade',state:'RJ',cep:'02000-000'};snap.shipping={methodId:'correios:9'};
 c.w.CTWPMLRecovery.checkpoint('CHK_SHIPPING_SET_APPLIED');await until(()=>c.calls.some(b=>b.checkout.address_id==='address-b'));
 const next=c.calls.find(b=>b.checkout.address_id==='address-b');assert.equal(next.contact.city,'Outra cidade');assert.equal(next.checkout.method_id,'correios:9');
});

test('cart landing is classified without recording the URL or personal data',async t=>{
 const c=setup(t,{checkout:false,path:'carrinho/',saved:{trace:'12345678-1234-1234-1234-123456789abc',proof:'fixture',at:Date.now()}});
 await until(()=>c.calls.length);assert.equal(c.calls[0].events[0].detail.navigation,'cart');assert.equal(JSON.stringify(c.calls).includes('carrinho/'),false);
});
test('recovery UI readiness preserves the checkout stage until an authentication action',async t=>{
 const c=setup(t);await until(()=>c.calls.length);
 c.w.CTWPMLRecovery.checkpoint('AUTH_RESET_UI_READY',true,{reason:'dialog_found'});
 c.w.CTWPMLRecovery.checkpoint('AUTH_RESET_OPEN_REQUESTED',true,{owner:'password_recovery'});
 await until(()=>c.calls.some(b=>b.events.some(e=>e.name==='AUTH_RESET_OPEN_REQUESTED')));
 const events=c.calls.flatMap(b=>b.events);assert.equal(events.find(e=>e.name==='AUTH_RESET_UI_READY').detail.stage,'initial');assert.equal(events.find(e=>e.name==='AUTH_RESET_OPEN_REQUESTED').detail.stage,'authentication');
});


test('reset tab appends only technical events; correlated outcomes survive server storage and administrator export',async t=>{
 const c=setup(t,{checkout:false,authPage:true});await until(()=>c.calls.length);
 const operation='99999999-9999-4999-8999-999999999999';
 c.w.CTWPMLRecovery.checkpoint('AUTH_REQUEST_START',true,{operation,owner:'password_recovery',authMethod:'reset'});
 c.w.CTWPMLRecovery.checkpoint('AUTH_REQUEST_RESULT',false,{operation,owner:'password_recovery',status:403,password:'private-password',email:'private@example.test',sameBrowser:false});
 c.w.CTWPMLRecovery.checkpoint('AUTH_RESET_OPEN_REQUESTED',true,{owner:'password_recovery'});
 c.w.CTWPMLRecovery.checkpoint('AUTH_RESET_OPEN_ERROR',false,{owner:'password_recovery',reason:'missing_dialog'});
 c.w.CTWPMLRecovery.checkpoint('AUTH_RESET_FALLBACK',true,{owner:'password_recovery',reason:'native_link',navigation:'other'});
 c.w.CTWPMLRecovery.checkpoint('AUTH_RESET_PURCHASE_RESTORED',true,{operation,owner:'password_recovery',sameBrowser:false,autoSubmit:false,sameTotal:false,sameCart:true,termsPreserved:true,reason:'review_changed'});
 c.w.CTWPMLRecovery.checkpoint('AUTH_RESET_PURCHASE_REVIEW_CHECKED',true,{sameShippingMethod:true,samePaymentMethod:false,hasPaymentSnapshot:true,gateway:'private-gateway',paymentPayload:'private-payload'});
 c.w.CTWPMLRecovery.checkpoint('AUTH_RESET_PURCHASE_INVITE_COMPLETE',true,{checked:true,owner:'password_recovery'});
 c.w.CTWPMLRecovery.checkpoint('CHK_PASSKEY_ENROLL_SHOWN',true,{owner:'passkey_auth',outcome:'first_key'});
 c.w.CTWPMLRecovery.checkpoint('CHK_AUTH_PROCESSING_TIMEOUT',false,{reason:'manual_review'});
 c.w.CTWPMLRecovery.checkpoint('CHK_AUTH_PROCESSING_STAGE',true,{reason:'review'});
 c.w.CTWPMLRecovery.checkpoint('AUTH_RESET_MAIL_RESULT',true,{operation,mailTransport:'smtp',host:'private-mail-host'});
 await until(()=>c.calls.some(b=>b.events.some(e=>e.name==='AUTH_RESET_PURCHASE_RESTORED')));
 assert.ok(c.calls.every(b=>b.operation==='auth'&&!('contact' in b)&&!('checkout' in b)));
 const events=c.calls.flatMap(b=>b.events);const result=events.find(e=>e.name==='AUTH_REQUEST_RESULT');assert.equal(result.ok,false);assert.equal(result.detail.operation,operation);
 const php=process.env.VAULT_PHP;assert.ok(php,'Set VAULT_PHP for the real server allowlist/export fixture');
 const out=require('node:child_process').spawnSync(php,['tests/auth-trace-export.fixture.php'],{input:JSON.stringify(events),encoding:'utf8'});
 assert.equal(out.status,0,out.stdout+out.stderr);const report=JSON.parse(out.stdout);const exported=report.events.find(e=>e.name==='AUTH_REQUEST_RESULT');
 assert.equal(exported.ok,0);assert.equal(exported.detail.operation,operation);assert.equal(exported.detail.owner,'password_recovery');assert.equal(exported.detail.sameBrowser,false);
 assert.equal(exported.plugin_version,'3.4.22');assert.equal(exported.server_version,'3.4.49');assert.equal(report.exporter_version,'3.4.49');
 const openError=report.events.find(e=>e.name==='AUTH_RESET_OPEN_ERROR');assert.equal(openError.ok,0);assert.equal(openError.detail.reason,'missing_dialog');
 assert.equal(report.events.find(e=>e.name==='AUTH_RESET_FALLBACK').detail.reason,'native_link');
 const handoff=report.events.find(e=>e.name==='AUTH_RESET_PURCHASE_RESTORED');assert.equal(handoff.detail.sameBrowser,false);assert.equal(handoff.detail.autoSubmit,false);assert.equal(handoff.detail.reason,'review_changed');assert.equal(handoff.detail.operation,operation);assert.equal(handoff.detail.sameTotal,false);assert.equal(handoff.detail.sameCart,true);assert.equal(handoff.detail.termsPreserved,true);
 assert.ok(!out.stdout.includes('private-password')&&!out.stdout.includes('private@example.test'));
 assert.equal(report.events.find(e=>e.name==='AUTH_RESET_MAIL_RESULT').detail.mailTransport,'smtp');assert.ok(!out.stdout.includes('private-mail-host'));
 const checked=report.events.find(e=>e.name==='AUTH_RESET_PURCHASE_REVIEW_CHECKED');assert.equal(checked.detail.sameShippingMethod,true);assert.equal(checked.detail.samePaymentMethod,false);assert.equal(checked.detail.hasPaymentSnapshot,true);assert.ok(!out.stdout.includes('private-gateway')&&!out.stdout.includes('private-payload'));
 assert.equal(report.events.find(e=>e.name==='AUTH_RESET_PURCHASE_INVITE_COMPLETE').detail.checked,true);assert.equal(report.events.find(e=>e.name==='AUTH_CHK_PASSKEY_ENROLL_SHOWN').detail.owner,'passkey_auth');assert.equal(report.events.find(e=>e.name==='AUTH_CHK_AUTH_PROCESSING_TIMEOUT').ok,0);
 assert.equal(report.events.find(e=>e.name==='AUTH_CHK_AUTH_PROCESSING_STAGE').detail.reason,'review');
});

test('private/normal browser mode is explicitly declared or unknown, never inferred from browser features',async t=>{
 for(const [path,testMode,expected]of [['checkout/',null,'unknown'],['checkout/?ctwpml_test_mode=private',null,'private'],['checkout/?ctwpml_test_mode=normal','private','normal'],['checkout/','private','private'],['checkout/?ctwpml_test_mode=unknown','private','unknown'],['checkout/?ctwpml_test_mode=invalid','malformed','unknown']]){
  const c=setup(t,{path,testMode});await until(()=>c.calls.length);
  c.w.CTWPMLRecovery.checkpoint('BROWSER_MODE_FIXTURE',true,{browserMode:'forged',modeSource:'detected'});await until(()=>c.calls.some(b=>b.events.some(e=>e.name==='BROWSER_MODE_FIXTURE')));
  const event=c.calls.flatMap(b=>b.events).find(e=>e.name==='BROWSER_MODE_FIXTURE');assert.equal(event.detail.browserMode,expected);assert.equal(event.detail.modeSource,expected==='unknown'?'unknown':'declared');
  const out=require('node:child_process').spawnSync(process.env.VAULT_PHP,['tests/auth-trace-export.fixture.php'],{input:JSON.stringify([{...event,name:'AUTH_BROWSER_MODE_FIXTURE'}]),encoding:'utf8'});assert.equal(out.status,0,out.stdout+out.stderr);const exported=JSON.parse(out.stdout).events[0];assert.equal(exported.detail.browserMode,expected);assert.equal(exported.detail.modeSource,event.detail.modeSource);
 }
});

test('server session and redirect diagnostics survive storage and export without credentials',()=>{
 const out=require('node:child_process').spawnSync(process.env.VAULT_PHP,['tests/auth-trace-export.fixture.php','--session'],{input:'[]',encoding:'utf8'});
 assert.equal(out.status,0,out.stdout+out.stderr);const report=JSON.parse(out.stdout);
 const session=report.events.find(e=>e.name==='AUTH_SESSION_MIGRATION_RESULT');assert.equal(session.detail.sameCart,true);assert.equal(session.detail.cartItems,2);
 const redirect=report.events.find(e=>e.name==='AUTH_REDIRECT');assert.equal(redirect.detail.source,'server');assert.equal(redirect.detail.component,'secure-passkeys/helper.php');assert.equal(redirect.detail.line,123);assert.equal(redirect.detail.password,undefined);
});

test('version attribution preserves old-page versions, stamps new server events and leaves legacy unknown',async t=>{
 const c=setup(t,{checkout:false,authPage:true});await until(()=>c.calls.length);
 c.w.CTWPMLRecovery.checkpoint('AUTH_VERSION_FIXTURE',true,{version:'99.0.0',serverVersion:'99.0.1',password:'private-password'});
 await until(()=>c.calls.some(b=>b.events.some(e=>e.name==='AUTH_VERSION_FIXTURE')));
 const event=c.calls.flatMap(b=>b.events).find(e=>e.name==='AUTH_VERSION_FIXTURE');
 assert.equal(event.detail.version,'3.4.22');assert.equal(event.detail.serverVersion,undefined);
 // A forged receipt version must also be ignored by the server write boundary.
 event.detail.serverVersion='99.0.1';
 const out=require('node:child_process').spawnSync(process.env.VAULT_PHP,['tests/auth-trace-export.fixture.php','--versions'],{input:JSON.stringify([event]),encoding:'utf8'});
 assert.equal(out.status,0,out.stdout+out.stderr);const report=JSON.parse(out.stdout);
 assert.equal(report.events[0].plugin_version,'3.4.22');assert.equal(report.events[0].server_version,'3.4.49');
 const server=report.events.find(e=>e.name==='AUTH_SERVER_FIXTURE');assert.equal(server.plugin_version,'3.4.49');assert.equal(server.server_version,'3.4.49');
 const legacy=report.events.find(e=>e.name==='ORDER_CREATED');assert.equal(legacy.plugin_version,null);assert.equal(legacy.server_version,null);assert.equal(legacy.detail.version,undefined);
});
