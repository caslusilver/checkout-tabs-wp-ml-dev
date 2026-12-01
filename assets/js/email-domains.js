/* Domain completion is an explicit choice. Hotmail/Outlook/Gmail are never interchanged. */
(() => {
 'use strict';
 const selector='#ctwpml-input-email,#ctwpml-early-email,#ctwpml-login-email,#ctwpml-password-dialog [name=email],#ctwpml-menu-password-form [name=email]',rows=new WeakMap(),domains=['gmail.com','hotmail.com','outlook.com'];
 function render(input){
  if(!input.matches(selector)||input.readOnly||input.disabled)return;
  let row=rows.get(input);if(!row){row=document.createElement('div');row.className='ctwpml-email-domains';row.setAttribute('role','group');row.setAttribute('aria-label','Sugestões de domínio do e-mail');input.insertAdjacentElement('afterend',row);rows.set(input,row);}
  const previous=row.hidden?'':row.textContent;
  const parts=input.value.split('@'),prefix=parts[0],suffix=parts[1]?.toLowerCase(),matches=parts.length===2&&prefix&&!/\s/.test(prefix)?domains.filter(d=>d.startsWith(suffix)&&d!==suffix):[];
  row.replaceChildren();row.hidden=!matches.length;
  for(const domain of matches){
   const button=document.createElement('button');button.type='button';button.textContent='@'+domain;button.setAttribute('aria-label','Completar com @'+domain);
   button.addEventListener('pointerdown',e=>e.preventDefault());
   button.addEventListener('click',()=>{input.value=prefix+'@'+domain;input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));input.focus({preventScroll:true});row.hidden=true;window.CTWPMLRecovery?.checkpoint?.('CHK_EMAIL_DOMAIN_SELECTED',true,{result:domain.split('.')[0]});});
   row.append(button);
  }
  if(previous!==(row.hidden?'':row.textContent))input.dispatchEvent(new CustomEvent('ctwpml:email-domains-changed',{bubbles:true}));
 }
 document.addEventListener('input',e=>{if(e.target.matches(selector))render(e.target);});document.addEventListener('change',e=>{if(e.target.matches(selector))render(e.target);});document.addEventListener('focusin',e=>{if(e.target.matches(selector))render(e.target);});
 document.addEventListener('focusout',e=>{if(!e.target.matches(selector))return;const row=rows.get(e.target);setTimeout(()=>{if(row&&!row.contains(document.activeElement)&&document.activeElement!==e.target)row.hidden=true;},0);});
})();
