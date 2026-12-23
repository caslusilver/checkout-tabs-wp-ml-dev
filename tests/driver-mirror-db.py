"""JSON bridge for the isolated loopback-only driver QA database, never a site database."""
import json
import sys
import pymysql

db = pymysql.connect(host="127.0.0.1", port=33460, user="root", password="driver-fixture-only",
                     autocommit=True, charset="utf8mb4", connect_timeout=3,
                     cursorclass=pymysql.cursors.DictCursor)
for line in sys.stdin:
    try:
        with db.cursor() as cursor:
            cursor.execute(json.loads(line)["sql"])
            result = {"ok": True, "rows": cursor.fetchall() if cursor.description else [], "count": cursor.rowcount,
                      "insert_id": cursor.lastrowid}
    except pymysql.MySQLError as error:
        result = {"ok": False, "error": str(error)}
    print(json.dumps(result, default=str), flush=True)
db.close()
