"""A tiny archive that speaks OAI-PMH and IIIF, for the tests. Run: python3 tests/fixtures.py PORT"""
import json
import sys
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

PORT = int(sys.argv[1])
BASE = f"http://127.0.0.1:{PORT}"


def record(n, extra="", status=""):
    return f"""<record><header{status}><identifier>oai:example:{n}</identifier><datestamp>2026-01-0{n}</datestamp></header>
<metadata><oai_dc:dc xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/" xmlns:dc="http://purl.org/dc/elements/1.1/">
<dc:title>Register {n}, "old" פנקס</dc:title><dc:date>188{n}</dc:date><dc:identifier>LOCAL-{n}</dc:identifier><dc:identifier>{BASE}/item/{n}</dc:identifier>{extra}</oai_dc:dc></metadata></record>"""


def oai(query):
    body = "<error code='badVerb'>no</error>"
    if query.get("resumptionToken") == ["two"]:
        body = "<ListRecords>" + record(3) + record(4, status=' status="deleted"') + "<resumptionToken/></ListRecords>"
    elif query.get("metadataPrefix") == ["oai_dc"]:
        body = "<ListRecords>" + record(1, f"<dc:relation>{BASE}/scan/1.jpg</dc:relation>") + record(2) + "<resumptionToken>two</resumptionToken></ListRecords>"
    return f'<?xml version="1.0" encoding="UTF-8"?><OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/">{body}</OAI-PMH>'


IIIF = {
    "/iiif/top.json": {"type": "Collection", "id": f"{BASE}/iiif/top.json", "items": [{"id": f"{BASE}/iiif/v3.json", "type": "Manifest"}, {"id": f"{BASE}/iiif/v2.json", "type": "Manifest"}, {"id": f"{BASE}/iiif/top.json", "type": "Collection"}]},
    "/iiif/v3.json": {"type": "Manifest", "id": f"{BASE}/iiif/v3.json", "label": {"he": ["פנקס"]}, "homepage": [{"id": f"{BASE}/item/v3", "type": "Text"}], "items": [
        {"type": "Canvas", "label": {"none": [f"{n}r"]}, **({"rendering": [{"id": f"{BASE}/text.pdf", "format": "application/pdf"}, {"id": f"{BASE}/lines.xml", "format": "application/xml", "profile": "http://www.loc.gov/standards/alto/"}]} if n == 1 else {}), "items": [{"items": [{"body": {"id": f"{BASE}/img/{n}/full/max/0/default.jpg", "type": "Image", "format": "image/jpeg"}}]}]} for n in (1, 2)]},
    "/iiif/v2.json": {"@type": "sc:Manifest", "@id": f"{BASE}/iiif/v2.json", "label": "Letters", "description": [{"@value": "Old <b>letters</b>", "@language": "en"}], "related": {"@id": f"{BASE}/item/v2"},
                      "sequences": [{"canvases": [{"label": "p. 1", "images": [{"resource": {"@id": f"{BASE}/img/9/full/full/0/default.jpg", "format": "image/jpeg"}}]}]}]},
}
IIIF["/iiif/scans-1.json"] = IIIF["/iiif/v2.json"]


class Archive(BaseHTTPRequestHandler):
    busy = True

    def do_GET(self):
        url = urlsplit(self.path)
        code, body = 404, "no"
        if url.path == "/oai":
            code, body = 200, oai(parse_qs(url.query))
        elif url.path == "/busy":  # Asks to wait once, then answers.
            code, body = (503, "wait") if Archive.busy else (200, oai({"metadataPrefix": ["oai_dc"]}).replace("two", ""))
            Archive.busy = False
        elif url.path == "/lines.xml":
            code, body = 200, (Path(__file__).parent / "layouts/alto.xml").read_text("utf-8")
        elif url.path in IIIF:
            code, body = 200, json.dumps(IIIF[url.path])
        self.send_response(code)
        if code == 503:
            self.send_header("Retry-After", "1")
        self.end_headers()
        self.wfile.write(body.encode())

    def log_message(self, *_):
        pass


HTTPServer(("127.0.0.1", PORT), Archive).serve_forever()
