"""Valida status, JSON e cache do monitor sem depender de instalação WordPress."""
import json
from pathlib import Path
import socket
import subprocess
import sys
import time
from urllib.error import HTTPError, URLError
from urllib.request import Request, urlopen

root = Path(__file__).resolve().parents[1]
with socket.socket() as sock:
    sock.bind(('127.0.0.1', 0))
    port = sock.getsockname()[1]
server = subprocess.Popen([sys.argv[1] if len(sys.argv) > 1 else 'php', '-S', f'127.0.0.1:{port}', str(root/'tests/monitor-http.php')], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
try:
    for attempt in range(50):
        try:
            with socket.create_connection(('127.0.0.1', port), timeout=.1):
                break
        except OSError:
            time.sleep(.1)
    for case, method, status in [('allowed','GET',200),('denied','GET',403),('disabled','GET',404),('allowed','POST',405),('allowed','HEAD',200),('denied','HEAD',403)]:
        request = Request(f'http://127.0.0.1:{port}/site/monitor-version?case={case}', method=method, headers={'X-Forwarded-For':'127.0.0.1'})
        try:
            response = urlopen(request, timeout=5)
        except HTTPError as error:
            response = error
        with response:
            body = response.read()
            assert response.status == status, (case, method, response.status)
            assert 'no-store' in response.headers['Cache-Control']
            assert response.headers['X-Robots-Tag'] == 'noindex, nofollow'
            if method == 'HEAD':
                assert body == b''
            else:
                data = json.loads(body)
                assert (data == {'wordpress_version':'fixture-version'}) if status == 200 else 'wordpress_version' not in data
    print('6 respostas HTTP do monitor verificadas: IP, spoofing, método, JSON e cache.')
finally:
    server.terminate()
    server.wait(timeout=5)
