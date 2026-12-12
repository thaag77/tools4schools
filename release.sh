#!/bin/zsh
# Baut tools4schools.zip und veröffentlicht es als GitHub-Release.
# Die Version wird aus tools4schools/tools4schools.php gelesen – vorher dort hochzählen!
set -e
cd "$(dirname "$0")"
V=$(sed -n "s/.*define( 'T4S_PLUGIN_VERSION', '\(.*\)' );.*/\1/p" tools4schools/tools4schools.php)
H=$(sed -n 's/^ \* Version: *//p' tools4schools/tools4schools.php)
[ "$V" = "$H" ] || { echo "Versionen in tools.php passen nicht zusammen: $V / $H"; exit 1; }
php -l tools4schools/tools4schools.php >/dev/null
rm -f tools4schools.zip && zip -rq tools4schools.zip tools4schools -x '*.DS_Store'
git add -A && git commit -qm "Version $V" || true
git push -q origin main
gh release create "v$V" tools4schools.zip --title "Version $V" --notes "${1:-Version $V}"
echo "Veröffentlicht: Version $V"
