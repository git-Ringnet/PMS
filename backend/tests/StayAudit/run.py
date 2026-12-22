"""Run the PMS comparison on a disposable, loopback-only MariaDB instance (XAMPP)."""
from pathlib import Path
import os
import secrets
import socket
import subprocess
import sys
import tempfile
import time

HERE = Path(__file__).resolve().parent
BIN = Path(os.environ.get("MARIADB_BIN", r"C:\xampp\mysql\bin"))
with tempfile.TemporaryDirectory(prefix="stay-audit-") as tmp:
    data = Path(tmp) / "data"
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = str(sock.getsockname()[1])
    pw = secrets.token_hex(18)
    init = subprocess.run([BIN / "mysql_install_db.exe", "--datadir=" + str(data),
                           "--port=" + port, "--password=" + pw, "--silent"])
    if init.returncode:
        sys.exit("Cannot initialize private database")
    server = subprocess.Popen([BIN / "mysqld.exe", "--no-defaults", "--datadir=" + str(data),
                               "--bind-address=127.0.0.1", "--port=" + port, "--skip-log-bin",
                               "--innodb-flush-log-at-trx-commit=2", "--character-set-server=utf8mb4",
                               "--collation-server=utf8mb4_unicode_ci", "--tmpdir=" + tmp,
                               "--log-error=" + str(Path(tmp) / "mariadb.log")])
    try:
        for attempt in range(150):
            if server.poll() is not None:
                sys.exit((Path(tmp) / "mariadb.log").read_text(errors="replace")[-1200:])
            try:
                with socket.create_connection(("127.0.0.1", int(port)), timeout=0.2):
                    break
            except OSError:
                time.sleep(.1)
        else:
            sys.exit("MariaDB startup timed out")
        env = dict(os.environ, APP_ENV="testing", CACHE_STORE="array", SESSION_DRIVER="array",
                   QUEUE_CONNECTION="sync", BROADCAST_CONNECTION="null", MAIL_MAILER="array",
                   DB_HOST="127.0.0.1", DB_PORT=port, DB_USERNAME="root", DB_PASSWORD=pw,
                   DB_CONNECTION="mysql", SYSTEM_DB_CONNECTION="mysql", DB_URL="",
                   DB_DATABASE="stay_audit", DB_DATABASE_SYSTEM="stay_audit", DB_SOCKET="",
                   STAY_AUDIT_DATA=str(data), APP_CONFIG_CACHE=str(Path(tmp) / "config.php"),
                   LOG_CHANNEL="stderr")
        for branch in range(1, 5):
            env[f"DB_DATABASE_HKT{branch}"] = "stay_audit"
        result = subprocess.run(["php", HERE / "audit.php", *sys.argv[1:]], cwd=HERE.parents[1], env=env)
    finally:
        if server.poll() is None:
            subprocess.run([BIN / "mysqladmin.exe", "--no-defaults", "--protocol=tcp", "-h127.0.0.1",
                            "-P"+port, "-uroot", "shutdown"], env=dict(os.environ, MYSQL_PWD=pw),
                           timeout=20)
            server.wait(timeout=20)
    sys.exit(result.returncode)
