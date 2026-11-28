"""Execute the actual generated read query against relational fixtures (SQLite; MySQL still needs site QA)."""
import json, os, sqlite3, subprocess
php=os.environ['VAULT_PHP']
args=[php,'-d','extension_dir='+os.environ['VAULT_PHP_EXT'],'-d','extension=openssl','-r',"require 'tests/recovery.test.php'; $wpdb=new Recovery_DB(); $transients['ctwpml_rec_reconcile']=1; $_POST=['operation'=>'list','state'=>'all']; $queries=[]; callRecovery('admin'); foreach($queries as $sql)if(str_contains($sql,'SELECT c.*'))echo 'SQL:'.json_encode($sql).PHP_EOL;"]
r=subprocess.run(args,capture_output=True,text=True,check=True)
query=json.loads(next(s[4:] for s in r.stdout.splitlines() if s.startswith('SQL:')))
db=sqlite3.connect(':memory:');db.row_factory=sqlite3.Row
db.executescript("CREATE TABLE wp_ctwpml_recovery_cases(id INTEGER,identity_hash TEXT,identified INTEGER,has_error INTEGER,updated_at TEXT); CREATE TABLE wp_ctwpml_recovery_attempts(id INTEGER,case_id INTEGER);")
db.executemany('INSERT INTO wp_ctwpml_recovery_cases VALUES(?,?,?,?,?)',[(1,'same',1,1,'2200-01-01'),(2,'same',1,0,'2200-01-01'),(3,'other',1,0,'2200-01-01'),(4,'anonymous',0,0,'2200-01-01')])
db.executemany('INSERT INTO wp_ctwpml_recovery_attempts VALUES(?,?)',[(1,1),(2,2),(3,3),(4,4)])
rows=[dict(r) for r in db.execute(query)]
assert len(rows)==2,rows
assert rows[0]['id']==2 and rows[0]['attempts']==2 and rows[0]['group_has_error']==1,rows
assert rows[1]['id']==3,rows
print('Grouping actual query: one row per identity, combined history, error priority and anonymous exclusion passed (SQLite).')
