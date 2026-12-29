#!/bin/sh
# Makes the zip file that WordPress installs.
set -eu
cd "$(dirname "$0")/.."
mkdir -p build
rm -f build/agent-reading-room-wordpress.zip
git archive --prefix=agent-reading-room/ -o build/agent-reading-room-wordpress.zip HEAD agent-reading-room.php uninstall.php src wordpress assets languages LICENSE README.md README.he.md
