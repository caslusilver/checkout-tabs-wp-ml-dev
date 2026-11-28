<?php
require __DIR__.'/packpanel-routes.test.php';
$orders[601]=new WC_Order(601);$orders[602]=new WC_Order(602);
foreach([601,602]as $id){$orders[$id]->update_meta_data('_ppwoo_dispatch_route_id',95);$orders[$id]->update_status('completed','fixture dispatch');}
PPWOO_Routes_Store::$routes[95]=['id'=>95,'slot'=>9,'state'=>'dispatched','revision'=>4,'details'=>['departed_at'=>'2026-11-28T15:00:00Z','sheet'=>['link'=>'https://old.example.test/track','phone'=>'11999999999','code'=>'1111'],'driver'=>['version'=>3,'status'=>'started']]];
foreach([601,602]as $i=>$id)PPWOO_Routes_Store::$stops[$id]=['order_id'=>$id,'route_id'=>95,'position'=>$i+1,'delivery_state'=>'on_route','event_state'=>'accepted','attempt'=>1,'details'=>['cost'=>'12.00','last_stop'=>$id===602]];
$input=['route_id'=>95,'revision'=>4,'confirmed'=>true,'sheet'=>['link'=>'https://right.example.test/tracking','code'=>'9087','costs'=>[601=>'15,50',602=>'20.00']]];
$can_administer=false;rejects(fn()=>action('correct_sheet',$input),403);$can_administer=true;
rejects(fn()=>action('correct_sheet',array_merge($input,['confirmed'=>false])),422);
rejects(fn()=>action('correct_sheet',array_merge($input,['revision'=>3])),409);
$bad=$input;$bad['sheet']['link']='javascript:alert(1)';rejects(fn()=>action('correct_sheet',$bad),422);
$bad=$input;$bad['sheet']['costs'][602]='erro';rejects(fn()=>action('correct_sheet',$bad),422);
expect(PPWOO_Routes_Store::stop(601)['details']['cost'],'12.00','Erro parcial nao modifica custos');
$before=count($calls);action('correct_sheet',$input);
$r=PPWOO_Routes_Store::route(95);expect($r['state'],'dispatched','Estado da rota preservado');expect($r['details']['driver']['version'],3,'Andamento do motoboy preservado');
expect($r['details']['departed_at'],'2026-11-28T15:00:00Z','Horario preservado');expect($r['details']['sheet']['phone'],'11999999999','Contato preservado');
expect($r['details']['sheet']['link'],$input['sheet']['link'],'Link corrigido');expect(count($r['details']['sheet_corrections']),1,'Auditoria salva');
expect(PPWOO_Routes_Store::stop(601)['details']['cost'],'15.50','Custo com virgula normalizado');expect(PPWOO_Routes_Store::stop(601)['event_state'],'accepted','Evento nao reenfileirado');
expect($orders[601]->get_status(),'completed','Pedido nao reaberto');expect($orders[601]->get_meta('_packing_panel_finalization_code'),0,'Codigo somente na ultima parada');expect($orders[602]->get_meta('_packing_panel_finalization_code'),9087,'Codigo corrigido no destino');
expect($orders[601]->get_meta('_packing_panel_tracking_link'),$input['sheet']['link'],'Pedido acompanha link novo');expect(count($calls),$before,'Nao envia mensagem externa');
PPWOO_Routes_Store::$routes[95]['state']='closed';$input['revision']=$r['revision'];action('correct_sheet',$input);expect(PPWOO_Routes_Store::route(95)['state'],'closed','Historico pode corrigir sem reabrir entrega');
echo "Correcao: permissao, revisao, validacao atomica, custos, link/codigo, metadados, historico e ausencia de reenvio passaram.\n";
