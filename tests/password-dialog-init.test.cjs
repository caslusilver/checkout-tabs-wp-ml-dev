const {test}=require('node:test'),assert=require('node:assert/strict'),{spawnSync}=require('node:child_process'),{JSDOM}=require('jsdom');
const markup=()=>{const r=spawnSync(process.env.VAULT_PHP,['tests/password-recovery.test.php','--footer-markup'],{encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);return r.stdout;};
function setup(t,html){const dom=new JSDOM(html,{url:'https://shop.example.test/checkout/',runScripts:'dangerously',beforeParse(w){w.HTMLDialogElement.prototype.showModal=function(){this.open=true;};w.HTMLDialogElement.prototype.close=function(){this.open=false;this.dispatchEvent(new w.Event('close'));};}});t.after(()=>dom.window.close());return dom.window;}
test('actual PHP footer ordering opens recovery, records close and preserves the checkout',t=>{
 const w=setup(t,markup()),d=w.document;d.querySelector('#ctwpml-view-auth a').click();
 assert.equal(d.querySelector('dialog').open,true,'The recovery link was intercepted but no dialog opened');
 assert.equal(d.querySelector('dialog [name=email]').value,'fixture@example.test');
 assert.equal(w.trace.filter(e=>e.name==='AUTH_RESET_OPEN').length,1);
 d.querySelector('[data-password-close]').click();assert.equal(d.querySelector('dialog').open,false);
 assert.equal(w.trace.filter(e=>e.name==='AUTH_RESET_CLOSE').length,1);assert.equal(d.querySelector('#checkout-kept').value,'Edited address');
});
test('script moved before late markup still binds once and opens/closes on repeated attempts',t=>{
 let html=markup();const scripts=[...html.matchAll(/<script>[\s\S]*?<\/script>/g)].map(x=>x[0]).join('');html=html.replace(/<script>[\s\S]*?<\/script>/g,'').replace('<dialog',scripts+'<dialog');
 const w=setup(t,html),d=w.document;
 for(let i=0;i<3;i++){d.querySelector('#ctwpml-view-auth a').click();assert.equal(d.querySelector('dialog').open,true);d.querySelector('[data-password-close]').click();}
 assert.equal(w.trace.filter(e=>e.name==='AUTH_RESET_OPEN').length,3);assert.equal(w.trace.filter(e=>e.name==='AUTH_RESET_CLOSE').length,3);
});
for(const mode of ['missing','unsupported'])test(`${mode} dialog keeps native recovery link and records fallback`,t=>{
 const w=setup(t,mode==='missing'?markup().replace(/<dialog\b[\s\S]*?<\/dialog>/,''):markup()),d=w.document;
 if(mode==='unsupported')d.querySelector('dialog').showModal=undefined;
 const event=new w.MouseEvent('click',{bubbles:true,cancelable:true});d.querySelector('#ctwpml-view-auth a').dispatchEvent(event);
 assert.equal(event.defaultPrevented,false);assert.ok(w.trace.some(e=>e.name==='AUTH_RESET_OPEN_ERROR'&&e.ok===false));
 assert.ok(w.trace.some(e=>e.name==='AUTH_RESET_FALLBACK'&&e.data.reason==='native_link'));
});
