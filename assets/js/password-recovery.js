(() => {
    'use strict';const config=window.ctwpmlPasswordConfig;if(!config)return;
    let dialog=null;const boundDialogs=new WeakSet();
    let statusBusy=false,lastCheck=0,navigating=false,waiting=null;
    try{waiting=JSON.parse(sessionStorage.getItem('ctwpml_password_wait_v1')||'null');if(waiting&&Date.now()-waiting.at>3600000)waiting=null;}catch(_){}
    const trace=(name,ok=true,data={})=>{try{window.CTWPMLRecovery?.checkpoint('AUTH_'+name,ok,{...data,owner:'password_recovery'});}catch(_){}};
    const operation=()=>crypto.randomUUID?.()||'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,c=>{const r=crypto.getRandomValues(new Uint8Array(1))[0]%16;return(c==='x'?r:(r&3)|8).toString(16);});
    async function post(action,values={},op=operation()){
        const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),action.endsWith('finish')?40000:15000);
        trace('REQUEST_START',true,{action,operation:op});
        try{
            const response=await fetch(config.ajax,{method:'POST',credentials:'same-origin',cache:'no-store',signal:controller.signal,
                body:new URLSearchParams({...window.CTWPMLRecovery?.authContext?.(),action,ctwpml_auth_operation:op,...values})});
            const result=await response.json();trace('REQUEST_RESULT',response.ok&&!!result.success,{action,operation:op,status:response.status});
            if(!response.ok||!result.success)throw Error(result.data?.message||'Não foi possível concluir agora. Tente novamente.');return result.data;
        }catch(error){trace('REQUEST_ERROR',false,{action,operation:op,reason:error.name==='AbortError'?'timeout':'request_failed'});throw error;}
        finally{clearTimeout(timeout);}
    }
    function resume(owner){
        if(navigating)return;navigating=true;trace('RESUME_NAVIGATION',true,{owner,navigation:'checkout'});
        try{sessionStorage.removeItem('ctwpml_password_wait_v1');}catch(_){}
        window.CTWPMLRecovery?.flush?.();const url=new URL(config.checkout,location.href);
        if(url.origin!==location.origin){navigating=false;return;}
        url.searchParams.set('ctwpml_session_refresh',String(Date.now()));location.assign(url.href);
    }
    async function check(){
        if(waiting&&Date.now()-waiting.at>3600000)waiting=null;
        if(!waiting||statusBusy||document.hidden||Date.now()-lastCheck<3000||navigating)return;
        statusBusy=true;lastCheck=Date.now();
        try{const result=await post('ctwpml_password_status',{status_nonce:waiting.nonce});if(result.ready)resume('reset_return');}
        catch(_){/* The original form and the explicit retry remain usable. */}
        finally{statusBusy=false;}
    }
    function getDialog(){
        dialog=document.getElementById('ctwpml-password-dialog');
        if(dialog&&!boundDialogs.has(dialog)){
            boundDialogs.add(dialog);
            dialog.addEventListener('close',()=>trace('RESET_CLOSE',true,{reason:waiting?'waiting_email':'cancelled'}));
            dialog.addEventListener('click',event=>{if(event.target===dialog){const b=dialog.getBoundingClientRect();if(event.clientX<b.left||event.clientX>b.right||event.clientY<b.top||event.clientY>b.bottom)dialog.close();}});
        }
        return dialog;
    }
    function open(){
        trace('RESET_OPEN_REQUESTED');
        const target=getDialog();
        if(!target||typeof target.showModal!=='function'){trace('RESET_OPEN_ERROR',false,{reason:target?'unsupported_dialog':'missing_dialog'});return false;}
        if(target.open)return true;
        const email=document.querySelector('#ctwpml-login-email')?.value||document.querySelector('#ctwpml-early-email')?.value||document.querySelector('#ctwpml-menu-password-form [name="email"]')?.value||document.querySelector('#ctwpml-input-email')?.value||'';
        dialog.querySelector('[name="email"]').value=email;
        try{dialog.showModal();}catch(_){trace('RESET_OPEN_ERROR',false,{reason:'dialog_open_failed'});return false;}
        dialog.querySelector('[name="email"]').focus();trace('RESET_OPEN');
        const feedback=dialog.querySelector('[data-password-feedback]');feedback.textContent=waiting?'Se você já definiu sua senha, podemos conferir e retomar esta compra.':'';
        dialog.querySelector('[data-password-check]').hidden=!waiting;
        // Keep the established final-review snapshot before entering the recovery sub-flow.
        document.dispatchEvent(new CustomEvent('ctwpml:password-recovery-open',{detail:{email}}));
        return true;
    }
    document.addEventListener('click',event=>{
        const link=event.target.closest('[data-ctwpml-password-recovery], #ctwpml-view-auth a[href*="action=lostpassword"], #ctwpml-menu-access a[href*="action=lostpassword"], #ctwpml-early-access a[href*="action=lostpassword"]');
        // Keep the native recovery link usable if the dialog cannot be displayed.
        if(link){
            if(open())event.preventDefault();
            else trace('RESET_FALLBACK',true,{reason:link.tagName==='A'?'native_link':'dialog_unavailable',navigation:'other'});
        }
        if(event.target.closest('[data-password-close]'))getDialog()?.close();
        if(event.target.closest('[data-password-check]')){lastCheck=0;check();}
    });
    document.addEventListener('submit',async event=>{
        const form=event.target;if(!form.matches('[data-password-request],[data-password-finish]'))return;
        event.preventDefault();if(form.dataset.busy)return;form.dataset.busy='1';
        const card=form.closest('.ctwpml-password-card'),feedback=card.querySelector('[data-password-feedback]'),submit=form.querySelector('[type="submit"]');submit.disabled=true;
        feedback.textContent='Aguarde…';
        try{
            if(form.matches('[data-password-request]')){
                trace('RESET_REQUESTED');const data=await post('ctwpml_password_request',{_ajax_nonce:config.requestNonce,email:form.elements.email.value});
                feedback.textContent=data.message;if(data.statusNonce){waiting={nonce:data.statusNonce,at:Date.now()};try{sessionStorage.setItem('ctwpml_password_wait_v1',JSON.stringify(waiting));}catch(_){}}
                dialog.querySelector('[data-password-check]').hidden=!waiting;trace('RESET_WAIT_EMAIL');
            }else{
                if(form.elements.password.value!==form.elements.confirm.value)throw Error('Repita a mesma senha nos dois campos.');
                const data=await post('ctwpml_password_finish',{_ajax_nonce:config.finishNonce,password:form.elements.password.value,confirm:form.elements.confirm.value});
                form.reset();feedback.textContent=data.message;trace('RESET_FINISHED',true,{isLoggedIn:!!data.loggedIn,sameBrowser:!!data.sameBrowser});
                if(data.loggedIn)setTimeout(()=>resume('reset_success'),1200);
            }
        }catch(error){feedback.textContent=error.name==='AbortError'?'A resposta demorou. Confira seu e-mail ou tente novamente.':error.message;}
        finally{delete form.dataset.busy;submit.disabled=false;}
    });
    window.addEventListener('focus',check);document.addEventListener('visibilitychange',()=>{if(!document.hidden)check();});
    const ready=()=>trace(getDialog()?'RESET_UI_READY':'RESET_UI_ERROR',!!dialog,{reason:dialog?'dialog_found':'missing_dialog'});
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',ready,{once:true});else ready();
})();
