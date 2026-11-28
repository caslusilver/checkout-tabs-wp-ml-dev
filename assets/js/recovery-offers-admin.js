(()=>{
    'use strict';
    const root=document.getElementById('ctwpml-recovery');if(!root)return;
    const q=s=>root.querySelector(s),el=(tag,text,cls)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=String(text);if(cls)n.className=cls;return n;};
    const drafts=new Map();let settings=null,coupons=[],report='queue',metricsBusy=false;
    const notice=t=>{q('[data-notice]').textContent=t;};
    const money=(n,c='BRL')=>{try{return Number(n).toLocaleString('pt-BR',{style:'currency',currency:c});}catch(_){return String(n)+' '+c;}};
    const button=(text,fn)=>{const b=el('button',text);b.type='button';b.onclick=fn;return b;};
    async function request(operation,values={}){
        const cfg=window.ctwpmlRecoveryAdmin,f=new FormData();for(const[k,v]of Object.entries({action:'ctwpml_recovery_offers',nonce:cfg.nonce,operation,...values}))f.set(k,String(v));
        const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),20000);
        try{const r=await fetch(cfg.url,{method:'POST',body:f,credentials:'same-origin',cache:'no-store',signal:controller.signal}),body=await r.json();if(!r.ok||!body.success)throw new Error(body.data?.message||'Não foi possível concluir. Confira sua sessão e tente novamente.');return body.data;}
        finally{clearTimeout(timeout);}
    }
    const configPromise=request('config').then(data=>{
        settings=data.settings;coupons=data.coupons||[];
        const f=q('[data-campaign-form]');f.elements.enabled.checked=settings.enabled;f.elements.minutes.value=settings.minutes;f.elements.message.value=settings.message;
        if(data.more)notice('Exibindo os 100 cupons mais recentes.');
        return data;
    }).catch(e=>{notice(e.message);return null;});
    async function copying(text){try{await navigator.clipboard.writeText(text);notice('Copiado.');}catch(_){notice('Cópia automática indisponível. Selecione o texto no campo e copie.');}}
    function draft(row){if(!drafts.has(row.id))drafts.set(row.id,{message:null,revision:0,offer:null,dirty:false});return drafts.get(row.id);}
    function textFor(row,d){const replacements={nome:row.contact.name||'',cupom:d.offer?.code||'',prazo:(d.offer?.minutes||settings?.minutes||3)+' minutos',link:d.offer?.url||''};return String(d.message??settings?.message??'').replace(/\{(nome|cupom|prazo|link)\}/g,(_,k)=>replacements[k]);}
    function field(label,node){const l=el('label',label);l.append(node);return l;}
    function detail(row,out){
        const d=draft(row),block=el('section',undefined,'cr-offer-editor');block.dataset.draftCase=String(row.id);
        block.append(el('h2','Mensagem e oferta de recuperação'));
        const message=el('textarea');message.rows=4;message.maxLength=3000;message.setAttribute('aria-label','Mensagem para este atendimento');message.value=d.message??settings?.message??'';
        message.oninput=()=>{d.message=message.value;d.dirty=true;};
        const url=el('input');url.readOnly=true;url.setAttribute('aria-label','Link de recuperação');url.value=d.offer?.url||'';
        const coupon=el('select');coupon.setAttribute('aria-label','Cupom da oferta');coupon.append(el('option','Escolha um cupom'));
        const couponSearch=el('input');couponSearch.type='search';couponSearch.placeholder='Buscar cupom pelo código';couponSearch.setAttribute('aria-label','Buscar cupom pelo código');couponSearch.value=d.query||'';
        const findCoupon=button('Buscar cupom',async()=>{findCoupon.disabled=true;try{d.query=couponSearch.value;const data=await request('config',{query:d.query});coupon.replaceChildren(el('option','Escolha um cupom'));for(const c of data.coupons){const o=el('option',c.code);o.value=c.id;coupon.append(o);}notice(data.more?'Mais de 100 cupons. Refine o código.':'Cupons encontrados: '+data.coupons.length);}catch(e){notice(e.message);}finally{findCoupon.disabled=false;}});
        const mode=el('select');for(const[value,label]of [['restore','Retomar produtos desta tentativa'],['later','Escolher produtos depois']]){const o=el('option',label);o.value=value;mode.append(o);}
        const minutes=el('input');minutes.type='number';minutes.min='1';minutes.max='60';minutes.value=String(d.minutes||settings?.minutes||3);
        const confirm=el('input');confirm.type='checkbox';confirm.checked=!!d.control;
        const confirmLabel=field('Restringir este cupom a ofertas válidas de recuperação. Fora delas ele não poderá ser digitado manualmente.',confirm);
        const status=el('p',d.offer?'Oferta '+d.offer.state+' · '+d.offer.minutes+' minutos':'Sem oferta criada','cr-muted');
        const controls=el('div',undefined,'cr-detail-actions');
        async function action(fn){if(d.busy)return;if(!d.hydrated){notice(d.loadError||'Aguarde o carregamento do atendimento.');return;}d.busy=true;controls.querySelectorAll('button').forEach(b=>b.disabled=true);try{await fn();}catch(e){notice(e.message);}finally{d.busy=false;root.querySelectorAll('[data-draft-case="'+row.id+'"] .cr-detail-actions button').forEach(b=>b.disabled=false);}}
        const save=button('Salvar rascunho',()=>action(async()=>{const data=await request('save_draft',{id:row.id,revision:d.revision,message:message.value});d.revision=data.revision;d.dirty=false;notice('Rascunho salvo neste atendimento.');}));
        const create=button(d.offer?'Liberar nova oferta':'Criar oferta',()=>action(async()=>{
            if(d.offer&&!window.confirm('Liberar uma nova oportunidade? O prazo da anterior não será reiniciado e pedidos emitidos serão preservados.'))return;
            const data=await request('create',{id:row.id,coupon:coupon.value,mode:mode.value,minutes:minutes.value,control_confirmed:confirm.checked?1:0});d.offer=data.offer;url.value=data.offer.url;status.textContent='Oferta criada · prazo começa na aplicação válida';create.textContent='Liberar nova oferta';notice('Oferta criada. Copie o link ou prepare a conversa. O texto editado foi preservado.');
        }));
        const whats=button('Abrir no WhatsApp',()=>action(async()=>{
            const rawPhone=String(row.contact.phone||'').trim(),phone=rawPhone.replace(/\D/g,'');
            if(phone.length<10||phone.length>15||(!rawPhone.startsWith('+')&&!(phone.startsWith('55')&&phone.length>=12))){notice('Confira o telefone com DDI. Você ainda pode copiar a mensagem.');return;}
            const text=textFor(row,d);if(/\{link\}/.test(String(d.message))&&!d.offer?.url){notice('Crie a oferta antes de compartilhar uma mensagem com {link}.');return;}
            // Open synchronously from the gesture; only prefill, never send on the operator's behalf.
            const tab=window.open('https://wa.me/'+phone+'?text='+encodeURIComponent(text),'_blank','noopener,noreferrer');
            try{await request('contact',{id:row.id});notice('Conversa preparada. Confirme o envio no WhatsApp; abertura não comprova entrega.');}catch(e){notice('Conversa preparada, mas não foi possível registrar o atendimento.');}
        }));
        controls.append(create,save,button('Copiar link',()=>d.offer?.url?copying(d.offer.url):notice('Crie uma oferta primeiro.')),button('Copiar mensagem',()=>copying(textFor(row,d))),whats);
        block.append(field('Mensagem editável',message),el('p','Variáveis: {nome}, {cupom}, {prazo}, {link}. Texto preservado ao recolher o cartão.','cr-muted'),field('Buscar cupom',couponSearch),findCoupon,field('Cupom da loja',coupon),field('Destino',mode),field('Prazo em minutos',minutes),confirmLabel,status,field('Link de recuperação',url),controls);out.append(block);
        const retain=()=>{d.coupon=coupon.value;d.mode=mode.value;d.minutes=minutes.value;d.control=confirm.checked;};for(const n of [coupon,mode,minutes,confirm])n.addEventListener('change',retain);
        configPromise.then(()=>{if(!block.isConnected)return;for(const c of coupons){const o=el('option',c.code+(c.controlled?' · recuperação':''));o.value=c.id;coupon.append(o);}coupon.value=d.coupon||'';mode.value=d.mode||d.offer?.mode||'restore';if(d.message===null)message.value=settings?.message||'';});
        if(!d.loaded){d.loaded=true;d.loadError='';d.loading=request('draft',{id:row.id}).then(data=>{d.hydrated=true;d.revision=data.revision;d.offer=d.offer||data.offer;if(!d.dirty){d.message=data.message;if(message.isConnected)message.value=d.message;}if(url.isConnected)url.value=d.offer?.url||'';if(d.offer){if(mode.isConnected&&!d.mode)mode.value=d.offer.mode||'restore';if(create.isConnected)create.textContent='Liberar nova oferta';if(status.isConnected)status.textContent='Oferta '+d.offer.state+' · '+(d.offer.mode==='later'?'Escolher produtos depois':'Retomar produtos')+' · '+d.offer.minutes+' minutos';}}).catch(e=>{d.loaded=false;d.loadError=e.message;notice(e.message);});}
        if(!d.hydrated||d.busy){controls.querySelectorAll('button').forEach(b=>b.disabled=true);d.loading?.finally(()=>{if(controls.isConnected)controls.querySelectorAll('button').forEach(b=>b.disabled=!d.hydrated||!!d.busy);});}
    }
    window.ctwpmlRecoveryOffersAdmin={detail};
    q('[data-campaign-form]').onsubmit=async e=>{e.preventDefault();const f=e.target,b=f.querySelector('button');b.disabled=true;try{const data=await request('settings',{enabled:f.elements.enabled.checked?1:0,minutes:f.elements.minutes.value,message:f.elements.message.value});settings=data.settings;notice('Configuração das ofertas salva. Ofertas já aplicadas mantêm o prazo.');}catch(error){notice(error.message);}finally{b.disabled=false;}};
    function stat(label,value,sub){const a=el('article');a.append(el('span',label),el('strong',value),el('small',sub));return a;}
    async function showReport(){
        const panel=q('[data-recovery-report]');panel.hidden=report==='queue';root.classList.toggle('cr-report-open',report!=='queue');if(report==='queue'||metricsBusy)return;metricsBusy=true;panel.textContent='Carregando indicadores…';
        try{
            const data=await request('metrics',{days:q('[data-period]').value});if(report==='queue')return;panel.replaceChildren();
            const cards=el('div',undefined,'cr-finance-metrics');
            if(report==='conversion'){
                const c=data.cohort,people=Number(c.people||0),rate=n=>people?(100*Number(n||0)/people).toFixed(1)+'%':'Sem dados';
                panel.append(el('h2','Conversão do checkout em até 24 horas'),el('p',data.definition));cards.append(stat('Pessoas identificadas',people,'Deduplicadas no período'),stat('Geraram pedido',rate(c.created),Number(c.created||0)+' pessoas'),stat('Pagamento aprovado',rate(c.paid),Number(c.paid||0)+' pessoas'));panel.append(cards,el('p',Number(c.provisional||0)+' pessoas em janelas ainda abertas. Resultados provisórios.','cr-muted'),el('p','A coleta começa nesta versão. Não é conversão de todos os visitantes do site.','cr-muted'));
            }else{
                panel.append(el('h2','Quanto voltou para a loja?'));
                for(const m of data.money)cards.append(stat('Receita recuperada · '+m.currency,money(m.recovered,m.currency),m.orders+' pedidos pagos; reembolsos abatidos'),stat('Atendimento manual',money(m.manual,m.currency),'Inclui manual + oferta, sem duplicação'),stat('Oferta sem atendimento manual',money(m.offer,m.currency),'Outros pedidos pagos'));
                if(!data.money.length)cards.append(stat('Receita recuperada','Sem pagamentos','Encerrar atendimento não comprova receita'));
                cards.append(stat('Potencial em aberto',money(data.potential,data.potential_currency),'Último carrinho conhecido por perfil; estimativa'));
                panel.append(cards,el('p','Valores pagos após descontos e reembolsos. O total inclui frete; não representa lucro. Potencial em aberto não é perda definitiva.','cr-muted'));
                if(data.potential_incomplete||data.potential_truncated)panel.append(el('p','Existem valores/fretes incompletos'+(data.potential_truncated?' ou mais de 1.000 carrinhos; estimativa parcial.':'.'),'cr-muted'));
                for(const o of data.orders){const details=el('details',undefined,'cr-money-order'),summary=el('summary','Pedido #'+o.order_id+' · '+money(Math.max(0,o.total-o.refunded),o.currency));details.append(summary,el('p',o.manual?'Atendimento manual'+(o.offer_id?' + oferta':''):'Link de oferta'),el('p','Total: '+money(o.total,o.currency)+' · Frete incluído: '+money(o.freight,o.currency)+' · Reembolsos: '+money(o.refunded,o.currency)));panel.append(details);}
                if(data.orders.length===50)panel.append(el('p','Exibindo os 50 pedidos mais recentes. Totais consideram todo o período.','cr-muted'));
            }
            panel.append(el('p','Período iniciado em '+data.since+' UTC · exibição: '+data.timezone+'. Atribuição não comprova incremento de vendas.','cr-muted'));
        }catch(e){panel.textContent=e.message;}finally{metricsBusy=false;}
    }
    root.querySelectorAll('[data-report]').forEach(b=>b.onclick=()=>{report=b.dataset.report;root.querySelectorAll('[data-report]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));showReport();});
    q('[data-period]').addEventListener('change',showReport);
    root.addEventListener('ctwpml:recovery-refreshed',()=>{if(report!=='queue')showReport();});
})();
