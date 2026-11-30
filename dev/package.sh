#!/bin/bash
#
# Build a release package for the PKP Plugin Gallery.
#
#   dev/package.sh [--ref <git ref>] [--out <dir>] [--tag <tag>]
#
# The package is a git archive of the given ref (default: HEAD) without the
# files marked export-ignore, containing a single folder ompCollectionManager/.
# The version is read from version.xml; --tag, if given, must match it.
#
# Outputs, in dist/ by default:
#   ompCollectionManager-v<version>.tar.gz
#   ompCollectionManager-v<version>.tar.gz.md5
#   gallery-release.xml   (release entry for pkp/plugin-gallery)
#   gallery-plugin.xml    (full plugin entry; only needed on first submission)
#
# Environment: RELEASE_DESCRIPTION, GITHUB_REPOSITORY
set -euo pipefail

PRODUCT=ompCollectionManager
REPO="${GITHUB_REPOSITORY:-cboulanger/omp-collection-manager}"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REF=HEAD
OUT="$ROOT/dist"
TAG=""

while [ $# -gt 0 ]; do
	case "$1" in
		--ref)
			REF="$2"
			shift 2
			;;
		--out)
			OUT="$2"
			shift 2
			;;
		--tag)
			TAG="$2"
			shift 2
			;;
		-h | --help)
			sed -n '2,19p' "$0" | sed 's/^# \{0,1\}//'
			exit 0
			;;
		*)
			echo "Unknown argument: $1" >&2
			exit 2
			;;
	esac
done

cd "$ROOT"

VERSION_XML="$(git show "$REF:version.xml")"
RELEASE="$(echo "$VERSION_XML" | sed -n 's:.*<release>\(.*\)</release>.*:\1:p')"
DATE="$(echo "$VERSION_XML" | sed -n 's:.*<date>\(.*\)</date>.*:\1:p')"

if ! echo "$RELEASE" | grep -qE '^([0-9]+)\.([0-9]+)\.([0-9]+)\.([0-9]+)$'; then
	echo "Invalid <release> in version.xml: '$RELEASE'" >&2
	exit 1
fi

MAJOR="${RELEASE%%.*}"
REST="${RELEASE#*.}"
MINOR="${REST%%.*}"
REST="${REST#*.}"
PATCH="${REST%%.*}"
BUILD="${REST#*.}"

VERSION_TAG="v${MAJOR}.${MINOR}.${PATCH}"
if [ "$BUILD" != "0" ]; then
	VERSION_TAG="${VERSION_TAG}-${BUILD}"
fi

if [ -n "$TAG" ] && [ "$TAG" != "$VERSION_TAG" ]; then
	echo "Tag '$TAG' does not match version.xml ('$VERSION_TAG')" >&2
	exit 1
fi

if ! echo "$DATE" | grep -qE '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'; then
	echo "Invalid <date> in version.xml: '$DATE'" >&2
	exit 1
fi

mkdir -p "$OUT"
FILE="$PRODUCT-$VERSION_TAG.tar.gz"

git archive --format=tar.gz --prefix="$PRODUCT/" -o "$OUT/$FILE" "$REF"

LIST="$(tar tzf "$OUT/$FILE")"

if echo "$LIST" | grep -qv "^$PRODUCT/"; then
	echo "Package contains files outside $PRODUCT/" >&2
	exit 1
fi

for required in \
	version.xml \
	LICENSE \
	OmpCollectionManagerPlugin.php \
	locale/en/locale.po; do
	if ! echo "$LIST" | grep -qx "$PRODUCT/$required"; then
		echo "Missing required file in package: $required" >&2
		exit 1
	fi
done

for excluded in dev/ tests/ docs/ .github/ .gitattributes .gitignore; do
	if echo "$LIST" | grep -q "^$PRODUCT/$excluded"; then
		echo "Dev file in package: $excluded" >&2
		exit 1
	fi
done

if echo "$LIST" | grep -qE 'node_modules|package-lock\.json|package\.json|\.DS_Store'; then
	echo "Dev artifact in package" >&2
	exit 1
fi

if command -v md5sum >/dev/null 2>&1; then
	MD5="$(md5sum "$OUT/$FILE" | cut -d' ' -f1)"
else
	MD5="$(md5 -q "$OUT/$FILE")"
fi
echo "$MD5  $FILE" > "$OUT/$FILE.md5"

export PACKAGE_URL="https://github.com/$REPO/releases/download/$VERSION_TAG/$FILE"
export RELEASE DATE MD5 OUT ROOT
export RELEASE_DESCRIPTION="${RELEASE_DESCRIPTION:-OMP Collection Manager $VERSION_TAG for OMP 3.6.}"

python3 <<'PY'
import os
import pathlib

release = os.environ['RELEASE']
date = os.environ['DATE']
md5 = os.environ['MD5']
url = os.environ['PACKAGE_URL']
out = pathlib.Path(os.environ['OUT'])
root = pathlib.Path(os.environ['ROOT'])
description = os.environ['RELEASE_DESCRIPTION']

release_xml = f'''<release date="{date}" version="{release}" md5="{md5}">
	<package>{url}</package>
	<compatibility application="omp"><version>~3.6.0.0</version></compatibility>
	<description locale="en">{description}</description>
	<description locale="en_US">{description}</description>
</release>
'''

template = (root / 'dev' / 'gallery' / 'plugin.xml').read_text()
body = (root / 'dev' / 'gallery' / 'description.html').read_text().strip()

plugin_xml = template.replace('@DESCRIPTION@', body).replace('@RELEASES@', release_xml)

(out / 'gallery-release.xml').write_text(release_xml)
(out / 'gallery-plugin.xml').write_text(plugin_xml)
PY

echo "Built $OUT/$FILE"
echo "  md5: $MD5"
echo "  files: $(wc -l < <(echo "$LIST") | tr -d ' ')"
