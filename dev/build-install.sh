#!/bin/bash
#
# Runs once at image build time: creates the database, installs OMP and the
# test press.
set -euo pipefail

cd /var/www/html

service mariadb start
until mysqladmin ping --silent; do
	sleep 1
done

mysql <<SQL
CREATE DATABASE ${OMP_DB_NAME} DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '${OMP_DB_USER}'@'localhost' IDENTIFIED BY '${OMP_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON ${OMP_DB_NAME}.* TO '${OMP_DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL

runuser -u www-data -- php tools/devSetup.php install

if ! grep -q '^installed = On' config.inc.php; then
	echo "OMP installation failed" >&2
	exit 1
fi

# Dev-only settings: write mail to the log instead of trying to send it,
# surface errors, and pin the API key so it survives rebuilds. The mail
# sender settings mirror production: From is the press's address, the
# writer goes to Reply-To.
sed -i \
	-e 's/^default = sendmail/default = log/' \
	-e 's/^show_stacktrace = Off/show_stacktrace = On/' \
	-e 's/^api_key_secret = ""/api_key_secret = "omp-dev-api-key-secret"/' \
	-e 's/^; default_envelope_sender = .*/default_envelope_sender = omp@localhost/' \
	-e 's/^; force_default_envelope_sender = Off/force_default_envelope_sender = On/' \
	-e 's/^; force_dmarc_compliant_from = Off/force_dmarc_compliant_from = On/' \
	config.inc.php

runuser -u www-data -- php tools/devSetup.php press

service mariadb stop
