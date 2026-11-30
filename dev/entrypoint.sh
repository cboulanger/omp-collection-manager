#!/bin/bash
#
# Container entrypoint: keeps config.inc.php in sync with the runtime base URL,
# starts MariaDB and installs/enables the plugin on first start.
set -euo pipefail

cd /var/www/html

OMP_HOST="${OMP_BASE_URL#*://}"
OMP_HOST="${OMP_HOST%%/*}"
OMP_HOST="${OMP_HOST%%:*}"

sed -i \
	-e "s|^base_url = .*|base_url = \"${OMP_BASE_URL}\"|" \
	-e "s|^allowed_hosts = .*|allowed_hosts = '[\"${OMP_HOST}\"]'|" \
	config.inc.php

service mariadb start
until mysqladmin ping --silent; do
	sleep 1
done

PLUGIN_DIR=plugins/generic/ompCollectionManager
MARKER=/var/www/.ompCollectionManager-installed

if [ ! -f "$PLUGIN_DIR/version.xml" ]; then
	echo "WARNING: $PLUGIN_DIR/version.xml not found." >&2
	echo "WARNING: Mount the plugin into $PLUGIN_DIR to install it." >&2
elif [ ! -f "$MARKER" ]; then
	echo "Installing the OMP Collection Manager plugin..."
	runuser -u www-data -- php lib/pkp/tools/installPluginVersion.php \
		"$PLUGIN_DIR/version.xml"

	# Use the mounted (current) setup script rather than the copy from the image build.
	cp "$PLUGIN_DIR/dev/devSetup.php" tools/devSetup.php

	runuser -u www-data -- php tools/devSetup.php enable-plugin
	runuser -u www-data -- php tools/devSetup.php users
	touch "$MARKER"
fi

echo "OMP is available at ${OMP_BASE_URL}/index.php/${OMP_PRESS_PATH}"

exec apache2-foreground
