/* Delegation also covers order cards inserted later by AJAX. */
jQuery(function ($) {
    'use strict';
    const panel = document.querySelector('.painel-empacotamento');
    if (!panel || typeof packingPanelVars === 'undefined') return;
    let dialog, active = null, busy = false, opener, phase = '', controller;
    function viewport() {
        if (!dialog)return;
        dialog.style.setProperty('--ppwoo-editor-height',(window.visualViewport?.height||innerHeight)+'px');
        dialog.style.setProperty('--ppwoo-editor-top',(window.visualViewport?.offsetTop||0)+'px');
    }
    const fields = [
        ['first_name','Nome do cliente'],['last_name','Sobrenome do cliente'],
        ['recipient_first_name','Nome para entrega'],['recipient_last_name','Sobrenome para entrega'],
        ['dial_code','DDI do WhatsApp'],['phone','WhatsApp sem DDI'],
        ['address_1','Rua / endereço de entrega'],['number','Número do endereço'],
        ['neighborhood','Bairro'],['city','Cidade'],['state','Estado / UF'],['complement','Complemento']
    ];
    function node(tag, text, attrs = {}) {
        const el = document.createElement(tag); if (text) el.textContent = text;
        for (const [key,value] of Object.entries(attrs)) el.setAttribute(key,value); return el;
    }
    function message(text, error = false) { const el = dialog.querySelector('[data-editor-status]'); el.textContent = text; el.classList.toggle('is-error',error); }
    function loading(value) {
        busy = value; dialog.querySelector('.ppwoo-editor-spinner').hidden = !value;
        dialog.setAttribute('aria-busy',String(value));
        for (const input of dialog.querySelectorAll('input,button')) input.disabled = value && !(input.tagName==='BUTTON'&&input.type==='button'&&phase==='read');
    }
    async function api(command, payload) {
        phase=command; controller=new AbortController(); const request=controller, timeout=setTimeout(()=>request.abort(),15000);
        try {
        const response = await fetch(packingPanelVars.ajaxurl, {method:'POST',credentials:'same-origin',cache:'no-store',
            signal:request.signal,
            body:new URLSearchParams({action:'ppwoo_customer_edit',nonce:packingPanelVars.nonce,order_id:String(active.order_id),command,...(payload?{payload:JSON.stringify(payload)}:{})})});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.data?.message || 'Não foi possível salvar. Seus dados continuam no formulário.');
        return result.data;
        } finally { clearTimeout(timeout); if(controller===request)controller=null; }
    }
    function close() {
        if (busy && phase==='save') return;
        if (phase==='read')controller?.abort();
        dialog.close(); dialog.remove(); dialog = null; active = null;
        window.visualViewport?.removeEventListener('resize',viewport); window.visualViewport?.removeEventListener('scroll',viewport);
        if (opener?.isConnected) opener.focus();
    }
    async function open(button) {
        if (dialog) return;
        opener = button; active = {order_id:Number(button.dataset.customerEdit)};
        dialog = node('dialog',null,{class:'ppwoo-customer-editor','aria-labelledby':'ppwoo-editor-title'});
        const ownDialog=dialog;
        const form = node('form'); const heading = node('h2','Editar dados do pedido',{id:'ppwoo-editor-title'});
        const intro = node('p','A alteração será salva no pedido original e usada pelo WhatsApp e pelas automações. O CEP permanece como está.');
        const grid = node('div',null,{class:'ppwoo-editor-fields'});
        for (const [key,label] of fields) {
            const group = node('label',label); const input=node('input',null,{name:key,type:['phone','dial_code'].includes(key)?'tel':'text',maxlength:key==='phone'?'24':key==='dial_code'?'4':'150',autocomplete:'off'});
            if (key==='dial_code') { input.placeholder='+55'; input.inputMode='tel'; }
            if (key==='phone') { input.placeholder='DDD e número'; input.inputMode='tel'; }
            if (key==='first_name'||key==='dial_code'||key==='phone') input.required=true;
            group.append(input); grid.append(group);
        }
        const preview=node('p','',{'data-phone-preview':''});
        const updatePreview=()=>{ const dial=form.elements.namedItem('dial_code').value,phone=form.elements.namedItem('phone').value;preview.textContent=dial&&phone?'WhatsApp que será usado: '+dial+' '+phone:''; };
        form.addEventListener('input',updatePreview);
        const status=node('p','Carregando dados…',{'data-editor-status':'',role:'status','aria-live':'polite'});
        const spinner=node('span',null,{class:'ppwoo-editor-spinner','aria-hidden':'true'});
        const footer=node('footer'); const cancel=node('button','Cancelar',{type:'button'}),save=node('button','Salvar no pedido',{type:'submit',class:'ppwoo-editor-save'});
        footer.append(cancel,save); form.append(heading,intro,grid,preview,spinner,status,footer); dialog.append(form); panel.append(dialog); dialog.showModal();
        viewport(); window.visualViewport?.addEventListener('resize',viewport); window.visualViewport?.addEventListener('scroll',viewport);
        dialog.addEventListener('cancel',event=>{event.preventDefault();close();}); cancel.onclick=close;
        form.onsubmit=async event=>{
            event.preventDefault(); if (busy || !active?.revision || !form.reportValidity()) return;
            const values={}; for(const [key] of fields) values[key]=form.elements.namedItem(key).value;
            phase='save'; loading(true); message('Salvando no pedido…');
            try {
                const data=await api('save',{revision:active.revision,fields:values});
                active=data; loading(false); message('Dados salvos no pedido.');
                // Restore existing panel state through its own refresh handler, after closing.
                close(); $(panel).trigger('ppwoo:customer-saved',[{order_id:data.order_id}]);
                panel.querySelector('.ppwoo-customer-feedback')?.remove();
                panel.prepend(node('p',data.address_changed?'Pedido atualizado. O endereço mudou: confira o destino no Waze/Maps antes de continuar a entrega.':'Dados salvos no pedido e disponíveis para as próximas automações.',{class:'ppwoo-customer-feedback',role:'status'}));
                $(panel).find('.ppwoo-refresh-button').trigger('click');
            } catch(error) { loading(false); message(error.name==='AbortError'?'A conexão demorou. Confira o pedido antes de repetir; seus dados continuam no formulário.':error.message,true); }
        };
        phase='read'; loading(true);
        try {
            const data=await api('read'); if(dialog!==ownDialog)return; active=data;
            for(const [key] of fields) form.elements.namedItem(key).value=data.fields[key]||'';
            updatePreview();
            heading.textContent='Editar pedido #'+data.number; loading(false); message('CEP mantido: '+(data.postcode||'não informado'));
            form.elements.namedItem('dial_code').focus();
        } catch(error) { if(dialog!==ownDialog)return; loading(false); save.disabled=true; message('Não foi possível carregar. Feche e tente novamente.',true); }
    }
    panel.addEventListener('click',event=>{
        const button=event.target.closest('[data-customer-edit]'); if(!button||!panel.contains(button))return;
        event.preventDefault(); open(button);
    });
});
