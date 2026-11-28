(()=>{
    'use strict';
    const cfg=window.ctwpmlRecoveryOffer;if(!cfg)return;
    let pending=false,state=null,received=0,remaining=0,expiredRequested=false,startAttempted=false;
    const make=(tag,text,cls)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;if(cls)n.className=cls;return n;};
    const shell=make('section',undefined,'ctwpml-offer-widget');shell.hidden=true;shell.setAttribute('aria-label','Oferta de recuperação');
    const track=make('div',undefined,'cro-track'),bar=make('span');track.append(bar);
    const row=make('div',undefined,'cro-line'),coupon=make('div'),code=make('b'),applied=make('span','Aplicado'),prices=make('div'),before=make('del'),after=make('b'),saving=make('div',undefined,'cro-saving'),label=make('span','Economizou'),saved=make('b'),clock=make('strong',undefined,'cro-clock');
    coupon.append(code,applied);prices.append(before,after);saving.append(label,saved);row.append(coupon,prices,saving,clock);shell.append(track,row);
    const actions=make('div',undefined,'cro-actions'),notice=make('p');notice.setAttribute('role','status');
    const apply=make('button','Aplicar cupom'),keep=make('button','Manter desconto atual'),replace=make('button','Trocar cupom'),retry=make('button','Usar mais uma chance');retry.hidden=true;for(const b of [apply,keep,replace,retry])b.type='button';actions.append(notice,apply,keep,replace,retry);shell.append(actions);
    let mountFrame=0;
    const visible=n=>n&&!n.hidden&&n.getClientRects().length&&getComputedStyle(n).visibility!=='hidden';
    function paymentPhase(){const root=document.getElementById('ctwpml-root');return !!root&&['payment','review'].some(view=>visible(root.querySelector('#ctwpml-view-'+view)));}
    const wooUpdating=()=>!!window.CCCheckoutTabsState?.isUpdateCheckoutInProgress?.();
    function phase(){
        const eligible=paymentPhase();
        if(!eligible)shell.hidden=true;
        else if(state&&state.state!=='kept')shell.hidden=!['active','available','conflict','expired','ineligible','busy','unavailable'].includes(state.state);
        if(eligible&&state?.state==='available'&&!startAttempted&&!pending&&!wooUpdating()&&!document.hidden){startAttempted=true;applyOffer(false);}
    }
    function mount(){
        mountFrame=0;
        const root=document.getElementById('ctwpml-root');
        const summary=root?.querySelector('.ctwpml-desktop-summary');
        const sticky=root?.querySelector('.ctwpml-review-sticky-footer.is-visible');
        const confirm=root?.querySelector('#ctwpml-review-confirm');
        const footers=root?[...root.querySelectorAll('.ctwpml-payment-footer,.ctwpml-footer')]:[];
        const desktop=innerWidth>=1024&&visible(summary);
        const target=desktop?summary:visible(sticky)?sticky:visible(confirm)?confirm.parentElement:footers.find(visible)||root||document.querySelector('main')||document.body;
        shell.classList.toggle('cro-at-actions',!desktop&&target!==root&&target!==document.body&&target!==document.querySelector('main'));
        document.querySelectorAll('.cro-summary-host').forEach(n=>{if(n!==target)n.classList.remove('cro-summary-host');});
        if(desktop&&!target.classList.contains('cro-summary-host'))target.classList.add('cro-summary-host');
        if(shell.parentElement!==target||target.firstElementChild!==shell)target.prepend(shell);
        phase();
    }
    function scheduleMount(){if(!mountFrame)mountFrame=requestAnimationFrame(mount);}
    mount();
    new MutationObserver(records=>{
        if(records.some(r=>!shell.contains(r.target)&&r.target!==shell&&!(r.type==='childList'&&[...r.addedNodes,...r.removedNodes].every(n=>n===shell))))scheduleMount();
    }).observe(document.body,{subtree:true,childList:true,attributes:true,attributeFilter:['class','style','hidden']});
    window.addEventListener('resize',scheduleMount,{passive:true});
    window.addEventListener('scroll',scheduleMount,{passive:true});
    function money(amount,currency){try{return new Intl.NumberFormat('pt-BR',{style:'currency',currency}).format(Number(amount));}catch(_){return String(amount);}}
    function paint(data){
        state=data;received=performance.now();remaining=Math.max(0,Number(data.deadline||0)-Number(data.now||0));expiredRequested=false;
        shell.hidden=!['active','conflict','available'].includes(data.state);row.hidden=track.hidden=data.state!=='active';actions.hidden=data.state==='active';
        retry.hidden=true;keep.hidden=replace.hidden=data.state!=='conflict';apply.hidden=data.state!=='available';
        if(data.state==='conflict')notice.textContent='Você já usa '+data.existing.join(', ')+'. Deseja trocar por '+data.code+'? O desconto atual será removido somente com sua confirmação.';
        else if(data.state==='available')notice.textContent='Seu cupom de recuperação está disponível. Aplique para iniciar o prazo.';
        else if(data.state==='ineligible')showNotice('O carrinho ainda não atende às regras do cupom. Você pode continuar comprando.');
        else if(data.state==='expired'){showNotice(Number(data.chances_left)>0?'Este prazo terminou. Você pode usar outra chance sem sair daqui.':'As três chances terminaram. Seu carrinho foi preservado; fale com a loja se precisar.');retry.hidden=!(Number(data.chances_left)>0);retry.textContent=Number(data.chances_left)===1?'Usar minha última chance':'Usar mais uma chance';}
        else if(data.state==='busy')showNotice('A oferta está sendo atualizada. Tente novamente.');
        if(data.state==='active'){
            code.textContent=String(data.code).toUpperCase();before.textContent=money(data.before,data.currency);after.textContent=money(data.after,data.currency);saved.textContent=money(data.saved,data.currency);
            before.hidden=Number(data.saved)<=0;label.textContent=Number(data.saved)>0?'Economizou':'Sem redução';saved.hidden=Number(data.saved)<=0;
            before.setAttribute('aria-label','Antes do cupom: '+before.textContent);after.setAttribute('aria-label',(data.shipping_pending?'Total parcial, frete a calcular: ':'Total com desconto: ')+after.textContent);
            applied.textContent=(data.shipping_pending?'Frete a calcular':'Aplicado')+' · '+(data.chance||1)+'/3';tick();scheduleMount();
        }
        phase();
    }
    function showNotice(text){const n=document.querySelector('[data-ro-notice]')||notice;n.textContent=text;if(n===notice){shell.hidden=false;row.hidden=track.hidden=true;actions.hidden=false;apply.hidden=keep.hidden=replace.hidden=true;}}
    async function request(operation,extra={}){
        if(pending)return null;pending=true;[apply,keep,replace,retry,...document.querySelectorAll('[data-ro-activate]')].forEach(b=>b.disabled=true);
        const f=new FormData();for(const[k,v]of Object.entries({action:'ctwpml_recovery_offer',nonce:cfg.nonce,proof:cfg.proof,operation,...extra}))f.set(k,String(v));
        const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),15000);
        try{const r=await fetch(cfg.url,{method:'POST',body:f,credentials:'same-origin',cache:'no-store',signal:controller.signal});const body=await r.json();if(!r.ok||!body.success)throw new Error(body.data?.message||'Não foi possível consultar a oferta. Tente novamente.');return body.data;}
        finally{clearTimeout(timeout);pending=false;[apply,keep,replace,retry,...document.querySelectorAll('[data-ro-activate]')].forEach(b=>b.disabled=false);}
    }
    async function refresh(){if(document.hidden||pending)return;try{const next=await request('status');if(next){const expired=state?.state==='active'&&next.state!=='active';paint(next);if(expired&&window.jQuery)window.jQuery(document.body).trigger('update_checkout');}}catch(_){/* Keep the last display until its server deadline; never block checkout with observation. */}}
    async function applyOffer(replaceCurrent,operation='apply'){if(!paymentPhase())return;try{const next=await request(operation,{replace:replaceCurrent?1:0});if(next){paint(next);if(next.state==='active'&&window.jQuery)window.jQuery(document.body).trigger('update_checkout');}}catch(e){showNotice(e.message);}}
    apply.onclick=()=>applyOffer(false);replace.onclick=()=>applyOffer(true);keep.onclick=()=>{shell.hidden=true;state={state:'kept'};};
    retry.onclick=()=>applyOffer(false,'retry');
    for(const button of document.querySelectorAll('[data-ro-activate]'))button.addEventListener('click',async()=>{
        try{const data=await request('activate');if(data?.redirect)window.location.assign(data.redirect);}catch(e){showNotice(e.message);}
    });
    function tick(){if(state?.state!=='active')return;const seconds=Math.max(0,Math.ceil(remaining-(performance.now()-received)/1000));clock.textContent=String(Math.floor(seconds/60)).padStart(2,'0')+':'+String(seconds%60).padStart(2,'0');bar.style.width=Math.min(100,state.duration?seconds/state.duration*100:0)+'%';bar.classList.toggle('cro-last',seconds<=60);if(!seconds){shell.hidden=true;if(!expiredRequested){expiredRequested=true;refresh();}}}
    setInterval(()=>{if(!document.hidden)tick();},1000);setInterval(refresh,20000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
    if(window.jQuery)window.jQuery(document.body).on('updated_checkout.ctwpmlOffer added_to_cart.ctwpmlOffer removed_from_cart.ctwpmlOffer',refresh);
    if(!document.querySelector('[data-ro-activate]'))refresh();
})();
