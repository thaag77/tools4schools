#!/bin/zsh
# Baut tools.zip und veröffentlicht es als GitHub-Release.
# Die Version wird aus tools/tools.php gelesen – vorher dort hochzählen!
set -e
cd "$(dirname "$0")"
V=$(sed -n "s/.*define( 'TOOLS_PLUGIN_VERSION', '\(.*\)' );.*/\1/p" tools/tools.php)
H=$(sed -n 's/^ \* Version: *//p' tools/tools.php)
[ "$V" = "$H" ] || { echo "Versionen in tools.php passen nicht zusammen: $V / $H"; exit 1; }
php -l tools/tools.php >/dev/null
rm -f tools.zip && zip -rq tools.zip tools -x '*.DS_Store'
git add -A && git commit -qm "Version $V" || true
git push -q origin main
gh release create "v$V" tools.zip --title "Version $V" --notes "${1:-Version $V}"
echo "Veröffentlicht: Version $V"
