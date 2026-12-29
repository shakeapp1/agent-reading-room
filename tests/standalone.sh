#!/bin/sh
# Runs the standalone room on PHP's own server, and walks through it. Needs php and python3.
set -eu
cd "$(dirname "$0")/.."
work=$(mktemp -d)
mkdir "$work/scans"
python3 - "$work" <<'PY'
import csv, struct, sys, zlib
work = sys.argv[1]
chunk = lambda t, d: struct.pack(">I", len(d)) + t + d + struct.pack(">I", zlib.crc32(t + d))
open(work + "/scans/14.png", "wb").write(b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", 400, 300, 8, 0, 0, 0, 0)) + chunk(b"IDAT", zlib.compress(b"".join(b"\0" + bytes((x * y) % 256 for x in range(400)) for y in range(300)))) + chunk(b"IEND", b""))
with open(work + "/catalog.csv", "w", newline="", encoding="utf-8") as f:
    out = csv.writer(f)
    out.writerow(["id", "title", "url", "file", "text", "layout"])
    out.writerow(["r/14", "Register page 14", "https://town.example/r/14", "14.png", "", ""])
    out.writerow(["out", "Path outside", "", "../secret.txt", "", "../secret.txt"])
    out.writerow(["news", "Newspaper page", "https://town.example/news", "news.png", "", "news.xml"])
    out.writerow(["letter", "Letter", "https://town.example/letter", "letter.png", "", ""])
open(work + "/secret.txt", "w").write("secret")
PY
cp "$work/scans/14.png" "$work/scans/news.png"
cp "$work/scans/14.png" "$work/scans/letter.png"
cp tests/layouts/alto.xml "$work/scans/news.xml"
api=http://127.0.0.1:8099/standalone/index.php
cat > "$work/config.php" <<PHP
<?php return ['name' => 'Town <Archive>', 'apiUrl' => '$api', 'catalog' => '$work/catalog.csv', 'files' => '$work/scans', 'database' => '$work/room.sqlite',
    'staffPasswordHash' => password_hash('staff-test', PASSWORD_DEFAULT), 'confirmEmail' => true, 'spotCheck' => 1000000, 'visitorPerMinute' => 100];
PHP
touch "$work/mail"
READING_ROOM_CONFIG="$work/config.php" php -d opcache.enable=0 -d sendmail_path="sh -c 'cat >> $work/mail'" -S 127.0.0.1:8099 -t . 2> "$work/server.log" &
server=$!
mkdir "$work/provider"
PROVIDER_DIR="$work/provider" php -S 127.0.0.1:8080 tests/provider.php 2> "$work/provider.log" &
provider=$!
trap 'kill $server $provider; grep -hiE "error|warning|notice|deprecated" "$work/server.log" "$work/provider.log" || true' EXIT
sleep 1

python3 tests/staff.py "$api" staff-test
python3 tests/flow.py "$api" --mail "$work/mail" --accept "python3 tests/staff.py $api staff-test {ids}" --secret-item none
outside=$(curl -s "$api/items/out" | python3 -c 'import json,sys; print(json.load(sys.stdin)["files"][0]["id"])')
test "$(curl -s -o /dev/null -w '%{http_code}' "$api/files/$outside")" = 404 && echo "ok      a path outside the scans folder is refused"
test "$(curl -s -o /dev/null -w '%{http_code}' "$api/files/$outside/lines")" = 404 && echo "ok      also for the lines"
curl -s "$api/staff" | grep -q 'Town &lt;Archive&gt;' && echo "ok      the archive's name is escaped"

# The short way: no registration, and a sign-in.
sed -e "s/'confirmEmail' => true/'signIn' => ['town' => ['name' => 'Town ID', 'issuer' => 'http:\/\/127.0.0.1:8080', 'client' => 'room', 'secret' => 'test-secret'], 'chatgpt' => ['issuer' => 'http:\/\/127.0.0.1:8080']], 'privacyUrl' => 'https:\/\/town.example\/privacy', 'cardsPerDay' => 50/" "$work/config.php" > "$work/config.new"
mv "$work/config.new" "$work/config.php"
python3 tests/giving.py "$api" https://town.example/r/14 "$work/provider"

# Agents check each other, and the staff's own agent decides.
python3 tests/together.py "$api" "$(python3 tests/staff.py "$api" staff-test key)"

# A database of the first version, which had no lines and no rules.
python3 - "$work/room.sqlite" <<'PY'
import sqlite3, sys
db = sqlite3.connect(sys.argv[1])
for index in ("file", "place", "stage"):
    db.execute(f"DROP INDEX arr_contributions_{index}")
for column in ("layout", "review_of", "changed", "place", "stage", "rules_at"):
    db.execute(f"ALTER TABLE arr_contributions DROP COLUMN {column}")
for table in ("rules", "helpers", "advice"):
    db.execute(f"DROP TABLE arr_{table}")
db.execute("PRAGMA user_version = 0")
db.commit()
PY
curl -s "$api/contributions" | grep -q '"contributions"' && echo "ok      an older database is brought up to date"

# The room refuses to run with a database that anyone could download.
printf "<?php return ['database' => '%s/x.sqlite', 'catalog' => '%s/catalog.csv'];" "$PWD" "$work" > "$work/config.php"
curl -s "$api" | grep -q 'inside the public web folder' && echo "ok      a public database folder is refused"
test ! -e x.sqlite
