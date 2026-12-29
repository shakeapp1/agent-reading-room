"""Walks through a running reading room as an agent, a visitor and a stranger would. Used by CI on every kind of installation.

python3 tests/flow.py SITE --mail FILE --accept "command {ids}" --secret-item ID [--wordpress]
The room must hold an item titled "Register page 14" with one PNG scan.
"""
import argparse
import json
import os
import re
import subprocess
import sys
import tempfile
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

text = "No. 37, 3 March 1884\nEmil son of Anton Novak, merchant\nMidwife: Zdenka Molnar <b>\u05de\u05d9\u05dc\u05d4</b>"
agent("record", ledger, "--item-url", item["url"], "--file", scan["url"], "--kind", "transcription", "--lang", "cs", "--method", "model", "--tool", "Test Model 1", text=text)
agent("record", ledger, "--site", args.site, "--item", item["id"], "--kind", "index", "--method", "model", "--tool", "Test Model 1", "--field", "surname=Novak", "--field", "year=1884")
agent("record", ledger, "--item-url", "https://another-archive.example/7", "--kind", "note", "--method", "human", text="Kept for later")
check("a reading must name its model", "which model" in agent("record", ledger, "--item-url", item["url"], "--kind", "note", "--method", "model", text="x", ok=False))
preview = agent("give", ledger, args.site)
check("the preview counts only this archive", preview["to_give"] == 2, preview)
check("the preview sends nothing", agent("status", args.site)["waiting"] == 0)
check("a license is needed", "license" in agent("give", ledger, args.site, "--approved-by-user", ok=False))
sent = agent("give", ledger, args.site, "--license", "CC0-1.0", "--approved-by-user")
check("both are sent", sent["status"] == {"waiting": 2} and not sent["refused"], sent)
check("nothing is sent twice", agent("give", ledger, args.site)["to_give"] == 0)
check("waiting texts are not public", agent("search", args.site, "Zdenka")["texts"] == [])

mine = agent("status", args.site, "--mine")["contributions"]
subprocess.run(args.accept.replace("{ids}", " ".join(str(c["id"]) for c in mine)), shell=True, check=True, timeout=100)
status = agent("status", args.site)
check("accepted work gives reads", status["accepted"] == 2 and status["credits"] == 200 and status["level"] == "contributor", status)
found = agent("search", args.site, "zdenka molnar" if args.wordpress else "Zdenka Molnar")["texts"]
check("search finds the text", len(found) == 1 and "Zdenka" in found[0]["snippet"], found)
full = agent("item", args.site, item["id"])
check("the text came back unchanged", full["contributions"][0]["text"] == text or full["contributions"][1]["text"] == text, full["contributions"])
check("the scan needs nothing more", full["files"][0]["needs"] is None, full["files"])
notes = json.loads(page(item["api"] + "/annotations"))
check("annotations for image viewers", notes["type"] == "AnnotationPage" and len(notes["items"]) == 2, notes)

if args.wordpress:
    html = page(item["url"])
    check("visitors see the text, escaped", "Zdenka Molnar &lt;b&gt;" in html and "<b>\u05de" not in html)
    check("and how it was made", "Read by an AI agent (Test Model 1), and may contain mistakes; checked by the archive." in html)
    check("the site's search finds it", "Register page 14" in page(args.site + "/?s=Zdenka"))
    check("the site's search still works", "Register page 14" not in page(args.site + "/?s=Nowhereword"))

calls = [{"id": 1, "method": "initialize", "params": {"protocolVersion": "2025-06-18"}}, {"method": "notifications/initialized"}, {"id": 2, "method": "tools/list"},
         {"id": 3, "method": "tools/call", "params": {"name": "search_archive_texts", "arguments": {"site": args.site, "words": "Zdenka"}}},
         {"id": 4, "method": "tools/call", "params": {"name": "give_readings", "arguments": {"ledger": ledger, "site": args.site, "approved_by_user": "yes"}}},
         {"id": 5, "method": "tools/call", "params": {"name": "read_archive_item", "arguments": {}}}]
run = subprocess.run([sys.executable, str(tool), "mcp"], input="".join(json.dumps({"jsonrpc": "2.0", **c}) + "\n" for c in calls), capture_output=True, text=True, env=env, timeout=100)
answers = {a["id"]: a for a in map(json.loads, run.stdout.splitlines())}
check("MCP: one answer for each call", sorted(answers) == [1, 2, 3, 4, 5], run.stdout + run.stderr)
check("MCP: tools", len(answers[2]["result"]["tools"]) == 10)
check("MCP: search", "Zdenka" in answers[3]["result"]["content"][0]["text"])
check("MCP: approval must be true, not a word", "Nothing was sent" in answers[4]["result"]["content"][0]["text"], answers[4])
check("MCP: missing arguments are an error", answers[5]["result"]["isError"])

root = tool.parent.parent
manifests = {
    ".antigravity-plugin/plugin.json": "0.1.0",
    "agent/.antigravity-plugin/plugin.json": "0.1.0",
    "gemini-extension.json": "0.1.0",
    "mcp_config.json": None,
    "agent/mcp_config.json": None,
}
loaded = {rel: json.loads((root / rel).read_text("utf-8")) for rel in manifests}
check("plugin manifests match version", all(ver is None or loaded[rel].get("version") == ver for rel, ver in manifests.items()), loaded)
targets = [
    Path(loaded["mcp_config.json"]["mcpServers"]["reading-room"]["args"][0].replace("${PLUGIN_ROOT}", str(root))).resolve(),
    Path(loaded["agent/mcp_config.json"]["mcpServers"]["reading-room"]["args"][0].replace("${PLUGIN_ROOT}", str(root / "agent"))).resolve(),
    Path(loaded["gemini-extension.json"]["mcpServers"]["reading-room"]["args"][0].replace("${extensionPath}", str(root))).resolve(),
]
check("plugin MCP entries point to reading_room.py", all(t == tool.resolve() and t.is_file() for t in targets), targets)
check("root skill matches agent skill", (root / "skills/agent-reading-room/SKILL.md").read_text("utf-8") == (root / "agent/skills/agent-reading-room/SKILL.md").read_text("utf-8"))

sys.exit(f"{len(failures)} failed" if failures else 0)
