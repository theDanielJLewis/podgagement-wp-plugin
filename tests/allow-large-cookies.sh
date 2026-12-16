#!/bin/sh
# Development only, run in the WordPress container by .wp-env.json. Browsers
# send a site's cookies to every port on localhost, so being logged in to a
# local copy of the app can push requests here past Apache's 8 KB limit.
set -e
echo 'LimitRequestFieldSize 65536' > /etc/apache2/conf-enabled/large-cookies.conf
apache2ctl -t
apache2ctl graceful
