#!/usr/bin/env bash
# Pravi lokalnu WordPress instalaciju za razvoj i testove plugina.
# Upotreba: wordpress/dev/setup.sh <folder-za-WordPress>
# WordPress jezgro se uzima iz wordpress/vendor (composer install u folderu wordpress).
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
target="${1:?Navedite folder za WordPress}"
core="$here/../vendor/johnpbloch/wordpress-core"
[ -f "$core/wp-load.php" ] || { echo "Nema WordPress jezgra: pokrenite composer install u folderu wordpress."; exit 1; }
mkdir -p "$target"
cp -R "$core/." "$target/"
mkdir -p "$target/wp-content/plugins" "$target/wp-content/mu-plugins" "$target/wp-content/uploads"
cp "$here/wp-config.php" "$target/wp-config.php"
cp "$here/mail-capture.php" "$target/wp-content/mu-plugins/crm-mail-capture.php"
ln -sfn "$here/../crm-platforma" "$target/wp-content/plugins/crm-platforma"
echo "WordPress je pripremljen u $target"
