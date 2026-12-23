/* Optional regional estimates. No cart writes and no freteData/global checkout mutations. */
(() => {
    'use strict';
    const widgets = new Map(),memory=new Map(), labels = {motoboy: 'Flash', sedex: 'Sedex', pacmini: 'PAC Mini'};
    const ttl = 1800000, clock = () => Date.now();
    const uuid = () => crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => { const n=Math.floor(Math.random()*16);return (c==='x'?n:(n&3)|8).toString(16); });
    let entryShown = false, active = null, revealTimer = 0, reveal = null;
    function hideReveal() { clearTimeout(revealTimer); if (!reveal) return;try { if(reveal.matches(':popover-open'))reveal.hidePopover(); } catch (_) {} reveal.hidden = true; }
    function flashReveal(asset) {
        hideReveal();
        if (!reveal) {
            reveal = document.createElement('div'); reveal.className = 'ctwpml-flash-reveal'; reveal.setAttribute('popover','manual'); reveal.setAttribute('aria-hidden','true');
            const bolt=document.createElement('img'),message=document.createElement('div'),brand=document.createElement('span'),title=document.createElement('strong'),subtitle=document.createElement('span');
            bolt.className='cq-reveal-bolt';bolt.alt='';message.className='cq-reveal-message';brand.className='cq-reveal-brand';brand.textContent='ϟ FLASH';title.textContent='Seu pedido pode chegar hoje';subtitle.textContent='Disponível para sua região.';message.append(brand,title,subtitle);reveal.append(bolt,message);document.body.append(reveal);
        }
        reveal.querySelector('img').src=asset;reveal.hidden=false;
        try { reveal.showPopover(); } catch (_) { /* Fixed body portal supports older browsers too. */ }
        revealTimer=setTimeout(hideReveal,2300);
    }
    const money = value => new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}).format(value);
    const digits = value => String(value||'').replace(/\D/g,'').slice(0,8);
    const mask = value => value.length>5?value.slice(0,5)+'-'+value.slice(5):value;
    function init(root) {
        if (widgets.has(root)) return;
        let config;try { config=JSON.parse(root.dataset.config); } catch (_) { return; }
        if (!config.quote) return;
        const q = selector => root.querySelector(selector), dialog=q('[data-quote-dialog]');
        if (!dialog) return;
        const input=dialog.querySelector('input'),submit=dialog.querySelector('[data-quote-submit]'),error=dialog.querySelector('[data-quote-error]');
        const key='ctwpml_product_quote_v2:'+config.quote.scope,skipKey=key+':skip',operation=uuid();
        let record=null,busy=false,controller=null,requestNo=0,blockedUntil=0,scheduleBusy=false,scheduleRetry=0,sequence=0,events=[],logTimer=0,logBusy=false,removed=false;
        let dispatch=config.quote.dispatch,dispatchUntil=clock()+Math.min(60000,Math.max(0,(Number(dispatch.refresh_at)-clock()/1000)*1000));
        // A body portal avoids transform/overflow clipping from Elementor containers.
        document.body.append(dialog);
        function log(name, detail={}) {
            events.push({name,operation,version:config.quote.version,source:'browser',sequence:++sequence,...detail});events=events.slice(-45);
            clearTimeout(logTimer);logTimer=setTimeout(flush,1000);
        }
        async function flush(beacon=false) {
            if (!events.length||logBusy) return;
            const batch=events.splice(0,15),body=new FormData();
            Object.entries({action:'ctwpml_product_quote',command:'events',nonce:config.quote.nonce,operation,events:JSON.stringify(batch)}).forEach(([k,v])=>body.append(k,v));
            if (beacon&&navigator.sendBeacon) { try { if(navigator.sendBeacon(config.ajax,body))return; } catch (_) {} }
            logBusy=true;
            try { await fetch(config.ajax,{method:'POST',credentials:'same-origin',body,keepalive:true}); }
            catch (_) { /* Observation never blocks buying and contains no contact values. */ }
            finally { logBusy=false;if(events.length&&!document.hidden)logTimer=setTimeout(flush,1500); }
        }
        function read() {
            try {
                let data;try{data=JSON.parse(localStorage.getItem(key)||'null')||memory.get(key);}catch(_){data=memory.get(key);}
                if (!data||!/^\d{8}$/.test(data.cep)||!Number.isFinite(data.created)||!Number.isFinite(data.expires)||data.created>clock()+5000||data.expires<=clock()||data.expires>data.created+ttl+1000||!Array.isArray(data.methods)||data.methods.length>3) return null;
                if(data.methods.some(m=>!labels[m.id]||!Number.isFinite(m.price)||m.price<=0||m.price>100000||typeof m.deadline!=='string'||m.deadline.length>60))return null;
                return data;
            } catch (_) { return null; }
        }
        function save(data) { record=data;if(data)memory.set(key,data);else memory.delete(key);try { if(data)localStorage.setItem(key,JSON.stringify(data));else localStorage.removeItem(key); } catch (_) {} }
        function adoptSchedule(){const saved=record?.schedule;if(saved&&typeof saved.today==='boolean'&&Number.isFinite(saved.next_at)&&typeof saved.label==='string'&&saved.label.length<100&&record.scheduleExpires>clock()&&record.scheduleExpires<=clock()+60000){dispatch=saved;dispatchUntil=record.scheduleExpires;}}
        function share() { for(const widget of widgets.values())if(widget.key===key)widget.reload(); }
        function expires() { if (record&&record.expires<=clock()) { save(null);log('CACHE_EXPIRED'); } }
        function render() {
            expires();
            const methods=record?.methods||[],motoboy=methods.find(m=>m.id==='motoboy'),postals=methods.filter(m=>m.id!=='motoboy');
            const today=!!motoboy&&dispatch?.today===true&&dispatchUntil>clock();
            const badge=q('[data-quote-badge]');
            if (badge) { badge.classList.toggle('cq-flash',!!motoboy);badge.classList.toggle('cq-postal',!motoboy&&!!postals.length);q('[data-quote-brand]').textContent=motoboy?'FLASH':postals.length?'CORREIOS':'FRETE';q('[data-quote-caption]').textContent=today?'Receba hoje':motoboy?'Veja o próximo envio':postals.length?'Veja as opções':'Consulte seu CEP'; }
            q('[data-quote-destination]').textContent=record?'Entrega no CEP '+mask(record.cep):'Prazo e frete para sua região';q('[data-quote-open]').textContent=record?'Alterar CEP':'Informar CEP';
            const results=q('[data-quote-results]');results.replaceChildren();
            if (motoboy) {
                const line=document.createElement('div'),title=document.createElement('strong'),departure=document.createElement('small');line.className='cq-flash-method';title.textContent='Flash · '+money(motoboy.price)+' · '+(today?'Receba hoje':'Receba no próximo dia de envio');
                departure.textContent=dispatchUntil>clock()&&dispatch?.next_at?'Envio a partir de '+dispatch.label+'.':'Horário de envio a confirmar.';
                line.append(title,departure);results.append(line);
            }
            if (postals.length) {
                if(motoboy){const title=document.createElement('span');title.className='cq-postal-heading';title.textContent='Também disponível pelos Correios';results.append(title);}
                const list=document.createElement('div');list.className='cq-methods';
                for(const method of postals){const row=document.createElement('div'),title=document.createElement('strong'),deadline=document.createElement('span');title.textContent=labels[method.id]+' · '+money(method.price);deadline.textContent=method.deadline||'Prazo a confirmar';row.append(title,deadline);list.append(row);}results.append(list);
            }
            if (!methods.length) { const text=document.createElement('span');text.textContent=record?'Sem opções para este CEP no momento. Você pode consultar outro CEP.':'Informe seu CEP para consultar.';results.append(text); }
            q('[data-quote-validity]').textContent=record?'Cotação regional estimada · válida por mais '+Math.max(1,Math.ceil((record.expires-clock())/60000))+' min. Frete final no checkout.':'';
        }
        function setBusy(value) { busy=value;submit.disabled=value||blockedUntil>clock();submit.setAttribute('aria-busy',String(value));submit.textContent=value?'Calculando frete…':blockedUntil>clock()?'Aguarde '+Math.ceil((blockedUntil-clock())/1000)+' s':'Calcular frete'; }
        function cancel() { requestNo++;controller?.abort();controller=null;setBusy(false); }
        function dismiss() { cancel();dialog.close();try{localStorage.setItem(skipKey,String(clock()+ttl));}catch(_){}log('MODAL_DISMISSED');flush();if(active===widget)active=null; }
        function open(auto=false) {
            if (auto&&(document.querySelector('dialog[open]')||!root.getClientRects().length)) return;
            active?.close();active=widget;hideReveal();input.value=record?mask(record.cep):input.value;error.hidden=true;setBusy(false);
            positionDialog();if(!dialog.open)dialog.showModal();log('MODAL_OPEN');
        }
        function positionDialog(){const view=window.visualViewport;dialog.style.setProperty('--cq-viewport-height',(view?.height||innerHeight)+'px');dialog.style.setProperty('--cq-viewport-top',(view?.offsetTop||0)+'px');}
        window.visualViewport?.addEventListener('resize',positionDialog);window.visualViewport?.addEventListener('scroll',positionDialog);window.addEventListener('resize',positionDialog);
        async function send(command,fields={},signal) {
            const body=new FormData();Object.entries({action:'ctwpml_product_quote',command,product:config.product,nonce:config.quote.nonce,operation,...fields}).forEach(([k,v])=>body.append(k,v));
            const response=await fetch(config.ajax,{method:'POST',credentials:'same-origin',body,signal}),json=await response.json();
            if(!response.ok||!json.success){const e=new Error('quote_request_failed');e.publicMessage=json.data?.message||'Não foi possível consultar agora. Tente novamente ou continue sem informar.';e.status=response.status;e.retry=Number(json.data?.retry_after)||0;throw e;}
            return json.data;
        }
        async function refreshDispatch() {
            if (scheduleBusy||busy||document.hidden||!record?.methods.some(m=>m.id==='motoboy')||clock()<dispatchUntil||clock()<scheduleRetry)return;
            scheduleBusy=true;scheduleRetry=clock()+60000;
            const abort=new AbortController(),timeout=setTimeout(()=>abort.abort(),18000);
            try {const data=await send('dispatch',{},abort.signal);dispatch=data.dispatch;dispatchUntil=clock()+Math.min(60000,Math.max(5000,(dispatch.refresh_at-data.now)*1000));if(record){save({...record,schedule:dispatch,scheduleExpires:dispatchUntil});share();}log('DISPATCH_REFRESH');}
            catch (_) {dispatchUntil=0;log('DISPATCH_UNKNOWN');}
            finally {clearTimeout(timeout);scheduleBusy=false;render();}
        }
        dialog.querySelector('form').addEventListener('submit',async event=>{
            event.preventDefault();if(busy||blockedUntil>clock())return;
            const cep=digits(input.value);
            if(cep.length!==8){error.textContent='Informe um CEP com 8 dígitos.';error.hidden=false;log('INPUT_INVALID');return;}
            expires();
            if(record?.cep===cep){dialog.close();if(active===widget)active=null;render();log('CACHE_HIT',{result:'browser'});return;}
            save(null);share();error.hidden=true;setBusy(true);const abort=new AbortController();controller=abort;const id=++requestNo,started=performance.now(),timeout=setTimeout(()=>abort.abort(),18000);log('REQUEST_START');
            try {
                const data=await send('quote',{cep},abort.signal);
                if(id!==requestNo||digits(input.value)!==cep||removed)return;
                const remaining=Math.min(ttl,Math.max(0,(Number(data.expires_at)-Number(data.now))*1000));
                if(!remaining||!Array.isArray(data.methods))throw new Error('A cotação expirou. Consulte novamente.');
                const created=clock();dispatch=data.dispatch;dispatchUntil=clock()+Math.min(60000,Math.max(5000,(dispatch.refresh_at-data.now)*1000));save({cep,methods:data.methods,created,expires:created+remaining,schedule:dispatch,scheduleExpires:dispatchUntil});
                dialog.close();if(active===widget)active=null;share();render();log('REQUEST_RESULT',{result:data.cache,count:data.methods.length,duration:Math.round(performance.now()-started)});
                if(data.methods.some(m=>m.id==='motoboy')&&dispatch.today===true){const badge=q('[data-quote-badge] img');if(badge){flashReveal(badge.src);log('FLASH_SHOWN');q('[data-quote-validity]').setAttribute('role','status');}}
                flush();
            } catch(e) {
                if(id!==requestNo||removed)return;
                blockedUntil=e.status===429?clock()+Math.min(120,Math.max(1,e.retry||60))*1000:0;
                error.textContent=e.name==='AbortError'?'A consulta demorou. Tente novamente ou continue sem informar.':e.publicMessage||'Não foi possível consultar agora. Tente novamente ou continue sem informar.';error.hidden=false;log(e.name==='AbortError'?'REQUEST_TIMEOUT':'REQUEST_FAILED',{status:e.status||0,duration:Math.round(performance.now()-started)});
            } finally {clearTimeout(timeout);if(id===requestNo){controller=null;setBusy(false);}}
        });
        input.addEventListener('input',()=>{if(busy){cancel();log('REQUEST_CANCELLED');}const value=mask(digits(input.value));if(input.value!==value)input.value=value;});
        dialog.querySelectorAll('[data-quote-close]').forEach(button=>button.addEventListener('click',dismiss));
        dialog.addEventListener('cancel',event=>{event.preventDefault();dismiss();});
        dialog.addEventListener('click',event=>{if(event.target!==dialog)return;const r=dialog.getBoundingClientRect();if(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom)dismiss();});
        q('[data-quote-open]').addEventListener('click',()=>open());
        const widget={key,close:dismiss,reload:()=>{record=read();adoptSchedule();render();},destroy:()=>{removed=true;cancel();clearTimeout(logTimer);clearInterval(tick);window.visualViewport?.removeEventListener('resize',positionDialog);window.visualViewport?.removeEventListener('scroll',positionDialog);window.removeEventListener('resize',positionDialog);dialog.remove();if(active===widget)active=null;}};
        widgets.set(root,widget);record=read();adoptSchedule();render();if(record)log('CACHE_HIT',{result:'browser'});
        const tick=setInterval(()=>{if(document.hidden)return;if(blockedUntil>clock()||submit.disabled)setBusy(busy);if(record?.expires<=clock())render();if(record)refreshDispatch();},1000);
        window.addEventListener('storage',event=>{if(event.key===key){memory.delete(key);if(busy)cancel();widget.reload();}});
        window.addEventListener('pagehide',()=>{log('PAGE_EXIT');flush(true);});
        if(!entryShown){entryShown=true;let skipped=false;try{skipped=Number(localStorage.getItem(skipKey))>clock();}catch(_){}if(!record&&!skipped&&!window.elementorFrontend?.isEditMode?.())open(true);}
    }
    function scan() {for(const [root,widget]of widgets)if(!root.isConnected){widget.destroy();widgets.delete(root);}document.querySelectorAll('.ctwpml-grams[data-product-quote="1"]').forEach(init);}
    document.addEventListener('ctwpml:product-confirm',hideReveal);
    document.addEventListener('visibilitychange',()=>{if(document.hidden)hideReveal();});
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',scan);else scan();
    let scheduled=false;new MutationObserver(()=>{if(scheduled)return;scheduled=true;requestAnimationFrame(()=>{scheduled=false;scan();});}).observe(document.documentElement,{childList:true,subtree:true});
})();
