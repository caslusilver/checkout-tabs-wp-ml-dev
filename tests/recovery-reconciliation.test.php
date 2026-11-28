<?php
require __DIR__.'/recovery.test.php';
class Reconcile_DB extends Recovery_DB {
    public array $matches=[];
    function get_results($sql,$type=null){$GLOBALS['queries'][]=$sql;return str_contains($sql,'identity_hash=')?$this->matches:[];}
}
$wpdb=new Reconcile_DB();
class Reconcile_Order extends Recovery_Order {function get_date_created(){return new DateTimeImmutable('2026-11-28 16:00:00 UTC');}}
$order=new Reconcile_Order(9001);$order->status='processing';
$protect=new ReflectionMethod(CTWPML_Recovery::class,'protect');
$wpdb->matches=[['id'=>10,'created_at'=>'2026-11-27 12:00:00','contact'=>$protect->invoke(null,['email'=>'FIXTURE@example.test'])],['id'=>11,'created_at'=>'2026-11-29 12:00:00','contact'=>$protect->invoke(null,['email'=>'fixture@example.test'])],['id'=>12,'created_at'=>'2026-11-27 12:00:00','contact'=>$protect->invoke(null,['email'=>'other@example.test'])]];
$queries=[];CTWPML_Recovery::reconcile_order($order);
$writes=array_values(array_filter($queries,fn($s)=>str_contains($s,"SET state='bought'")));
checkRecovery(count($writes)===1&&str_contains($writes[0],'id=10 '),'Exact email/chronology reconciliation failed');
checkRecovery(str_contains($writes[0],'order_id=0'),'Existing order could be overwritten');
$order->status='pending';$queries=[];CTWPML_Recovery::reconcile_order($order);checkRecovery(!$queries,'Pending order marked purchased');
$order->status='completed';$queries=[];CTWPML_Recovery::reconcile_order($order);checkRecovery((bool)$queries,'Completed paid order ignored');
$filtered=CTWPML_Recovery::detail(['requested'=>'flat_rate:3','applied'=>'flat_rate:4','blockingReasons'=>['shipping_pending','secret@example.test'],'resp'=>['secret'=>'no'],'requested_bad'=>'no']);
checkRecovery($filtered===['requested'=>'flat_rate:3','applied'=>'flat_rate:4','blockingReasons'=>['shipping_pending']],'Shipping diagnostics leaked arbitrary content');
echo "Reconciliation: exact email, chronology, paid statuses, existing-order protection and safe diagnostics passed.\n";
