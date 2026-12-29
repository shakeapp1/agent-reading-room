#!/bin/sh
# Installs the plugin in a new WordPress on MySQL, and walks through it. Needs php, wp-cli, python3 and an empty database.
# tests/wordpress.sh FOLDER WORDPRESS_VERSION
set -eu
repo=$(cd "$(dirname "$0")/.." && pwd)
site=http://127.0.0.1:8097
mkdir -p "$1"
cd "$1"
export WP_CLI_PHP_ARGS='-d memory_limit=512M'
wp core download --version="$2" --quiet
wp config create --dbname=wordpress --dbuser=root --dbpass=root --dbhost=127.0.0.1 --quiet
wp config set WP_DEBUG true --raw --quiet
wp config set WP_DEBUG_DISPLAY false --raw --quiet
wp config set WP_DEBUG_LOG "$1/debug.log" --quiet
wp core install --url=$site --title='Town Archive' --admin_user=staff --admin_password="$(head -c 18 /dev/urandom | base64)" --admin_email=staff@example.org --skip-email --quiet
wp rewrite structure '/%postname%/' --quiet
mkdir -p wp-content/mu-plugins
cat > wp-content/mu-plugins/mail.php <<PHP
<?php add_filter('pre_wp_mail', function (\$n, \$m) { file_put_contents('$1/mail', \$m['message'], FILE_APPEND); return true; }, 10, 2);
PHP
touch "$1/mail"
unzip -q "$repo/build/agent-reading-room-wordpress.zip" -d wp-content/plugins
wp plugin activate agent-reading-room

php -S 127.0.0.1:8097 -t . "$repo/tests/router.php" 2> "$1/server.log" &
server=$!
mkdir -p "$1/provider"
PROVIDER_DIR="$1/provider" php -S 127.0.0.1:8080 "$repo/tests/provider.php" 2> "$1/provider.log" &
provider=$!
trap 'kill $server $provider; cat "$1/debug.log" 2>/dev/null || true' EXIT
sleep 1
test "$(curl -s -o /dev/null -w '%{http_code}' $site/wp-json/agent-reading-room/v1/items)" = 404 && echo "ok      the room is closed until the archive opens it"

wp eval 'update_option("agent_reading_room", ["open" => true, "types" => ["post"], "show" => true, "confirmEmail" => true, "spotCheck" => 1000000, "visitorPerMinute" => 100]);'
php -r '$i = imagecreatetruecolor(3000, 2000); imagefilledellipse($i, 900, 900, 700, 500, 0x997755); imagepng($i, $argv[1]);' "$1/14.png"
open=$(wp post create --post_title='Register page 14' --post_status=publish --porcelain)
wp media import "$1/14.png" --post_id="$open" --quiet
secret=$(wp post create --post_title='Draft' --post_status=draft --porcelain)
wp media import "$1/14.png" --post_id="$secret" --quiet

news=$(wp post create --post_title='Newspaper page' --post_status=publish --porcelain)
cp "$1/14.png" "$1/news.png"
scan=$(wp media import "$1/news.png" --post_id="$news" --porcelain)
cp "$repo/tests/layouts/alto.xml" "$(wp eval "echo preg_replace('/\.png\$/', '.xml', wp_get_original_image_path($scan));")"

letter=$(wp post create --post_title='Letter' --post_status=publish --porcelain)
wp media import "$1/14.png" --post_id="$letter" --quiet

# Tables of the first version, which had no lines and no rules. The files are new, and nobody activated the plugin again.
wp db query 'ALTER TABLE wp_arr_contributions DROP COLUMN layout, DROP COLUMN review_of, DROP COLUMN changed, DROP COLUMN place, DROP COLUMN stage, DROP COLUMN rules_at, DROP INDEX wp_arr_contributions_file, DROP INDEX wp_arr_contributions_place, DROP INDEX wp_arr_contributions_stage; DROP TABLE wp_arr_rules, wp_arr_helpers, wp_arr_advice'
wp option update agent_reading_room_tables 1 --quiet

cd "$repo"
python3 tests/flow.py $site --mail "$1/mail" --secret-item "$secret" --wordpress --accept "wp --path=$1 --user=staff eval 'foreach (explode(\" \", \"{ids}\") as \$id) { ReadingRoom\\Plugin::room()->accept((int) \$id, \"staff\") || exit(1); }'"
hidden=$(wp --path="$1" post list --post_type=attachment --post_parent="$secret" --format=ids)
test "$(curl -s -o /dev/null -w '%{http_code}' "$site/wp-json/agent-reading-room/v1/files/$secret-$hidden")" = 404 && echo "ok      the scan of a draft is refused"
curl -s $site/robots.txt | grep -q 'Allow: /wp-json/agent-reading-room/v1' && echo "ok      robots.txt points to the room"

# The short way: no registration, and a sign-in.
wp --path="$1" eval 'update_option("agent_reading_room", ["confirmEmail" => false, "signIn" => ["other" => ["name" => "Town ID", "issuer" => "http://127.0.0.1:8080", "client" => "room", "secret" => "test-secret"], "chatgpt" => ["issuer" => "http://127.0.0.1:8080"]], "privacyUrl" => "https://town.example/privacy", "cardsPerDay" => 50] + get_option("agent_reading_room"));'
python3 tests/giving.py $site "$(wp --path="$1" post url "$open")" "$1/provider"

# Agents check each other, and the staff's own agent decides.
python3 tests/together.py $site "$(wp --path="$1" --user=staff eval 'echo ReadingRoom\Plugin::room()->newHelper("Test agent", true, "staff");')" --wordpress

cd "$1"
tables() { wp db query "SHOW TABLES LIKE 'wp_arr_%'" --skip-column-names | wc -l | tr -d ' '; }
cp -R wp-content/plugins/agent-reading-room "$1/again"
wp plugin uninstall agent-reading-room --deactivate --quiet
test "$(tables)" = 7 && echo "ok      deleting the plugin keeps the texts"
cp -R "$1/again" wp-content/plugins/agent-reading-room
wp plugin activate agent-reading-room --quiet
wp eval 'update_option("agent_reading_room", ["erase" => true] + get_option("agent_reading_room"));'
wp plugin uninstall agent-reading-room --deactivate --quiet
test "$(tables)" = 0 && echo "ok      and erases them when the archive asked for that"
! grep -i 'agent-reading-room' "$1/debug.log" 2>/dev/null
