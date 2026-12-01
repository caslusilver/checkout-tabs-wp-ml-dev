(() => {
    const root=document.getElementById('ctwpml-user-auth-test');if(!root)return;let busy=false;
    root.addEventListener('click',async event=>{
        const button=event.target.closest('[data-auth-test]');if(!button||busy)return;event.preventDefault();busy=true;
        const controls=[...root.querySelectorAll('button')];controls.forEach(b=>b.disabled=true);
        const note=root.querySelector('[data-test-feedback]');note.textContent='Salvando…';
        const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),15000);
        try{
            const response=await fetch(root.dataset.url,{method:'POST',credentials:'same-origin',signal:controller.signal,body:new URLSearchParams({action:'ctwpml_auth_test_set',nonce:root.dataset.nonce,user:root.dataset.user,mode:button.dataset.authTest})});
            const result=await response.json();if(!response.ok||!result.success)throw Error(result.data?.message||'Não foi possível salvar.');
            note.textContent=result.data.message;root.querySelector('[data-test-state]').textContent=result.data.simulated?'Teste ativo: checkout considera sem chave, por até 24 horas.':'Estado real: checkout consulta as chaves cadastradas.';
        }catch(error){note.textContent=error.message||'Confira a conexão e tente novamente.';}
        finally{clearTimeout(timeout);busy=false;controls.forEach(b=>b.disabled=false);}
    });
})();
