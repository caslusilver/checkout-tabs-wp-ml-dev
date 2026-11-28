const {test}=require('node:test'),assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const source=fs.readFileSync('assets/js/address-ml-modal.js','utf8');
function extract(name,next){return source.slice(source.indexOf('    function '+name+'('),source.indexOf('    function '+next+'('));}
test('shipping repair is bounded, hidden-safe and single-flight; successful state never retries',()=>{
 let now=3000,calls=0,events=[];
 const state={__ctwpmlReviewGate:{active:true,startedAt:0,requestedMethod:'flat_rate:3'},checkpoint:(...e)=>events.push(e)};
 const document={hidden:false};const ctx={state,document,Date:{now:()=>now},setShippingMethodInWC:id=>{assert.equal(id,'flat_rate:3');calls++;}};
 vm.createContext(ctx);vm.runInContext(extract('ctwpmlReviewGateRepairShipping','ctwpmlReviewGateSchedule'),ctx);
 ctx.ctwpmlReviewGateRepairShipping();assert.equal(calls,0);now=4500;ctx.ctwpmlReviewGateRepairShipping();assert.equal(calls,1);
 state.__ctwpmlShippingPending=true;now=9000;ctx.ctwpmlReviewGateRepairShipping();assert.equal(calls,1);
 state.__ctwpmlShippingPending=false;document.hidden=true;ctx.ctwpmlReviewGateRepairShipping();assert.equal(calls,1);
 document.hidden=false;ctx.ctwpmlReviewGateRepairShipping();assert.equal(calls,2);
 now=20000;ctx.ctwpmlReviewGateRepairShipping();assert.equal(calls,2);assert.equal(events.length,2);
 state.__ctwpmlReviewGate.repairs=0;state.__ctwpmlReviewGate.appliedMatch=true;ctx.ctwpmlReviewGateRepairShipping();assert.equal(calls,2);
});
test('readiness logs preserve changes immediately and sample identical polls',()=>{
 let now=0,events=[];const ctx={state:{checkpoint:(...e)=>events.push(e)},Date:{now:()=>now}};
 vm.createContext(ctx);vm.runInContext(extract('ctwpmlReviewDiagnostic','ctwpmlReviewGateMarkTotalsReady'),ctx);
 for(let i=0;i<100;i++)ctx.ctwpmlReviewDiagnostic('GATE',true,{pendingShipping:true});assert.equal(events.length,1);
 ctx.ctwpmlReviewDiagnostic('GATE',true,{pendingShipping:false});assert.equal(events.length,2);
 now=5001;ctx.ctwpmlReviewDiagnostic('GATE',true,{pendingShipping:false});assert.equal(events.length,3);
});
