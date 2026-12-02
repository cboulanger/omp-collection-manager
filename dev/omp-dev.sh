#!/bin/bash
#
# Manage the local OMP development container.
#
#   dev/omp-dev.sh build    build the image
#   dev/omp-dev.sh up       start the container (builds if needed)
#   dev/omp-dev.sh down     remove the container
#   dev/omp-dev.sh reset    recreate the container from scratch
#   dev/omp-dev.sh logs     follow the container log
#   dev/omp-dev.sh shell    open a shell in the container
#   dev/omp-dev.sh fixtures [--reset]
#                           load demo proposals and chapters in every lifecycle stage
#
# Environment:
#   OMP_PORT   host port for the web server (default 8080)
#   PODMAN     container engine (default podman; docker works too)
set -euo pipefail

DEV_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_DIR="$(dirname "$DEV_DIR")"
IMAGE=localhost/omp-collectionmanager:3.6
CONTAINER=omp-collectionmanager
PORT="${OMP_PORT:-8080}"
PODMAN="${PODMAN:-podman}"

build() {
	"$PODMAN" build -t "$IMAGE" -f "$DEV_DIR/Containerfile" "$DEV_DIR"
}

up() {
	if ! "$PODMAN" image exists "$IMAGE" >/dev/null 2>&1 \
		&& ! "$PODMAN" image inspect "$IMAGE" >/dev/null 2>&1; then
		build
	fi

	if "$PODMAN" container inspect "$CONTAINER" >/dev/null 2>&1; then
		"$PODMAN" start "$CONTAINER" >/dev/null
	else
		"$PODMAN" run -d \
			--name "$CONTAINER" \
			-p "127.0.0.1:${PORT}:80" \
			-e OMP_BASE_URL="http://localhost:${PORT}" \
			-v "$PLUGIN_DIR:/var/www/html/plugins/generic/ompCollectionManager:ro" \
			"$IMAGE" >/dev/null
	fi

	echo "Waiting for OMP..."
	for _ in $(seq 1 60); do
		if curl -sfL -o /dev/null "http://localhost:${PORT}/index.php/test"; then
			cat <<EOF
OMP is ready: http://localhost:${PORT}/index.php/test

  Admin (site admin, press manager):  admin / ompadmin
  Author:                             author / ompauthor
  Editor (series editor):             editor / ompeditor
  Reviewer:                           reviewer / ompreviewer
  Chapter author:                     chapterauthor / ompchapter

Plugin source mounted from $PLUGIN_DIR (edits are live).
EOF
			return 0
		fi
		sleep 2
	done

	echo "OMP did not start in time; check '$0 logs'." >&2
	exit 1
}

down() {
	"$PODMAN" rm -f "$CONTAINER" >/dev/null 2>&1 || true
}

case "${1:-}" in
	build)
		build
		;;
	up)
		up
		;;
	down)
		down
		;;
	reset)
		down
		up
		;;
	logs)
		"$PODMAN" logs -f "$CONTAINER"
		;;
	shell)
		"$PODMAN" exec -it -w /var/www/html "$CONTAINER" bash
		;;
	fixtures)
		shift
		# Refresh the setup script from the mounted plugin, then load the fixture
		# as www-data so uploaded files stay readable by the web server.
		"$PODMAN" exec -w /var/www/html "$CONTAINER" bash -c \
			'cp plugins/generic/ompCollectionManager/dev/devSetup.php tools/devSetup.php && runuser -u www-data -- php tools/devSetup.php fixtures "$@"' \
			fixtures "$@"
		;;
	*)
		sed -n '2,16p' "$0"
		exit 1
		;;
esac
