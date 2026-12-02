<?php
/** Run only against the disposable fixture server in recovery-mariadb-worker.py. */
if(getenv('CTWPML_NATIVE_DB_TEST')!=='1'){echo "Set CTWPML_NATIVE_DB_TEST=1 for the disposable loopback fixture.\n";exit;}
ob_start();require __DIR__.'/recovery.test.php';ob_end_clean();
class NativeRecoveryDB {
    public string $prefix='wp_',$last_error='',$failOnce='';public array $failures=[],$pipes=[];private $process;
    function __construct(){$this->process=proc_open(['python','-u',__DIR__.'/recovery-mariadb-worker.py'],[['pipe','r'],['pipe','w'],['pipe','w']],$this->pipes);}
    function run($sql){$this->last_error='';if($this->failOnce&&str_starts_with($sql,$this->failOnce)){$this->failOnce='';$this->last_error='fixture-injected';return false;}fwrite($this->pipes[0],json_encode(['sql'=>$sql])."\n");$r=json_decode(fgets($this->pipes[1])?:'',true);if(!$r)throw new RuntimeException('SQL fixture worker failed');if(!$r['ok']){$this->last_error=$r['error'];$this->failures[]=$r;return false;}return $r;}
    function prepare($sql,...$args){foreach($args as $v)$sql=preg_replace_callback('/%[ds]/',fn($m)=>$m[0]==='%d'?(string)(int)$v:"'".str_replace("'","''",(string)$v)."'",$sql,1);return $sql;}
    function query($sql){$r=$this->run($sql);return $r===false?false:$r['count'];}
    function get_var($sql){$r=$this->run($sql);return $r===false?null:array_values($r['rows'][0]??[])[0]??null;}
    function get_col($sql){$r=$this->run($sql);return $r===false?[]:array_map(fn($row)=>array_values($row)[0],$r['rows']);}
    function get_row($sql,$type=null){return $this->get_results($sql,$type)[0]??null;}
    function get_results($sql,$type=null){$r=$this->run($sql);return $r===false?[]:$r['rows'];}
    function close(){fclose($this->pipes[0]);fclose($this->pipes[1]);fclose($this->pipes[2]);proc_close($this->process);}
}
$wpdb=new NativeRecoveryDB();$db='ctwpml_fixture_'.bin2hex(random_bytes(5));$created=false;
try{
 if($wpdb->query("CREATE DATABASE $db")===false)throw new RuntimeException($wpdb->last_error);$created=true;$wpdb->query("USE $db");
 $wpdb->query("SET SESSION sql_mode='STRICT_TRANS_TABLES,ONLY_FULL_GROUP_BY,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
 $source=file_get_contents(dirname(__DIR__).'/inc/recovery/class-recovery.php');preg_match_all('/dbDelta\("([\s\S]*?)"\);/',$source,$schemas);
 foreach($schemas[1] as $sql){$sql=str_replace(['$charset','$c','$a','$e'],['DEFAULT CHARSET=utf8mb4','wp_ctwpml_recovery_cases','wp_ctwpml_recovery_attempts','wp_ctwpml_recovery_events'],$sql);if($wpdb->query($sql)===false)throw new RuntimeException($wpdb->last_error);}
 foreach([9,10] as $id){$wpdb->query("INSERT INTO wp_ctwpml_recovery_cases (id,identity_hash,identified,contact,context,created_at,updated_at) VALUES ($id,'person-$id',1,'','{}',NOW(),NOW())");}
 foreach([7=>9,8=>9,20=>10] as $id=>$case)$wpdb->query("INSERT INTO wp_ctwpml_recovery_attempts (id,case_id,trace_id,page_id,device,created_at,updated_at) VALUES ($id,$case,'trace-$id','page-$id','{}',NOW(),NOW())");
 foreach([7,7,8,20] as $i=>$id)$wpdb->query("INSERT INTO wp_ctwpml_recovery_events (attempt_id,event_key,name,ok,detail,created_at) VALUES ($id,'event-$i','TEST_EVENT',0,'{}',NOW())");
 $admin=true;$nonce=true;$_SERVER['REQUEST_METHOD']='POST';$_POST=['operation'=>'clear_logs_preview','ids'=>[9],'attempts'=>[7]];
 $r=callRecovery('admin');checkRecovery($r->ok&&$r->data['upper']===2,'Preview did not scope selected attempt');$upper=$r->data['upper'];
 $wpdb->query("INSERT INTO wp_ctwpml_recovery_events (attempt_id,event_key,name,ok,detail,created_at) VALUES (7,'new-event','NEW_EVENT',1,'{}',NOW())");
 $_POST=['operation'=>'clear_logs','ids'=>[9],'attempts'=>[7],'upper'=>$upper,'confirm'=>'clear-execution-logs'];$r=callRecovery('admin');
 if(!$r->ok)throw new RuntimeException('Native cleanup failed: '.json_encode($wpdb->failures));
 checkRecovery($r->data['removed']===2,'Wrong removal count');
 checkRecovery((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_ctwpml_recovery_events WHERE attempt_id=7 AND name='NEW_EVENT'")===1,'Concurrent event lost');
 checkRecovery((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_ctwpml_recovery_events WHERE attempt_id IN (8,20)")===2,'Unselected attempts changed');
 checkRecovery((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_ctwpml_recovery_events WHERE name='EXECUTION_LOGS_CLEARED' AND ok=0")===1,'Error metric receipt lost');
 checkRecovery((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_ctwpml_recovery_attempts')===3,'Attempt receipt deleted');
 // Fail after receipt insertion: native transaction must restore the original rows.
 $before=(int)$wpdb->get_var('SELECT COUNT(*) FROM wp_ctwpml_recovery_events');
 $upper=(int)$wpdb->get_var('SELECT MAX(id) FROM wp_ctwpml_recovery_events');
 $wpdb->failOnce='DELETE e FROM';$_POST=['operation'=>'clear_logs','ids'=>[9],'attempts'=>[7],'upper'=>$upper,'confirm'=>'clear-execution-logs'];$r=callRecovery('admin');
 checkRecovery(!$r->ok&&$r->data['code']==='cleanup_delete','Safe failure phase missing');
 checkRecovery((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_ctwpml_recovery_events')===$before,'Transaction failed to restore events/receipt');
 // More than one receipt batch, still restricted to the selected person.
 for($id=100;$id<305;$id++){
  $wpdb->query("INSERT INTO wp_ctwpml_recovery_attempts (id,case_id,trace_id,page_id,device,created_at,updated_at) VALUES ($id,9,'trace-$id','page-$id','{}',NOW(),NOW())");
  $wpdb->query("INSERT INTO wp_ctwpml_recovery_events (attempt_id,event_key,name,ok,detail,created_at) VALUES ($id,'bulk-$id','BULK_EVENT',1,'{}',NOW())");
 }
 $_POST=['operation'=>'clear_logs_preview','ids'=>[9]];$r=callRecovery('admin');
 $_POST=['operation'=>'clear_logs','ids'=>[9],'upper'=>$r->data['upper'],'confirm'=>'clear-execution-logs'];$r=callRecovery('admin');
 checkRecovery($r->ok,'Bulk cleanup failed');
 checkRecovery((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_ctwpml_recovery_events WHERE name='BULK_EVENT'")===0,'Bulk events retained');
 checkRecovery((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_ctwpml_recovery_events WHERE attempt_id>=100 AND name='EXECUTION_LOGS_CLEARED'")===205,'Bulk receipts missing');
 checkRecovery((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_ctwpml_recovery_events WHERE attempt_id=20')===1,'Bulk crossed person boundary');
 echo "Native MariaDB cleanup: strict SQL, selected attempt, newer events, other person, error metrics, native rollback and 205-attempt batch passed.\n";
}finally{if($created)$wpdb->query("DROP DATABASE $db");$wpdb->close();}
