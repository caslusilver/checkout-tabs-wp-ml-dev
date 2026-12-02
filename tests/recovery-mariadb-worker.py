"""JSON bridge to a disposable loopback-only MariaDB, used by the PHP fixture."""
import json
import sys
import pymysql

db = pymysql.connect(host="127.0.0.1", port=33457, user="root", password="ctwpml-fixture-only",
                     autocommit=True, charset="utf8mb4", connect_timeout=3,
                     cursorclass=pymysql.cursors.DictCursor)
for line in sys.stdin:
    try:
        with db.cursor() as cursor:
            cursor.execute(json.loads(line)["sql"])
            rows = cursor.fetchall() if cursor.description else []
            result = {"ok": True, "rows": rows, "count": cursor.rowcount}
    except pymysql.MySQLError as error:
        result = {"ok": False, "errno": error.args[0], "error": str(error)}
    print(json.dumps(result, default=str), flush=True)
db.close()
