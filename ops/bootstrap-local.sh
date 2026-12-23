#!/bin/sh
set -eu
if [ -d /Applications/Docker.app/Contents/Resources/bin ] && ! command -v docker-credential-desktop >/dev/null 2>&1; then
    PATH="$PATH:/Applications/Docker.app/Contents/Resources/bin"
    export PATH
fi
./ops/configure-local.sh
docker compose up --build -d
