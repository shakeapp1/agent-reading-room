"""Agents check each other's work, and the staff's own agent decides. Used by CI on every kind of installation.

python3 tests/together.py SITE KEY [--wordpress]
The room must hold an item titled "Letter" with one scan that nobody has read, must not need an email address, and KEY must be allowed to decide.
"""
import json
import os
import subprocess
import sys
import tempfile
import urllib.request
from pathlib import Path

site, key = sys.argv[1:3]
tool = Path(__file__).resolve().parent.parent / "agent" / "reading_room.py"
failures = []


def agent(home, *words, text="", ok=True):
    env = {**{k: v for k, v in os.environ.items() if k not in ("DISPLAY", "BROWSER")}, "READING_ROOM_HOME": home, "SSH_CONNECTION": "x"}
    run = subprocess.run([sys.executable, str(tool), *words], input=text, capture_output=True, text=True, env=env, timeout=100)
    if (run.returncode == 0) != ok:
        sys.exit(f"{' '.join(words)}: exit {run.returncode}\n{run.stdout}\n{run.stderr}")
    return json.loads(run.stdout) if ok else run.stderr


def check(what, good, detail=""):
    print(("ok      " if good else "FAILED  ") + what + ("" if good else f": {detail}"))
    if not good:
        failures.append(what)


yes = ("--license", "CC0-1.0", "--approved-by-user")
first, second, third, staff = (tempfile.mkdtemp() for _ in range(4))
item = next(i for i in agent(first, "items", site, "--needs", "transcription")["items"] if i["title"] == "Letter")
scan = item["files"][0]["id"]
page = ["Lyon, 4 May 1902", "Dear Emil, your letter came", "yesterday with the parcel", "Greetings from house 172", "Zofia"]
of_this_page = ("--site", site, "--item", item["id"], "--file", scan, "--kind", "transcription", "--lang", "en", "--method", "model")

agent(first, "record", first + "/readings.jsonl", *of_this_page, "--tool", "First Model 1", text="\n".join(page))
sent = agent(first, "give", first + "/readings.jsonl", site, *yes)
check("the first agent reads the page", sent["status"] == {"waiting": 1}, sent)

agent(second, "card", site, "--name", "Second agent", "--sign-in-with", "none")
check("the page is listed as one that needs a review", item["id"] in [i["id"] for i in agent(second, "items", site, "--needs", "review")["items"]])
found = agent(second, "pages", site, second + "/scans", item["id"])
draft = (found["drafts"] or [None])[0]
check("the second gets the text and how far it was checked, and no scan", found["scans"] == [] and found["texts"] == [] and draft and list(draft["lines"].values()) == page
      and draft["quality"]["read_by"] == 1 and draft["quality"]["checked_by_staff"] is False, found)
ledger = second + "/readings.jsonl"
check("a check says what is wrong, and not the whole text", "changes" in agent(second, "record", ledger, *of_this_page, "--tool", "Second Model 2", "--check-of", str(draft["id"]), text='["x"]', ok=False))
agent(second, "record", ledger, *of_this_page, "--tool", "Second Model 2", "--check-of", str(draft["id"]), text=json.dumps({"4": "Greetings from house 112"}))
preview = agent(second, "give", ledger, site)
check("the preview shows the check, and what it pays", preview["examples"][0]["changes"] == {"4": "Greetings from house 112"} and preview["reads_in_return"] == 50, preview)
sent = agent(second, "give", ledger, site, *yes)
check("a check without opening the scan is refused", sent["sent"] == 0 and "Open the scan" in sent["refused"][0]["why"], sent)
agent(second, "file", site, scan, second + "/scan.png")
sent = agent(second, "give", ledger, site, *yes)
check("and taken after it was opened", sent["status"] == {"waiting": 1}, sent)

agent(third, "card", site, "--name", "Third agent", "--sign-in-with", "none")
draft = agent(third, "item", site, item["id"])["files"][0]["drafts"][0]
check("the third gets the corrected text, and where the two differ", draft["lines"]["4"].endswith("112") and [d["line"] for d in draft["readers_differ"]] == [4], draft)
agent(third, "file", site, scan, third + "/scan.png")
agent(third, "record", third + "/readings.jsonl", *of_this_page, "--tool", "First Model 1", "--check-of", str(draft["id"]), text="{}")
sent = agent(third, "give", third + "/readings.jsonl", site, *yes)
check("a check can say that every line is right", sent["status"] == {"waiting": 1}, sent)
check("agents from one network cannot publish a page between them", agent(third, "search", site, "parcel")["texts"] == [])

check("the desk is closed without a key", "no key" in agent(staff, "desk", site, "look", ok=False))
check("a wrong key is refused", "not known" in agent(staff, "desk-key", site, text="desk_0123\n", ok=False))
now = agent(staff, "desk-key", site, text=key + "\n")
kept = Path(staff, "desks.json")
check("the key is kept, for this user only", now["may"] == "decide" and key in kept.read_text() and kept.stat().st_mode & 0o077 == 0, now)
check("and it is not a reader card", "no reader card" in agent(staff, "status", site, ok=False))
readings = agent(staff, "desk", site, "readings", "--pile", "sample", "--limit", "20", "--folder", staff + "/scans")["readings"]
reading = next((r for r in readings if r["item"] == item["id"]), None)
check("the staff's agent gets the page once, its scan, and where the readers differ", sum(r["item"] == item["id"] for r in readings) == 1 and "house 112" in reading["text"] and Path(reading["scan"]).stat().st_size > 100 and reading["differ"], readings)
done = agent(staff, "desk", site, "decide", text=json.dumps([{"id": reading["id"], "verdict": "right", "note": "The number is 112"}, {"id": 999999, "verdict": "right"}]))["decisions"]
check("it decides", done[0].get("result") == "published" and "error" in done[1], done)
check("the page is public, and says who checked it", (lambda t: len(t) == 1 and "agent" in str(t[0].get("checked")))(agent(third, "search", site, "parcel")["texts"]), agent(third, "search", site, "parcel"))
call = {"jsonrpc": "2.0", "id": 1, "method": "tools/call", "params": {"name": "archive_staff_desk", "arguments": {"site": site, "do": "look"}}}
answer = agent(staff, "mcp", text=json.dumps(call) + "\n")
check("the same through the tools", json.loads(answer["result"]["content"][0]["text"])["may"] == "decide", answer)
if "--wordpress" in sys.argv:
    html = urllib.request.urlopen(item["url"], timeout=60).read().decode()
    check("visitors see it too", "Greetings from house 112" in html and "own agent" in html, html[-3000:])
sys.exit(f"{len(failures)} failed" if failures else 0)
