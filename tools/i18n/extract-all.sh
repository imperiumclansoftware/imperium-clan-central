#!/usr/bin/env bash
# Relève les chaînes du cœur et des plugins du dépôt. Avec --check (CI) : échoue si un sources.json n'est pas à jour.
set -euo pipefail
cd "$(dirname "$0")/../.."
x() { node tools/i18n/extract.mjs "$@" ${CHECK:-}; }
[[ "${1:-}" == "--check" ]] && CHECK=--check
x --domain core --out backend/i18n frontend/src frontend/projects/icc-sdk/src backend/src
x --domain imperium.logs --manifest plugins/imperium-logs/plugin.json --out plugins/imperium-logs/i18n plugins/imperium-logs/backend/src frontend/projects/plugin-logs/src
x --domain imperium.i18n --manifest plugins/imperium-i18n/plugin.json --out plugins/imperium-i18n/i18n plugins/imperium-i18n/backend/src frontend/projects/plugin-i18n/src
x --domain imperium.tmdb --manifest plugins/imperium-tmdb/plugin.json --out plugins/imperium-tmdb/i18n plugins/imperium-tmdb/backend/src frontend/projects/plugin-tmdb/src
x --domain imperium.celebrities --manifest plugins/imperium-celebrities/plugin.json --out plugins/imperium-celebrities/i18n plugins/imperium-celebrities/backend/src frontend/projects/plugin-celebrities/src
x --domain imperium.hello --manifest examples/plugins/imperium-hello/plugin.json --out examples/plugins/imperium-hello/i18n examples/plugins/imperium-hello/backend/src frontend/projects/plugin-hello/src
x --domain imperium.downloader --manifest plugins/imperium-downloader/plugin.json --out plugins/imperium-downloader/i18n plugins/imperium-downloader/backend/src frontend/projects/plugin-downloader/src
x --domain imperium.ninjas --manifest plugins/imperium-ninjas/plugin.json --out plugins/imperium-ninjas/i18n plugins/imperium-ninjas/backend/src frontend/projects/plugin-ninjas/src
x --domain imperium.wikipedia --manifest plugins/imperium-wikipedia/plugin.json --out plugins/imperium-wikipedia/i18n plugins/imperium-wikipedia/backend/src
x --domain imperium.immich --manifest plugins/imperium-immich/plugin.json --out plugins/imperium-immich/i18n plugins/imperium-immich/backend/src
x --domain imperium.media --manifest plugins/imperium-media/plugin.json --out plugins/imperium-media/i18n plugins/imperium-media/backend/src frontend/projects/plugin-media/src
x --domain imperium.files --manifest plugins/imperium-files/plugin.json --out plugins/imperium-files/i18n plugins/imperium-files/backend/src frontend/projects/plugin-files/src
