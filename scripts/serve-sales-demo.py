"""Loopback-only sales UI demo; no app imports, database, or write endpoints."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlparse, parse_qs
import json
ROOT = Path(__file__).resolve().parents[1] / 'docs' / 'design'
class DemoHandler(BaseHTTPRequestHandler):
    def do_GET(self):
        url = urlparse(self.path)
        if url.path == '/api/products':
            args = parse_qs(url.query)
            value = lambda k, default='': args.get(k, [default])[0]
            rows = json.loads((ROOT / 'invoice-products-demo.json').read_text(encoding='utf-8'))
            term = value('q').strip().casefold()
            rows = [p for p in rows if (not term or term in (p['name']+' '+p['sku']+' '+p['description']).casefold()) and (not value('category') or p['category'] == value('category')) and (value('stock') != '1' or p['stock'] > 0)]
            if value('sort') in ('low', 'high'):
                rows.sort(key=lambda p: p['price'], reverse=value('sort') == 'high')
            body = json.dumps(rows, ensure_ascii=False).encode('utf-8')
            mime = 'application/json; charset=utf-8'
        elif url.path in ('/', '/sales-invoice-demo.html'):
            body = (ROOT / 'sales-invoice-demo.html').read_bytes()
            mime = 'text/html; charset=utf-8'
        else:
            self.send_error(404)
            return
        self.send_response(200)
        self.send_header('Content-Type', mime)
        self.send_header('Cache-Control', 'no-store')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)
if __name__ == '__main__':
    print('Sales demo: http://127.0.0.1:8038/sales-invoice-demo.html', flush=True)
    ThreadingHTTPServer(('127.0.0.1', 8038), DemoHandler).serve_forever()
