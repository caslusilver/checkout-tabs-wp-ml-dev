// Enqueued only for opted-in checkout/recovery pages. No SDK replacement or conversation mutation.
(() => {
 'use strict';document.documentElement.classList.add('ctwpml-chat-hidden');
 window.chatwootSettings={...window.chatwootSettings,hideMessageBubble:true};
 function hide(){
  const sdk=window.$chatwoot;if(!sdk)return;
  try{if(typeof sdk.toggle==='function')sdk.toggle('close');if(typeof sdk.toggleBubbleVisibility==='function')sdk.toggleBubbleVisibility('hide');window.CTWPMLRecovery?.checkpoint?.('CHK_CHAT_VISIBILITY',true,{reason:'checkout_hidden'});}
  catch(_){window.CTWPMLRecovery?.checkpoint?.('CHK_CHAT_VISIBILITY',false,{reason:'sdk_unavailable'});}
 }
 window.addEventListener('chatwoot:ready',hide);hide();
})();
