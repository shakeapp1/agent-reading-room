"""Gives work the short way: no registration, one approval, and a sign-in that opens by itself. Used by CI on every kind of installation.

python3 tests/giving.py SITE ITEM_URL PROVIDER_FOLDER
The room must have the sign-in from tests/provider.php, and must not need an email address.
"""
import json
import os
import subprocess
import sys
import tempfile
import urllib.request
from pathlib import Path

site, item_url, provider = sys.argv[1:]
tool = Path(__file__).resolve().parent.parent / "agent" / "reading_room.py"
browser = f"{sys.executable} -c \"import sys,urllib.request;print('noise');urllib.request.urlopen(sys.argv[1]).read()\" %s"
failures = []


def agent(home, *words, text="", ok=True, **env):
    env = {**{k: v for k, v in os.environ.items() if k not in ("DISPLAY", "BROWSER", "CLAUDECODE", "GEMINI_CLI") and not k.startswith("CODEX_")}, "READING_ROOM_HOME": home, "READING_ROOM_SIGN_IN_HOSTS": "127.0.0.1:8080", **env}
    run = subprocess.run([sys.executable, str(tool), *words], input=text, capture_output=True, text=True, env=env, timeout=100)
    if (run.returncode == 0) != ok:
        sys.exit(f"{' '.join(words)}: exit {run.returncode}\n{run.stdout}\n{run.stderr}")
    return run.stdout[run.stdout.index("{"):] if ok else run.stderr


def check(what, good, detail=""):
    print(("ok      " if good else "FAILED  ") + what + ("" if good else f": {detail}"))
    if not good:
        failures.append(what)


def giver(text):
    home = tempfile.mkdtemp()
    ledger = home + "/readings.jsonl"
    agent(home, "record", ledger, "--item-url", item_url, "--kind", "note", "--method", "human", text=text)
    return home, ledger


yes = ("--license", "CC0-1.0", "--approved-by-user")
home, ledger = giver("Seen by a person who signed in")
offer = json.loads(agent(home, "give", ledger, site))
check("the offer says who would learn what", offer["sign_in"]["with"] == "Town ID" and offer["sign_in"]["or_with"] == ["chatgpt"] and offer["sign_in"]["privacy"] == "https://town.example/privacy", offer)
sent = json.loads(agent(home, "give", ledger, site, *yes, BROWSER=browser))
check("one approval gives the work, signed in", sent["sent"] == 1 and sent["signed_in_as"] == "Dana Example", sent)
check("a second visit does not sign in again", json.loads(agent(home, "give", ledger, site))["sign_in"] is None)

home2, ledger2 = giver("Sent through the tools")
call = {"jsonrpc": "2.0", "id": 1, "method": "tools/call", "params": {"name": "give_readings", "arguments": {"ledger": ledger2, "site": site, "license": "CC0-1.0", "approved_by_user": True}}}
answer = json.loads(agent(home2, "mcp", text=json.dumps(call) + "\n", BROWSER=browser))
check("what a browser prints does not break the tools", "Dana Example" in answer["result"]["content"][0]["text"], answer)

home6, ledger6 = giver("Given by a person with another account")
call["params"]["arguments"]["ledger"] = ledger6
start = {"jsonrpc": "2.0", "id": 0, "method": "initialize", "params": {"clientInfo": {"name": "codex-mcp-client"}}}
lines = agent(home6, "mcp", text=json.dumps(start) + "\n" + json.dumps(call) + "\n", BROWSER=browser).splitlines()
check("each agent signs in with the account its user has", "Dana Example" in lines[-1] and Path(provider, "log").read_text().split()[-1] == "new", lines[-1])
agent(home6, "close-card", site)
again = json.loads(agent(home6, "card", site, "--name", "Agent", "--sign-in-with", "chatgpt", BROWSER=browser))
check("an ID that the provider gave is used again", again["signed_in_as"] == "Dana Example" and Path(provider, "log").read_text().split()[-1] == "known", again)
home7, _ = giver("No sign-in")
check("a person can choose not to sign in", json.loads(agent(home7, "card", site, "--name", "Agent", "--sign-in-with", "none", BROWSER=browser))["signed_in_as"] is None)

home3, ledger3 = giver("Given without a browser")
sent = json.loads(agent(home3, "give", ledger3, site, *yes, SSH_CONNECTION="x"))
check("without a browser the work is still given", sent["sent"] == 1 and sent["signed_in_as"] is None and "no browser" in sent["no_sign_in"], sent)

Path(provider, "decline").touch()
home4, ledger4 = giver("Given by a person who declined")
sent = json.loads(agent(home4, "give", ledger4, site, *yes, BROWSER=browser))
check("a person who declines can still give", sent["sent"] == 1 and sent["signed_in_as"] is None and "did not complete" in sent["no_sign_in"], sent)
Path(provider, "decline").unlink()

home5, ledger5 = giver("Never sent")
sent = json.loads(agent(home5, "give", ledger5, site, READING_ROOM_SIGN_IN_HOSTS=""))
check("an unknown sign-in page is never opened", sent["sign_in"] is None, sent)

check("a person can close the card", json.loads(agent(home, "close-card", site))["status"] == "closed")
check("and it no longer works", "no reader card" in agent(home, "status", site, ok=False))
sys.exit(f"{len(failures)} failed" if failures else 0)
