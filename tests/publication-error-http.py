"""Exercise actual status/header/body behavior using two synthetic theme shells."""
from pathlib import Path
from html import unescape
from urllib.error import HTTPError, URLError
from urllib.request import Request, urlopen
import os
import socket
import subprocess
import sys
import time

root=Path(__file__).resolve().parents[1]
for theme in ('alpha','beta'):
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
    environment=dict(os.environ,GAMB_ERROR_FIXTURE_DIR=str(root/'tests/runtime/autonomous'/f'{theme}-relative'))
    server=subprocess.Popen([sys.argv[1],'-S',f'127.0.0.1:{port}',str(root/'tests/fixtures/publication-error-router.php')],env=environment,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    try:
        for attempt in range(50):
            try:
                with socket.create_connection(('127.0.0.1',port),timeout=.1):break
            except OSError:time.sleep(.1)
        for path,status in (('/waiting',503),('/fallback',503),('/forbidden',403),('/missing',404)):
            for method in ('GET','HEAD'):
                try:response=urlopen(Request(f'http://127.0.0.1:{port}'+path,method=method),timeout=10)
                except HTTPError as error:response=error
                with response:
                    data=response.read().decode('utf-8')
                    assert response.status==status,(theme,path,response.status)
                    assert response.headers.get_content_type()=='text/html'
                    assert response.headers['Cache-Control']=='no-store'
                    assert response.headers['X-Robots-Tag']=='noindex, nofollow'
                    assert 'Content-Security-Policy' not in response.headers
                    if method=='HEAD':assert data==''
                    else:
                        assert f'Layout {theme.title()}' in unescape(data) and f'Rodapé {theme.title()}' in unescape(data),(theme,path,data[:300])
                        assert 'Mensagem &lt;literal&gt;' in data
                        assert '404 '+theme.title() not in data
                        if path=='/waiting':(root/'tests/runtime/autonomous'/f'error-layout-{theme}.html').write_text(data,encoding='utf-8')
    finally:
        server.terminate();server.wait(timeout=10)
print('16 respostas de erro: dois layouts, preferência por 404, fallback de página, 403/404/503 reais, HEAD, no-store e mensagem escapada.')
