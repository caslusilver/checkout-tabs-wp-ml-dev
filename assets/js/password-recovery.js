(() => {
    'use strict';const config=window.ctwpmlPasswordConfig;if(!config)return;
    let dialog=null;const boundDialogs=new WeakSet();
    let statusBusy=false,lastCheck=0,navigating=false,waiting=null,resendTimer=null,purchaseBusy=false,purchaseRevision='';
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
            if(!response.ok||!result.success){const error=Error(result.data?.message||'Não foi possível concluir agora. Tente novamente.');error.retryAfter=Number(result.data?.retryAfter)||0;throw error;}return result.data;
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
    function saveWaiting(){try{sessionStorage.setItem('ctwpml_password_wait_v1',JSON.stringify(waiting));}catch(_){}}
    async function resumePurchase(replace=false){
        if(purchaseBusy||navigating)return;purchaseBusy=true;
        const feedback=document.querySelector('main [data-password-feedback]'),button=document.querySelector('[data-password-resume]');
        if(button)button.disabled=true;if(feedback)feedback.textContent='Recuperando sua compra…';
        trace('RESET_PURCHASE_RESUME_START');
        try{
            const result=await post('ctwpml_password_purchase_resume',{_ajax_nonce:config.purchaseNonce,replace_cart:replace?'1':'0',cart_revision:purchaseRevision});
            if(result.conflict){purchaseRevision=result.cartRevision;if(feedback)feedback.textContent=result.message;if(button){button.textContent='Retomar a compra deste link';button.dataset.replace='1';}trace('RESET_PURCHASE_CONFLICT',true,{reason:'different_cart'});return;}
            if(result.snapshot){
                sessionStorage.setItem('ctwpml_password_purchase_snapshot_v1',JSON.stringify(result.snapshot));
                sessionStorage.removeItem('ctwpml_password_wait_v1');
                if(result.context?.trace&&result.context?.proof)sessionStorage.setItem('ctwpml_recovery_v1',JSON.stringify({...result.context,at:Date.now()}));
            }
            const target=new URL(result.redirect,location.href);if(target.origin!==location.origin)throw Error('Não foi possível retomar agora.');
            navigating=true;trace('RESET_PURCHASE_NAVIGATION',true,{navigation:result.completed?'thankyou':'checkout',autoSubmit:!!result.autoSubmit});window.CTWPMLRecovery?.flush?.();
            location.replace(target.href);
        }catch(error){if(feedback)feedback.textContent=error.name==='AbortError'?'A retomada está demorando. Aguarde e tente retomar novamente.':error.message;trace('RESET_PURCHASE_RESUME_ERROR',false,{reason:error.name==='AbortError'?'timeout':'resume_failed'});}
        finally{purchaseBusy=false;if(button)button.disabled=false;}
    }
    function updateResend(){
        clearTimeout(resendTimer);const target=getDialog();if(!target)return;
        const form=target.querySelector('[data-password-request]'),button=form?.querySelector('[type=submit]');if(!button)return;
        const seconds=Math.max(0,Math.ceil(((waiting?.resendAt||0)-Date.now())/1000));
        button.disabled=!!form.dataset.busy||seconds>0;
        button.textContent=seconds?'Enviar novamente em '+seconds+' s':waiting?'Tentar novamente':'Enviar link de recuperação';
        if(seconds&&target.open&&!document.hidden)resendTimer=setTimeout(updateResend,500);
    }
    function showLogin(){
        const view=document.getElementById('ctwpml-view-auth'),form=view?.querySelector('#ctwpml-auth-form');if(!form)return;
        if(config.resetPage){view.hidden=false;document.querySelector('[data-password-finish]')?.setAttribute('hidden','');const intro=document.querySelector('[data-password-intro]');if(intro)intro.textContent='Sua senha foi definida. Entre para concluir sua compra.';const feedback=document.querySelector('main [data-password-feedback]');if(feedback)feedback.hidden=true;}
        else getDialog()?.close();
        const title=document.querySelector('[data-password-title]')||document.getElementById('ctwpml-modal-title');if(title)title.textContent='Falta pouco para concluir';
        const button=form.querySelector('[type=submit]');if(button)button.textContent='Entrar e concluir pedido';
        window.ctwpmlRenderRecaptchaIfNeeded?.();form.querySelector('#ctwpml-login-password')?.focus();trace('RESET_LOGIN_REQUIRED');
    }
    let channel=null;try{if(window.BroadcastChannel){channel=new BroadcastChannel('ctwpml-checkout-password');channel.onmessage=event=>{if(event.data?.type==='reset_completed'){lastCheck=0;check();}};}}catch(_){}
    async function check(){
        if(waiting&&Date.now()-waiting.at>3600000)waiting=null;
        if(config.resetPage||!waiting?.nonce||statusBusy||document.hidden||Date.now()-lastCheck<3000||navigating)return;
        statusBusy=true;lastCheck=Date.now();
        try{const result=await post('ctwpml_password_status',{status_nonce:waiting.nonce});
            if(result.ready){trace('RESET_RESUME_READY');resume('reset_return');}
            else if(result.state==='resume_elsewhere'){const note=getDialog()?.querySelector('[data-password-feedback]');if(note)note.textContent='Senha definida. Continue na página aberta pelo e-mail; sua compra será recuperada lá.';trace('RESET_PURCHASE_ELSEWHERE');}
            else if(result.state==='login_required')showLogin();
            else if(result.state==='checkout_changed'){const note=getDialog()?.querySelector('[data-password-feedback]');if(note)note.textContent='A identificação desta compra mudou. Volte à compra para conferir seus dados antes de continuar.';trace('RESET_RESUME_REJECTED',false,{reason:'checkout_changed'});}
            else trace('RESET_STILL_WAITING',true,{reason:'password_not_completed'});
        }
        catch(_){/* The original form and the explicit retry remain usable. */}
        finally{statusBusy=false;}
    }
    function getDialog(){
        dialog=document.getElementById('ctwpml-password-dialog');
        if(dialog&&!boundDialogs.has(dialog)){
            boundDialogs.add(dialog);
            dialog.addEventListener('close',()=>{clearTimeout(resendTimer);trace('RESET_CLOSE',true,{reason:waiting?'waiting_email':'cancelled'});});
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
        dialog.querySelector('[data-password-check]').hidden=!waiting?.nonce;
        updateResend();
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
        if(event.target.closest('[data-password-resume]'))resumePurchase(event.target.closest('[data-password-resume]').dataset.replace==='1');
        if(config.resetPage&&event.target.closest('[data-password-return]')){
            // Only the original checkout tab may auto-submit its saved intent. A checkout opened
            // from the email screen remains a review, including when the browser cloned storage.
            try{for(let i=0;i<sessionStorage.length;i++){const key=sessionStorage.key(i);if(!/^ctwpml_auth_resume_v1(?:_early_[a-zA-Z0-9_-]+)?$/.test(key))continue;
                const snapshot=JSON.parse(sessionStorage.getItem(key)||'null');if(snapshot&&typeof snapshot==='object'){snapshot.autoSubmit=false;sessionStorage.setItem(key,JSON.stringify(snapshot));}}}catch(_){}
            trace('RESET_RETURN_REVIEW');
        }
    });
    document.addEventListener('submit',async event=>{
        const form=event.target;if(!form.matches('[data-password-request],[data-password-finish]'))return;
        event.preventDefault();if(form.dataset.busy)return;
        if(form.matches('[data-password-request]')&&Date.now()<(waiting?.resendAt||0)){updateResend();return;}
        form.dataset.busy='1';
        const card=form.closest('.ctwpml-password-card'),feedback=card.querySelector('[data-password-feedback]'),submit=form.querySelector('[type="submit"]');submit.disabled=true;
        feedback.textContent='Aguarde…';
        try{
            if(form.matches('[data-password-request]')){
                trace('RESET_REQUESTED');const snapshot=window.CCCheckoutTabs?.passwordPurchaseSnapshot?.();
                const data=await post('ctwpml_password_request',{_ajax_nonce:config.requestNonce,email:form.elements.email.value,checkout_snapshot:JSON.stringify(snapshot||{})});
                feedback.textContent=data.message+' Confira também o spam e use o e-mail mais recente.';
                waiting={...waiting,at:Date.now(),resendAt:Date.now()+Math.max(1,Math.min(60,Number(data.retryAfter)||10))*1000};
                if(data.statusNonce)waiting.nonce=data.statusNonce;saveWaiting();
                dialog.querySelector('[data-password-check]').hidden=!waiting?.nonce;trace('RESET_WAIT_EMAIL');
            }else{
                if(form.elements.password.value!==form.elements.confirm.value)throw Error('Repita a mesma senha nos dois campos.');
                const data=await post('ctwpml_password_finish',{_ajax_nonce:config.finishNonce,password:form.elements.password.value,confirm:form.elements.confirm.value});
                config.purchasePending=!!data.purchasePending;
                form.reset();feedback.textContent=data.message;trace('RESET_FINISHED',true,{isLoggedIn:!!data.loggedIn,sameBrowser:!!data.sameBrowser});
                if(data.loggedIn){
                    try{channel?.postMessage({type:'reset_completed'});}catch(_){}
                    if(data.purchasePending){
                        form.hidden=true;feedback.textContent='Senha definida. Retomando sua compra…';
                        const target=new URL(config.checkout,location.href);target.searchParams.set('ctwpml_password','reset');
                        if(target.origin===location.origin){navigating=true;trace('RESET_PURCHASE_SESSION_REFRESH',true,{navigation:'checkout'});location.replace(target.href);return;}
                    }
                    form.hidden=true;const intro=document.querySelector('[data-password-intro]');if(intro)intro.textContent='Seu acesso foi recuperado.';const title=document.querySelector('[data-password-title]');if(title)title.textContent='✓ Senha definida';
                    feedback.textContent='Tudo pronto. Volte à aba da sua compra; ela continuará de onde você parou.';
                    const link=document.querySelector('[data-password-return]');if(link)link.textContent='Voltar ao checkout';
                    trace('RESET_WAIT_ORIGINAL_TAB');
                }else showLogin();
            }
        }catch(error){
            feedback.textContent=error.name==='AbortError'?'A resposta demorou. Confira seu e-mail ou tente novamente.':error.message;
            if(form.matches('[data-password-request]')){waiting={...waiting,at:Date.now(),resendAt:Date.now()+Math.max(10,Math.min(60,error.retryAfter||10))*1000};saveWaiting();}
        }
        finally{delete form.dataset.busy;if(form.matches('[data-password-request]'))updateResend();else submit.disabled=false;}
    });
    window.addEventListener('focus',check);document.addEventListener('visibilitychange',()=>{if(!document.hidden){updateResend();check();}else clearTimeout(resendTimer);});
    const ready=()=>{trace(getDialog()?'RESET_UI_READY':'RESET_UI_ERROR',!!dialog,{reason:dialog?'dialog_found':'missing_dialog'});if(config.resetPage&&config.purchaseReady)resumePurchase();};
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',ready,{once:true});else ready();
})();
