#!/usr/bin/env bash
# Relève les chaînes du cœur et des plugins du dépôt. Avec --check (CI) : échoue si un sources.json n'est pas à jour.
set -euo pipefail
cd "$(dirname "$0")/../.."
x() { node tools/i18n/extract.mjs "$@" ${CHECK:-}; }
[[ "${1:-}" == "--check" ]] && CHECK=--check
x --domain core --out backend/i18n frontend/src frontend/projects/icc-sdk/src backend/src
x --domain imperium.logs --manifest plugins/imperium-logs/plugin.json --out plugins/imperium-logs/i18n plugins/imperium-logs/backend/src frontend/projects/plugin-logs/src
x --domain imperium.i18n --manifest plugins/imperium-i18n/plugin.json --out plugins/imperium-i18n/i18n plugins/imperium-i18n/backend/src frontend/projects/plugin-i18n/src
