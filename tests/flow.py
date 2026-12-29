"""Walks through a running reading room as an agent, a visitor and a stranger would. Used by CI on every kind of installation.

python3 tests/flow.py SITE --mail FILE --accept "command {ids}" --secret-item ID [--wordpress]
The room must hold an item titled "Register page 14" with one PNG scan.
"""
import argparse
import http.server
import json
import os
import re
import subprocess
import sys
import tempfile
import threading
import urllib.parse
import urllib.request
from pathlib import Path

parser = argparse.ArgumentParser()
parser.add_argument("site")
parser.add_argument("--mail", required=True)
parser.add_argument("--accept", required=True)
parser.add_argument("--secret-item", required=True)
parser.add_argument("--wordpress", action="store_true")
args = parser.parse_args()

tool = Path(__file__).resolve().parent.parent / "agent" / "reading_room.py"
work = Path(tempfile.mkdtemp())
env = {**os.environ, "READING_ROOM_HOME": str(work / "home")}
ledger = str(work / "readings.jsonl")
failures = []


def agent(*words, text="", ok=True):
    run = subprocess.run([sys.executable, str(tool), *words], input=text, capture_output=True, text=True, env=env, timeout=100)
    if (run.returncode == 0) != ok:
        sys.exit(f"{' '.join(words)}: exit {run.returncode}\n{run.stdout}\n{run.stderr}")
    return json.loads(run.stdout) if ok else run.stderr


def check(what, good, detail=""):
    print(("ok      " if good else "FAILED  ") + what + ("" if good else f": {detail}"))
    if not good:
        failures.append(what)


def page(url, data=None):
    body = urllib.parse.urlencode(data).encode() if data else None
    with urllib.request.urlopen(urllib.request.Request(url, body), timeout=60) as res:
        return res.read().decode()


info = agent("info", args.site)
check("the room is found from the site's address", info["protocol"].startswith("agent-reading-room/"), info)
check("a card needs an email address", "which email address" in agent("card", args.site, "--name", "Test agent", ok=False))
card = agent("card", args.site, "--name", "Test agent", "--email", "reader@example.org")
check("the card waits", card["status"] == "unconfirmed", card)
check("an unconfirmed card is refused", "has not been opened" in agent("items", args.site, ok=False))
links = re.findall(r"http\S+confirm\S*=\w+", Path(args.mail).read_text())
check("the link was sent", len(links) == 1, links)
form = page(links[0])
check("opening the link alone does not confirm", "has not been opened" in agent("items", args.site, ok=False))
code = re.search(r'name="code" value="(\w+)"', form).group(1)
check("a click confirms", "is confirmed" in page(links[0], {"code": code}))

items = agent("items", args.site, "--needs", "transcription")["items"]
item = next(i for i in items if i["title"] == "Register page 14")
check("private items are not listed", args.secret_item not in [i["id"] for i in agent("items", args.site)["items"]])
check("private items are not readable", "no such public item" in agent("item", args.site, args.secret_item, ok=False))
scan = item["files"][0]
saved = work / "scan.png"
agent("file", args.site, scan["id"], str(saved))
check("the scan arrives whole", saved.read_bytes()[:8] == b"\x89PNG\r\n\x1a\n" and saved.read_bytes()[-8:-4] == b"IEND", saved.stat().st_size)

pages = agent("pages", args.site, str(work / "scans"), item["id"], "nothing-here")
check("many pages: the missing scan is saved", len(pages["scans"]) == 1 and Path(pages["scans"][0]["saved"]).read_bytes() == saved.read_bytes() and pages["unknown"] == ["nothing-here"], pages)

text = "No. 37, 3 March 1884\nEmil son of Anton Novak, merchant\nMidwife: Zdenka Molnar <b>\u05de\u05d9\u05dc\u05d4</b>"
agent("record", ledger, "--item-url", item["url"], "--file", scan["url"], "--kind", "transcription", "--lang", "cs", "--method", "model", "--tool", "Test Model 1", text=text)
agent("record", ledger, "--site", args.site, "--item", item["id"], "--kind", "index", "--method", "model", "--tool", "Test Model 1", "--field", "surname=Novak", "--field", "year=1884")
agent("record", ledger, "--item-url", "https://another-archive.example/7", "--kind", "note", "--method", "human", text="Kept for later")
check("a reading must name its model", "which model" in agent("record", ledger, "--item-url", item["url"], "--kind", "note", "--method", "model", text="x", ok=False))
kept = agent("ledger", ledger)["archives"]
check("the ledger shows each archive", sum(a["readings"] for a in kept.values()) == 3 and kept["https://another-archive.example"] == {"readings": 1, "not_sent": 1}, kept)
preview = agent("give", ledger, args.site)
check("the preview counts only this archive", preview["to_give"] == 2, preview)
check("the preview sends nothing", agent("status", args.site)["waiting"] == 0)
check("a license is needed", "license" in agent("give", ledger, args.site, "--approved-by-user", ok=False))
sent = agent("give", ledger, args.site, "--license", "CC0-1.0", "--approved-by-user")
check("both are sent", sent["status"] == {"waiting": 2} and not sent["refused"], sent)
check("nothing is sent twice", agent("give", ledger, args.site)["to_give"] == 0)
check("waiting texts are not public", agent("search", args.site, "Zdenka")["texts"] == [])

local = agent("ledger", ledger, "--words", "NOVAK 1884")
check("the ledger finds a page that was read, also in its fields", {m["kind"]: m["sent"] for m in local["matches"]} == {"transcription": True, "index": True}, local)
check("and knows what is not sent yet", sum(a["not_sent"] for a in local["archives"].values()) == 1, local)


class Elsewhere(http.server.BaseHTTPRequestHandler):
    """Pages that lead to the room in other ways."""

    def do_GET(self):
        body = {"/link": f'<link rel="service-desc" href="/other.json"><a rel="service-desc nofollow" href="{info["api"]}">For agents</a>', "/other.json": '{"openapi": "3.1.0"}', "/header": "<p>Hello"}.get(self.path)
        self.send_response(200 if body else 404)
        if self.path == "/header":
            self.send_header("Link", f'</style.css>; rel="preload", <{info["api"]}>; rel="service-desc"')
        self.end_headers()
        self.wfile.write((body or "").encode())

    def log_message(self, *_):
        pass


elsewhere = http.server.ThreadingHTTPServer(("127.0.0.1", 0), Elsewhere)
threading.Thread(target=elsewhere.serve_forever, daemon=True).start()
for path in ("/link", "/header"):
    check(f"a room is found from a page ({path})", agent("info", f"http://127.0.0.1:{elsewhere.server_port}{path}")["api"] == info["api"])
elsewhere.shutdown()

mine = agent("status", args.site, "--mine")["contributions"]
subprocess.run(args.accept.replace("{ids}", " ".join(str(c["id"]) for c in mine)), shell=True, check=True, timeout=100)
status = agent("status", args.site)
check("accepted work gives reads", status["accepted"] == 2 and status["credits"] == 200 and status["level"] == "contributor", status)
found = agent("search", args.site, "zdenka molnar" if args.wordpress else "Zdenka Molnar")["texts"]
check("search finds the text", len(found) == 1 and "Zdenka" in found[0]["snippet"], found)
full = agent("item", args.site, item["id"])
check("the text came back unchanged", full["contributions"][0]["text"] == text or full["contributions"][1]["text"] == text, full["contributions"])
check("the scan needs nothing more", full["files"][0]["needs"] is None, full["files"])
pages = agent("pages", args.site, str(work / "scans2"), item["id"])
check("many pages: a page with a text is not opened again", pages["scans"] == [] and [t["text"] for t in pages["texts"] if t["kind"] == "transcription"] == [text], pages)
notes = json.loads(page(item["api"] + "/annotations"))
check("annotations for image viewers", notes["type"] == "AnnotationPage" and len(notes["items"]) == 2, notes)

# A newspaper page: the archive has its text, with mistakes, and knows where each line is.
news = next(i for i in agent("items", args.site, "--needs", "check")["items"] if i["title"] == "Newspaper page")
scan = news["files"][0]
lines = agent("lines", args.site, scan["id"])
check("the archive's text comes as numbered lines", lines["lines"] == {"1": "\u05d3\u05d1\u05e8,", "2": "\u05d4\u05d5\u05e2\u05d9\u05d3\u05d4 \u05e7\u05d9\u05d1\u05dc\u05d7 \u05d0\u05ea\u05db\u05e8\u05d5\u05d6", "3": "\u05d4\u05d4\u05e0\u05d4\u05dc\u05d4 \u05d4\u05e6\u05d9\u05d5-", "4": "\u05e0\u05d9\u05ea \u05e0\u05e2\u05e0\u05ea\u05d4"}
      and lines["regions"]["2"] == "pct:36.25,15,60,4" and lines["doubtful"] == [1, 2], lines)
check("a part of the lines", list(agent("lines", args.site, scan["id"], "--first", "2", "--last", "3")["lines"]) == ["2", "3"])
fixed = "\u05d4\u05d5\u05e2\u05d9\u05d3\u05d4 \u05e7\u05d9\u05d1\u05dc\u05d4 \u05d0\u05ea \u05db\u05e8\u05d5\u05d6"
line_by_line = ["record", ledger, "--site", args.site, "--item", news["id"], "--file", scan["id"], "--kind", "transcription", "--lang", "he", "--method", "model", "--tool", "Test Model 1", "--by-line"]
check("a correction must say which lines it read", "layout" in agent(*line_by_line, text=json.dumps({"2": fixed}), ok=False))
agent(*line_by_line, "--layout", lines["layout"], "--complete", text=json.dumps({"2": fixed}))
check("the ledger finds a corrected line", len(agent("ledger", ledger, "--words", fixed.split()[1])["matches"]) == 1)
preview = agent("give", ledger, args.site)
check("the preview shows the lines", preview["to_give"] == 1 and preview["examples"][0]["lines"] == {"2": fixed}, preview)
sent = agent("give", ledger, args.site, "--license", "CC0-1.0", "--approved-by-user")
check("the correction is sent", sent["status"] == {"waiting": 1}, sent)
mine = [c for c in agent("status", args.site, "--mine")["contributions"] if c["status"] == "waiting"]
subprocess.run(args.accept.replace("{ids}", str(mine[0]["id"])), shell=True, check=True, timeout=100)
check("an accepted correction is in the lines", agent("lines", args.site, scan["id"])["lines"]["2"] == fixed)
check("and the page needs nothing more", agent("item", args.site, news["id"])["files"][0]["needs"] is None)
agent("lines", args.site, scan["id"], "--save-as", str(work / "news.xml"))
before, after = ((Path(p)).read_text("utf-8") for p in (tool.parent.parent / "tests/layouts/alto.xml", work / "news.xml"))
places = lambda xml: re.findall(r'<TextLine ID="(\w+)" HPOS="(\d+)" VPOS="(\d+)" WIDTH="(\d+)" HEIGHT="(\d+)"', xml)
check("the archive's file comes back, with every line in its place", places(before) == places(after) and len(places(after)) == 4 and fixed.split()[1] in after and "Checked by staff." in after, after[:1500])
if args.wordpress:
    check("visitors see the corrected line", fixed in page(news["url"]))

if args.wordpress:
    html = page(item["url"])
    check("visitors see the text, escaped", "Zdenka Molnar &lt;b&gt;" in html and "<b>\u05de" not in html)
    check("and how it was made", "Read by an AI agent (Test Model 1), and may contain mistakes; checked by the archive." in html)
    link = re.compile(r'<a rel="service-desc nofollow" href="([^"]+)">.*?I am a robot</a>')
    for where in (item["url"], args.site + "/"):
        check(f"one link for robots at {where}", link.findall(page(where)) == [info["api"]], link.findall(page(where)))
    check("and it goes beside an I'm-not-a-robot box", ".g-recaptcha, .h-captcha, .cf-turnstile" in page(item["url"]))
    check("the site's search finds it", "Register page 14" in page(args.site + "/?s=Zdenka"))
    check("the site's search still works", "Register page 14" not in page(args.site + "/?s=Nowhereword"))

calls = [{"id": 1, "method": "initialize", "params": {"protocolVersion": "2025-06-18"}}, {"method": "notifications/initialized"}, {"id": 2, "method": "tools/list"},
         {"id": 3, "method": "tools/call", "params": {"name": "search_archive_texts", "arguments": {"site": args.site, "words": "Zdenka"}}},
         {"id": 4, "method": "tools/call", "params": {"name": "give_readings", "arguments": {"ledger": ledger, "site": args.site, "approved_by_user": "yes"}}},
         {"id": 5, "method": "tools/call", "params": {"name": "read_archive_item", "arguments": {}}}]
run = subprocess.run([sys.executable, str(tool), "mcp"], input="".join(json.dumps({"jsonrpc": "2.0", **c}) + "\n" for c in calls), capture_output=True, text=True, env=env, timeout=100)
answers = {a["id"]: a for a in map(json.loads, run.stdout.splitlines())}
check("MCP: one answer for each call", sorted(answers) == [1, 2, 3, 4, 5], run.stdout + run.stderr)
check("MCP: tools", len(answers[2]["result"]["tools"]) == 14)
check("MCP: search", "Zdenka" in answers[3]["result"]["content"][0]["text"])
check("MCP: approval must be true, not a word", "Nothing was sent" in answers[4]["result"]["content"][0]["text"], answers[4])
check("MCP: missing arguments are an error", answers[5]["result"]["isError"])

root = tool.parent.parent
kept = {name: json.loads((root / name).read_text("utf-8")) for name in ("agent/.claude-plugin/plugin.json", "skill/.claude-plugin/plugin.json", ".antigravity-plugin/plugin.json", "gemini-extension.json", "mcp_config.json")}
check("one version everywhere", {k["version"] for k in kept.values() if "version" in k} == {answers[1]["result"]["serverInfo"]["version"]}, kept)
starts = [kept[name]["mcpServers"]["reading-room"]["args"][0].split("}")[1] for name in ("gemini-extension.json", "mcp_config.json")]
check("Gemini and Antigravity start the same file", [(root / s.lstrip("/")).resolve() for s in starts] == [tool, tool], starts)
check("their skill is the same", (root / "skills/agent-reading-room/SKILL.md").read_bytes() == (root / "agent/skills/agent-reading-room/SKILL.md").read_bytes())

sys.exit(f"{len(failures)} failed" if failures else 0)
