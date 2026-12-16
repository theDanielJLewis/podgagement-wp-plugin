#!/usr/bin/env bash
# Runs every Plugin Check test on dist/podgagement.zip, as WordPress.org will get
# it. `npm run check:zip` builds the zip first, then runs this inside wp-env.
set -euo pipefail
plugins=/var/www/html/wp-content/plugins
copy=$plugins/podgagement-zip
# Never removes a folder this script didn't make.
mkdir "$copy"
trap 'rm -rf "${copy:?}"' EXIT
unzip -q "$plugins/podgagement/dist/podgagement.zip" -d "$copy"
mv "$copy"/podgagement/* "$copy"/
rmdir "$copy/podgagement"
wp plugin check podgagement-zip --slug=podgagement --include-experimental --include-low-severity-errors --include-low-severity-warnings
