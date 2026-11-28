const{test}=require('node:test'),assert=require('node:assert/strict'),{readFileSync}=require('node:fs'),{spawnSync}=require('node:child_process'),{JSDOM}=require('jsdom');
const markup=spawnSync(process.env.VAULT_PHP,['tests/recovery.test.php','--markup'],{encoding:'utf8'});assert.equal(markup.status,0,markup.stderr);
const until=async fn=>{for(let i=0;i<200&&!fn();i++)await new Promise(r=>setTimeout(r,5));assert.ok(fn());};
function setup(t){
 const dom=new JSDOM(markup.stdout,{url:'https://shop.example.test/recovery/',runScripts:'outside-only',pretendToBeVisual:true});t.after(()=>dom.window.close());const w=dom.window,d=w.document,calls=[],opened=[];w.matchMedia=()=>({matches:false});w.ctwpmlRecoveryAdmin={url:'/ajax',nonce:'fixture'};w.open=(...args)=>{opened.push(args);return null;};
 const row={id:1,contact:{name:'Marina',email:'fixture@example.test',phone:'+5511999990000'},context:{items:[],total:95,freight:15,shipping:'Motoboy'},state:'attention',revision:1,attempts:2,has_error:0,order_id:0,manual_order_id:0,updated_at:'2026-11-28 12:00:00'};
 const offer={id:42,code:'PURASORTE',minutes:3,state:'ready',url:'https://shop.example.test/?ctwpml_offer=example'};
 w.fetch=async(url,opts)=>{const f=opts.body,op=f.get('operation');calls.push({op,f});let data;
  if(f.get('action')==='ctwpml_recovery_admin')data=op==='detail'?{attempts:[]}:{rows:[row],count:1,stats:{people:1,devices:[]},settings:{enabled:true,idle:15}};
  else if(op==='config')data={settings:{enabled:true,minutes:3,message:'Oi {nome}, use {cupom}: {link}'},coupons:[{id:7,code:'PURASORTE',controlled:true}]};
  else if(op==='campaign_list')data={campaigns:[{id:7,name:'Campanha de teste',code:'purasorte',minutes:3,active:true,url:'https://shop.example.test/?ctwpml_campaign=fixture'}]};
  else if(op==='draft')data={message:'Oi {nome}, use {cupom}: {link}',revision:1,offer};
  else if(op==='save_draft')data={revision:2};else if(op==='contact')data={recorded:true};
  else if(op==='metrics')data={cohort:{people:10,created:5,paid:3,provisional:2},money:[{currency:'BRL',recovered:720,manual:450,offer:270,orders:8}],potential:1900,potential_currency:'BRL',potential_incomplete:0,orders:[{order_id:1042,total:180,freight:15,refunded:0,currency:'BRL',manual:1,offer_id:42}],since:'2026-11-28',timezone:'America/Sao_Paulo'};
  else data={offer};return{ok:true,json:async()=>({success:true,data})};
 };
 w.eval(readFileSync('assets/js/recovery-offers-admin.js','utf8'));w.eval(readFileSync('assets/js/recovery-admin.js','utf8'));return{w,d,calls,opened};
}
test('message survives header collapse and list redraw; WhatsApp uses edited text and does not send',async t=>{
 const c=setup(t);await until(()=>c.d.querySelector('.cr-case'));c.d.querySelector('.cr-row .cr-name').click();await until(()=>[...c.d.querySelectorAll('.cr-offer-editor button')].some(b=>b.textContent==='Salvar rascunho'&&!b.disabled));
 const textarea=c.d.querySelector('.cr-offer-editor textarea');textarea.value='Olá {nome}! {cupom} por {prazo}: {link}';textarea.dispatchEvent(new c.w.Event('input'));
 c.d.querySelector('.cr-expand').click();c.d.querySelector('.cr-expand').click();assert.match(c.d.querySelector('.cr-offer-editor textarea').value,/Olá/);
 [...c.d.querySelectorAll('.cr-offer-editor button')].find(b=>b.textContent==='Abrir no WhatsApp').click();await until(()=>c.opened.length===1);
 const url=new URL(c.opened[0][0]);assert.equal(url.hostname,'wa.me');assert.match(url.searchParams.get('text'),/Olá Marina! PURASORTE por 3 minutos:/);assert.equal(c.opened[0][2],'noopener,noreferrer');
 assert.ok(c.d.querySelector('.cr-detail'));await until(()=>c.calls.some(x=>x.op==='contact'));
});
test('conversion counts people, finance keeps manual and offer subtotals and expandable order detail',async t=>{
 const c=setup(t);await until(()=>c.d.querySelector('.cr-case'));c.d.querySelector('[data-report="conversion"]').click();await until(()=>c.d.querySelector('[data-recovery-report]').textContent.includes('30.0%'));
 c.d.querySelector('[data-report="money"]').click();await until(()=>c.d.querySelector('.cr-money-order'));assert.match(c.d.querySelector('[data-recovery-report]').textContent,/720,00/);assert.equal(c.d.querySelectorAll('.cr-money-order').length,1);c.d.querySelector('[data-report="queue"]').click();assert.equal(c.d.querySelector('[data-recovery-report]').hidden,true);
});


test('campaign tab reuses coupons, preserves draft on queue refresh and creates an independent shared link',async t=>{
 const c=setup(t);await until(()=>c.d.querySelector('.cr-case'));c.d.querySelector('[data-report="campaigns"]').click();await until(()=>c.d.querySelector('[aria-label="Nome da campanha"]'));
 const name=c.d.querySelector('[aria-label="Nome da campanha"]');name.value='E-mail de novembro';name.dispatchEvent(new c.w.Event('input'));
 const coupon=c.d.querySelector('[aria-label="Cupom da campanha"]');coupon.value='7';coupon.dispatchEvent(new c.w.Event('change'));
 c.d.querySelector('#ctwpml-recovery').dispatchEvent(new c.w.Event('ctwpml:recovery-refreshed'));assert.equal(c.d.querySelector('[aria-label="Nome da campanha"]').value,'E-mail de novembro');
 c.d.querySelector('[aria-label="Nome da campanha"]').form.dispatchEvent(new c.w.Event('submit',{cancelable:true}));await until(()=>c.calls.some(x=>x.op==='campaign_create'));
 const req=c.calls.find(x=>x.op==='campaign_create').f;assert.equal(req.get('name'),'E-mail de novembro');assert.equal(req.get('coupon'),'7');assert.equal(req.get('id'),null);
 assert.match(c.d.querySelector('[aria-label="Link da campanha Campanha de teste"]').value,/ctwpml_campaign/);
});
