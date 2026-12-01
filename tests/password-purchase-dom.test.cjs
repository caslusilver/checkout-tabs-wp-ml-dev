const {test}=require('node:test'),assert=require('node:assert/strict'),vm=require('node:vm'),{readFileSync}=require('node:fs');
const source=readFileSync('assets/js/address-ml-modal.js','utf8');
function setup(logged=true){
 const storage=new Map(),opened=[],saved=[];
 const c={window:{sessionStorage:{getItem:k=>storage.get(k)||null,setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)}},CTWPML_AUTH_RESUME_KEY:'scoped_old',isLoggedIn:()=>logged,saveFormSnapshot:s=>saved.push(s),state:{checkpoint:()=>{}},openModal:o=>opened.push(o)};
 vm.createContext(c);vm.runInContext(source.slice(source.indexOf('    function readAuthResumeSnapshot()'),source.indexOf('    function saveAuthResumeSnapshot(')),c);
 vm.runInContext(source.slice(source.indexOf('    function resumeAfterAuthIfNeeded()'),source.indexOf('    // NOVO: iniciar fluxo automaticamente')),c);
 return {c,storage,opened,saved};
}
test('new email context with no prior storage resumes the server snapshot at review',()=>{
 const {c,storage,opened,saved}=setup();const s={view:'review',resumeAfterAuth:true,autoSubmit:false,selectedShipping:{methodId:'flat_rate:3'},selectedPaymentMethod:'pix',formSnapshot:{numero:'12',comp:'A'},confirmedPhone:{key:'+55|11999990000'}};
 c.CTWPML_CONFIRMED_PHONE_KEY='phone_scope';storage.set('ctwpml_password_purchase_snapshot_v1',JSON.stringify(s));
 assert.equal(c.resumeAfterAuthIfNeeded(),true);assert.equal(opened.length,1);assert.equal(opened[0].skipLoadAddresses,true);assert.equal(opened[0].resumeSnapshot.view,'review');assert.equal(opened[0].resumeSnapshot.autoSubmit,false);assert.equal(saved[0].numero,'12');assert.equal(JSON.parse(storage.get('phone_scope')).key,s.confirmedPhone.key);
 c.clearAuthResumeSnapshot();assert.equal(storage.has('ctwpml_password_purchase_snapshot_v1'),false);
});
test('handoff takes priority over an older address-stage local draft',()=>{
 const {c,storage,opened}=setup();storage.set('scoped_old',JSON.stringify({view:'shipping'}));storage.set('ctwpml_password_purchase_snapshot_v1',JSON.stringify({view:'review',autoSubmit:false}));
 c.resumeAfterAuthIfNeeded();assert.equal(opened[0].resumeSnapshot.view,'review');
});
test('stored purchase data never authenticates a logged-out browser',()=>{
 const {c,storage,opened}=setup(false);storage.set('ctwpml_password_purchase_snapshot_v1',JSON.stringify({view:'review',autoSubmit:true}));assert.equal(c.resumeAfterAuthIfNeeded(),false);assert.equal(opened.length,0);
});
test('automatic continuation waits for real readiness, runs once and stops when the selection changes',()=>{
 const queue=[];let ready=false,clicks=0;
 const c={state:{selectedShipping:{methodId:'flat_rate:3'},selectedPaymentMethod:'pix'},currentView:'review',document:{hidden:false},Date,setTimeout:f=>queue.push(f),ctwpmlReviewGateIsReady:()=>ready,
  $:selector=>({first(){return this},length:1,is:()=>true,prop:()=>!ready,trigger:()=>clicks++})};
 vm.createContext(c);vm.runInContext(source.slice(source.indexOf('    function ctwpmlContinueAuthReview('),source.indexOf('    function readConfirmedCheckoutPhoneDetails(')),c);
 const s={selectedShipping:{methodId:'flat_rate:3'},selectedPaymentMethod:'pix'};c.ctwpmlContinueAuthReview(s);queue.shift()();assert.equal(clicks,0);ready=true;queue.shift()();assert.equal(clicks,1);assert.equal(queue.length,0);
 c.ctwpmlContinueAuthReview(s);c.state.selectedPaymentMethod='other';queue.shift()();assert.equal(clicks,1);assert.equal(queue.length,0);
});
