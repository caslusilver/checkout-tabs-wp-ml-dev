(() => {
    'use strict';const config=window.ctwpmlPasswordConfig;if(!config)return;
    let dialog=null;const boundDialogs=new WeakSet();
    let statusBusy=false,lastCheck=0,navigating=false,waiting=null,resendTimer=null,purchaseBusy=false,purchaseRevision='';
    try{waiting=JSON.parse(sessionStorage.getItem('ctwpml_password_wait_v1')||'null');if(waiting&&Date.now()-waiting.at>3600000)waiting=null;}catch(_){}
    const trace=(name,ok=true,data={})=>{try{window.CTWPMLRecovery?.checkpoint('AUTH_'+name,ok,{...data,owner:'password_recovery'});}catch(_){}};
    const processing=(message,stage)=>{if(config.resetPage){if(stage)window.CTWPMLPrepare?.setAuthProgress?.(stage);window.CTWPMLPrepare?.showPreparingOverlay?.(message,'auth');}};
    const releaseProcessing=()=>{if(config.resetPage)window.CTWPMLPrepare?.hidePreparingOverlay?.('auth');};
    let viewportFrame=false,lastViewport='';
    function fitViewport(){
        viewportFrame=false;
        const target=getDialog(),active=target?.open?target:config.resetPage?document.querySelector('.ctwpml-password-page'):null;if(!active)return;
        const v=window.visualViewport,height=Math.max(1,v?.height||innerHeight),width=Math.max(1,v?.width||innerWidth),style=document.documentElement.style;
        document.documentElement.classList.toggle('ctwpml-password-compact',height<500);
        for(const [key,value]of Object.entries({vheight:height,vwidth:width,vtop:v?.offsetTop||0,vleft:v?.offsetLeft||0}))style.setProperty('--ctwpml-password-'+key,value+'px');
        const focused=document.activeElement,fields=focused?.closest('[data-password-scroll]');
        const scroll=fields&&(getComputedStyle(fields).overflowY==='visible'?fields.closest('.ctwpml-password-card'):fields);
        if(scroll&&active.contains(focused)){
            const label=focused.closest('label'),field=(label&&label.getBoundingClientRect().height<=scroll.clientHeight?label:focused).getBoundingClientRect(),box=scroll.getBoundingClientRect();
            const actions=focused.closest('form')?.querySelector('.ctwpml-password-actions');if(actions)box.height=Math.min(box.height,actions.getBoundingClientRect().top-box.top);
            const bottom=box.top+box.height;
            if(field.bottom>bottom-6)scroll.scrollTop+=field.bottom-bottom+6;
            else if(field.top<box.top+6)scroll.scrollTop-=box.top-field.top+6;
        }
        const key=[v?'visual':'layout',Math.round(width/20),Math.round(height/20),target?.open?'dialog':'page'].join(':');
        if(key!==lastViewport){lastViewport=key;trace('RESET_VIEWPORT',true,{width:Math.round(width),height:Math.round(height),reason:v?'visual_viewport':'layout_viewport'});}
    }
    function scheduleViewport(){if(viewportFrame)return;viewportFrame=true;(window.requestAnimationFrame||((fn)=>setTimeout(fn,0)))(fitViewport);}
    function maskPasswords(root=document){
        root.querySelectorAll('[data-password-visibility]').forEach(button=>{const input=document.getElementById(button.getAttribute('aria-controls'));if(input)input.type='password';button.setAttribute('aria-pressed','false');button.setAttribute('aria-label','Mostrar senha');});
    }
    function passwordMatch(form,finished=false){
        const password=form.elements.password,confirm=form.elements.confirm,note=form.querySelector('[data-password-match]');if(!password||!confirm||!note)return;
        const same=!!confirm.value&&confirm.value===password.value&&password.value.length>=8;
        const invalid=!!confirm.value&&!same&&(finished||!!confirm.dataset.passwordMatchState||confirm.value.length>=password.value.length);
        const value=same?'valid':invalid?'invalid':'';
        if(confirm.dataset.passwordMatchState!==value&&value)trace('RESET_PASSWORD_MATCH',true,{field:'confirm_password',result:same?'matching':'different'});
        confirm.dataset.passwordMatchState=value;confirm.setAttribute('aria-invalid',String(invalid));
        note.hidden=!value;note.dataset.state=value;note.textContent=same?'As senhas são iguais.':password.value.length<8?'Use pelo menos 8 caracteres.':'As senhas ainda não são iguais.';
        scheduleViewport();
    }
    document.addEventListener('input',event=>{const form=event.target.closest('[data-password-finish]');if(form)passwordMatch(form);});
    document.addEventListener('focusout',event=>{if(event.target.matches('[data-password-finish] [name=confirm]'))passwordMatch(event.target.form,true);});
    window.visualViewport?.addEventListener('resize',scheduleViewport,{passive:true});window.visualViewport?.addEventListener('scroll',scheduleViewport,{passive:true});
    window.addEventListener('resize',scheduleViewport,{passive:true});document.addEventListener('focusin',scheduleViewport);
    document.addEventListener('reset',event=>{maskPasswords(event.target);const input=event.target.querySelector('[name=confirm]'),note=event.target.querySelector('[data-password-match]');if(input){delete input.dataset.passwordMatchState;input.removeAttribute('aria-invalid');}if(note){note.hidden=true;note.textContent='';}});
    const operation=()=>crypto.randomUUID?.()||'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,c=>{const r=crypto.getRandomValues(new Uint8Array(1))[0]%16;return(c==='x'?r:(r&3)|8).toString(16);});
    async function post(action,values={},op=operation()){
        const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),/_(finish|request)$/.test(action)?40000:15000);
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
        processing('Recuperando sua compra…');
        trace('RESET_PURCHASE_RESUME_START');
        try{
            const result=await post('ctwpml_password_purchase_resume',{_ajax_nonce:config.purchaseNonce,replace_cart:replace?'1':'0',cart_revision:purchaseRevision});
            if(result.conflict){purchaseRevision=result.cartRevision;if(feedback)feedback.textContent=result.message;if(button){button.textContent='Retomar a compra deste link';button.dataset.replace='1';}trace('RESET_PURCHASE_CONFLICT',true,{reason:'different_cart'});return;}
            if(result.snapshot){
                sessionStorage.removeItem('ctwpml_password_wait_v1');
                if(result.context?.trace&&result.context?.proof)sessionStorage.setItem('ctwpml_recovery_v1',JSON.stringify({...result.context,at:Date.now()}));
                const snapshot=result.snapshot;
                processing('Conferindo os dados da sua compra…','restored');
                if(snapshot.termsChecked&&(snapshot.autoSubmit||snapshot.verifyAutoSubmit)&&window.CTWPMLPasskeys?.beforeCheckout){
                    trace('RESET_PURCHASE_INVITE_START');
                    const handled=await new Promise(resolve=>{
                        const claimed=window.CTWPMLPasskeys.beforeCheckout(()=>resolve(true),{onShown:()=>{releaseProcessing();trace('RESET_PURCHASE_INVITE_SHOWN');}});
                        if(!claimed)resolve(false);
                    });
                    // Presentation-only acknowledgement; never authenticates or authorizes an order.
                    snapshot.passkeyInviteHandled=handled;trace('RESET_PURCHASE_INVITE_COMPLETE',true,{checked:handled});
                }
                snapshot.passwordRecovery=true;
                sessionStorage.setItem('ctwpml_password_purchase_snapshot_v1',JSON.stringify(snapshot));
                processing('Conferindo os dados da sua compra…');
            }
            const target=new URL(result.redirect,location.href);if(target.origin!==location.origin)throw Error('Não foi possível retomar agora.');
            navigating=true;trace('RESET_PURCHASE_NAVIGATION',true,{navigation:result.completed?'thankyou':'checkout',autoSubmit:!!result.autoSubmit});window.CTWPMLRecovery?.flush?.();
            location.replace(target.href);
        }catch(error){if(feedback)feedback.textContent=error.name==='AbortError'?'A retomada está demorando. Aguarde e tente retomar novamente.':error.message;trace('RESET_PURCHASE_RESUME_ERROR',false,{reason:error.name==='AbortError'?'timeout':'resume_failed'});}
        finally{purchaseBusy=false;if(!navigating){releaseProcessing();if(button)button.disabled=false;}}
    }
    function updateResend(){
        clearTimeout(resendTimer);const target=getDialog();if(!target)return;
        const form=target.querySelector('[data-password-request]'),button=form?.querySelector('[type=submit]');if(!button)return;
        const seconds=Math.max(0,Math.ceil(((waiting?.resendAt||0)-Date.now())/1000));
        button.disabled=!!form.dataset.busy||seconds>0||!!waiting?.completed;
        button.textContent=seconds?'Enviar novamente em '+seconds+' s':waiting?'Tentar novamente':'Enviar link de recuperação';
        if(seconds&&target.open&&!document.hidden)resendTimer=setTimeout(updateResend,500);
    }
    function completedElsewhere(){
        const first=!waiting?.completed;
        if(first)try{
            for(const key of ['ctwpml_auth_resume_v1','ctwpml_password_purchase_snapshot_v1']){
                const snapshot=JSON.parse(sessionStorage.getItem(key)||'null');if(!snapshot)continue;
                snapshot.autoSubmit=false;snapshot.verifyAutoSubmit=false;sessionStorage.setItem(key,JSON.stringify(snapshot));
            }
            if(window.CCCheckoutTabsState)window.CCCheckoutTabsState.__ctwpmlAuthReviewContinuation=null;
        }catch(_){}
        waiting={...waiting,completed:true};saveWaiting();clearTimeout(resendTimer);
        const target=getDialog();if(!target)return;
        target.querySelectorAll('form,[data-password-check],[data-password-close],.ctwpml-password-card > p:not([data-password-feedback])').forEach(n=>n.hidden=true);
        const result=target.querySelector('.ctwpml-password-complete')||document.createElement('div');result.className='ctwpml-password-complete';
        const title=target.querySelector('h2');if(title){title.textContent='✓ Tudo certo';result.append(title);}
        const note=target.querySelector('[data-password-feedback]');if(note){note.hidden=false;note.textContent='Sua senha foi definida. Continue na página aberta pelo e-mail; sua compra será recuperada lá.';result.append(note);}target.append(result);
        target.tabIndex=-1;target.focus({preventScroll:true});scheduleViewport();
        if(first)trace('RESET_PURCHASE_ELSEWHERE');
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
        if(config.resetPage||waiting?.completed||!waiting?.nonce||statusBusy||document.hidden||Date.now()-lastCheck<3000||navigating)return;
        statusBusy=true;lastCheck=Date.now();
        try{const result=await post('ctwpml_password_status',{status_nonce:waiting.nonce});
            if(result.ready){trace('RESET_RESUME_READY');resume('reset_return');}
            else if(result.state==='resume_elsewhere')completedElsewhere();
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
            dialog.addEventListener('close',()=>{clearTimeout(resendTimer);maskPasswords(dialog);trace('RESET_CLOSE',true,{reason:waiting?'waiting_email':'cancelled'});});
            dialog.addEventListener('click',event=>{if(event.target===dialog){const b=dialog.getBoundingClientRect();if(event.clientX<b.left||event.clientX>b.right||event.clientY<b.top||event.clientY>b.bottom)dialog.close();}});
        }
        return dialog;
    }
    function open(){
        trace('RESET_OPEN_REQUESTED');
        const target=getDialog();
        if(!target||typeof target.showModal!=='function'){trace('RESET_OPEN_ERROR',false,{reason:target?'unsupported_dialog':'missing_dialog'});return false;}
        if(target.open)return true;
        if(waiting?.completed){completedElsewhere();target.showModal();scheduleViewport();return true;}
        const email=document.querySelector('#ctwpml-login-email')?.value||document.querySelector('#ctwpml-early-email')?.value||document.querySelector('#ctwpml-menu-password-form [name="email"]')?.value||document.querySelector('#ctwpml-input-email')?.value||'';
        dialog.querySelector('[name="email"]').value=email;
        try{dialog.showModal();}catch(_){trace('RESET_OPEN_ERROR',false,{reason:'dialog_open_failed'});return false;}
        fitViewport();dialog.querySelector('[name="email"]').focus({preventScroll:true});scheduleViewport();trace('RESET_OPEN');
        const feedback=dialog.querySelector('[data-password-feedback]');feedback.textContent=waiting?'Se você já definiu sua senha, podemos conferir e retomar esta compra.':'';
        dialog.querySelector('[data-password-check]').hidden=!waiting?.nonce;
        updateResend();
        // Keep the established final-review snapshot before entering the recovery sub-flow.
        document.dispatchEvent(new CustomEvent('ctwpml:password-recovery-open',{detail:{email}}));
        return true;
    }
    document.addEventListener('click',event=>{
        const visibility=event.target.closest('[data-password-visibility]');
        if(visibility){
            const input=document.getElementById(visibility.getAttribute('aria-controls'));if(!input)return;
            const start=input.selectionStart,end=input.selectionEnd,show=input.type==='password';input.type=show?'text':'password';
            visibility.setAttribute('aria-pressed',String(show));visibility.setAttribute('aria-label',show?'Ocultar senha':'Mostrar senha');input.focus({preventScroll:true});
            try{input.setSelectionRange(start,end);}catch(_){}
            trace('RESET_PASSWORD_VISIBILITY',true,{field:input.name==='confirm'?'confirm_password':input.id==='ctwpml-login-password'?'login_password':'new_password',checked:show});scheduleViewport();return;
        }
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
        if(form.matches('[data-password-request]')&&waiting?.completed)return;
        if(form.matches('[data-password-request]')&&Date.now()<(waiting?.resendAt||0)){updateResend();return;}
        form.dataset.busy='1';
        const card=form.closest('.ctwpml-password-card'),feedback=card.querySelector('[data-password-feedback]'),submit=form.querySelector('[type="submit"]');submit.disabled=true;
        feedback.textContent='Aguarde…';
        try{
            if(form.matches('[data-password-request]')){
                trace('RESET_REQUESTED');const snapshot=window.CCCheckoutTabs?.passwordPurchaseSnapshot?.();
                const data=await post('ctwpml_password_request',{_ajax_nonce:config.requestNonce,email:form.elements.email.value,checkout_snapshot:JSON.stringify(snapshot||{})});
                if(waiting?.completed)return;
                const attempt=Number(data.attempt)||1;
                feedback.textContent=(attempt<=3?'Solicitação '+attempt+' de 3. ':'Você já solicitou vários links. Aguarde um pouco. ')+data.message+' A entrega pode demorar. Confira o spam e use o e-mail mais recente.';
                waiting={...waiting,at:Date.now(),completed:false,attempt,resendAt:Date.now()+Math.max(1,Math.min(60,Number(data.retryAfter)||25))*1000};
                if(data.statusNonce)waiting.nonce=data.statusNonce;saveWaiting();
                if(form.contains(document.activeElement))document.activeElement.blur();
                dialog.querySelector('[data-password-check]').hidden=!waiting?.nonce;trace('RESET_WAIT_EMAIL',true,{attempt});
            }else{
                if(form.elements.password.value!==form.elements.confirm.value)throw Error('Repita a mesma senha nos dois campos.');
                processing('Salvando sua senha…','saving');
                const data=await post('ctwpml_password_finish',{_ajax_nonce:config.finishNonce,password:form.elements.password.value,confirm:form.elements.confirm.value});
                config.purchasePending=!!data.purchasePending;
                form.reset();feedback.textContent=data.message;trace('RESET_FINISHED',true,{isLoggedIn:!!data.loggedIn,sameBrowser:!!data.sameBrowser});
                if(data.loggedIn){
                    try{channel?.postMessage({type:'reset_completed'});}catch(_){}
                    if(data.purchasePending){
                        form.hidden=true;feedback.textContent='Senha definida. Retomando sua compra…';
                        processing('Senha definida. Recuperando sua compra…','authenticated');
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
            releaseProcessing();
            feedback.textContent=error.name==='AbortError'?'A resposta demorou. Confira seu e-mail ou tente novamente.':error.message;
            if(form.matches('[data-password-request]')){waiting={...waiting,at:Date.now(),resendAt:Date.now()+Math.max(25,Math.min(60,error.retryAfter||25))*1000};saveWaiting();}
        }
        finally{delete form.dataset.busy;if(form.matches('[data-password-request]'))updateResend();else{submit.disabled=false;if(!navigating)releaseProcessing();}scheduleViewport();}
    });
    window.addEventListener('focus',check);document.addEventListener('visibilitychange',()=>{if(!document.hidden){updateResend();check();scheduleViewport();}else{clearTimeout(resendTimer);maskPasswords();}});
    const ready=()=>{trace(getDialog()?'RESET_UI_READY':'RESET_UI_ERROR',!!dialog,{reason:dialog?'dialog_found':'missing_dialog'});scheduleViewport();if(config.resetPage&&config.purchaseReady){window.CTWPMLPrepare?.setAuthProgress?.('authenticated');resumePurchase();}};
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',ready,{once:true});else ready();
})();
