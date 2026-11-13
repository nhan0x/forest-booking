#!/usr/bin/env python3
"""Start the local demo without changing the existing MySQL service."""
from pathlib import Path
import os, subprocess, socket, sys, time
ROOT = Path(__file__).resolve().parents[1]
WORK = ROOT.parents[1] / 'work'
ENV = dict(os.environ, DYLD_LIBRARY_PATH=str(ROOT / '.runtime/lib'))
PHP = '/opt/homebrew/bin/php'
DB_BIN = Path('/opt/homebrew/opt/mariadb/bin')

def reachable(port):
    try:
        with socket.create_connection(('127.0.0.1', port), timeout=1): return True
    except OSError: return False

if not reachable(3307):
    if not (WORK / 'mariadb/mysql').is_dir():
        sys.exit('Local MariaDB data is missing. Configure .env and run migrations first.')
    with (WORK / 'mariadb-launch.log').open('a') as log:
        subprocess.Popen([str(DB_BIN / 'mariadbd'), '--no-defaults', f'--datadir={WORK / "mariadb"}', f'--socket={WORK / "mariadb.sock"}', f'--pid-file={WORK / "mariadb.pid"}', '--port=3307', '--bind-address=127.0.0.1', '--skip-name-resolve', f'--log-error={WORK / "mariadb.log"}'], stdout=log, stderr=log, start_new_session=True)
    for _ in range(40):
        if reachable(3307): break
        time.sleep(.25)
    else: sys.exit('MariaDB failed to start. See work/mariadb.log.')
if not reachable(8000):
    with (ROOT / 'storage/logs/server.log').open('a') as log:
        process = subprocess.Popen([PHP, '-S', '127.0.0.1:8000', '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], cwd=ROOT / 'public', env=ENV, stdout=log, stderr=log, start_new_session=True)
    (ROOT / '.runtime/web.pid').write_text(str(process.pid))
    for _ in range(40):
        if reachable(8000): break
        time.sleep(.1)
    else: sys.exit('Web server failed to start. See storage/logs/server.log.')
print('Forest Booking: http://127.0.0.1:8000/admin')
