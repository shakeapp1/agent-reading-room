"""Accepts contributions through the standalone staff page. python3 tests/staff.py ROOM_URL PASSWORD ID...

Without an ID, it checks what the page refuses. That uses two of the five tries to sign in that one address has in a minute.
"""
import http.cookiejar
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

room, password, *ids = sys.argv[1:]
browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def load(data=None):
    try:
        with browser.open(room + "/staff", urllib.parse.urlencode(data).encode() if data else None, timeout=60) as res:
            return res.status, res.read().decode()
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode()


token = re.search(r'name="token" value="(\w+)"', load()[1]).group(1)
if not ids:
    assert load({"token": token, "password": "wrong"})[0] == 403, "a wrong password was accepted"
    assert load({"token": "0", "password": password})[0] == 403, "a forged form was accepted"
    assert load({"token": token, "do": "accept", "id": "1"})[0] == 403, "a stranger could accept"
    sys.exit(print("ok      the staff page refuses strangers"))
status, html = load({"token": token, "password": password})
assert status == 200 and all(f'name="id" value="{i}"' in html for i in ids), "the contributions are not in the queue"
assert "<b>" not in html, "text from an agent became markup"
for i in ids:
    status, html = load({"token": token, "do": "accept", "id": i})
    assert "Accepted. It is now public." in html, html[-800:]
