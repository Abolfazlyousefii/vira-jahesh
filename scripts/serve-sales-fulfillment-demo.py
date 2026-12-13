"""Serve the synthetic sales workflow demo on loopback only."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlsplit

ROOT = Path(__file__).resolve().parents[1]
DEMO = ROOT / "docs" / "design" / "sales-fulfillment-demo"
FONTS = ROOT / "node_modules" / "@fontsource" / "vazir" / "files"
ASSETS = {
    "/": (DEMO / "index.html", "text/html; charset=utf-8"),
    "/style.css": (DEMO / "style.css", "text/css; charset=utf-8"),
    "/app.js": (DEMO / "app.js", "text/javascript; charset=utf-8"),
    "/workflow.js": (DEMO / "workflow.js", "text/javascript; charset=utf-8"),
    "/vira.svg": (ROOT / "public" / "images" / "vira-symbol.svg", "image/svg+xml"),
    "/vazir-regular.woff2": (FONTS / "vazir-all-400-normal.woff2", "font/woff2"),
    "/vazir-bold.woff2": (FONTS / "vazir-all-700-normal.woff2", "font/woff2"),
    "/lucide.js": (ROOT / "node_modules" / "lucide" / "dist" / "umd" / "lucide.min.js", "text/javascript"),
}


class DemoHandler(BaseHTTPRequestHandler):
    def do_GET(self):
        asset = ASSETS.get(urlsplit(self.path).path)
        if asset is None or not asset[0].is_file():
            self.send_error(404)
            return
        body = asset[0].read_bytes()
        self.send_response(200)
        self.send_header("Content-Type", asset[1])
        self.send_header("Cache-Control", "no-store")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)


if __name__ == "__main__":
    print("Sales fulfillment demo: http://127.0.0.1:8044/", flush=True)
    ThreadingHTTPServer(("127.0.0.1", 8044), DemoHandler).serve_forever()
