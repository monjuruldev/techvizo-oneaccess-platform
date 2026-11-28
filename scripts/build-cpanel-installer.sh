#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLATFORM_DIR="$ROOT_DIR/platform"
DIST_DIR="$ROOT_DIR/dist"

bash "$ROOT_DIR/scripts/build-connectors.sh"
(cd "$PLATFORM_DIR" && npm run build)
bash "$ROOT_DIR/scripts/build-cpanel-archives.sh"
