"""Serve only generated synthetic outputs, with real 404 and fixed MIME types."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import unquote, urlsplit
import json
import mimetypes
import sys

root = Path(sys.argv[1]).resolve()

class Handler(BaseHTTPRequestHandler):
    def do_HEAD(self):
        self.respond(False)

    def do_GET(self):
        self.respond(True)

    def respond(self, body):
        path = unquote(urlsplit(self.path).path)
        if not path.startswith('/release/'):
            self.send_error(404)
            return
        relative = path[len('/release/'):]
        candidate = (root / relative).resolve()
        if not candidate.is_relative_to(root):
            self.send_error(404)
            return
        if candidate.is_dir():
            candidate /= 'index.html'
        status = 200
        if not candidate.is_file():
            candidate = root / '404.html'
            status = 404
        data = candidate.read_bytes()
        content_type = {'.js': 'application/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.json': 'application/json', '.pdf': 'application/pdf'}.get(candidate.suffix, mimetypes.guess_type(candidate.name)[0] or 'application/octet-stream')
        self.send_response(status)
        self.send_header('Content-Type', content_type)
        self.send_header('Content-Length', str(len(data)))
        self.send_header('X-Content-Type-Options', 'nosniff')
        self.end_headers()
        if body:
            self.wfile.write(data)

    def log_message(self, *args):
        pass

server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
print(json.dumps({'port': server.server_port}), flush=True)
server.serve_forever()
