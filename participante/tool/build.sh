#!/usr/bin/env bash
# Gera o app de um tenant. Uso: ./tool/build.sh <tenant> <apk|appbundle|ipa|run> [args do flutter]
# O tenant é obrigatório: sem ele, ou com tenant inexistente, nada é construído.
set -euo pipefail
cd "$(dirname "$0")/.."

tenant="${1:-}"
alvo="${2:-}"

if [[ -z "$tenant" || -z "$alvo" ]]; then
  echo "Uso: ./tool/build.sh <tenant> <apk|appbundle|ipa|run> [args do flutter]" >&2
  echo "Tenants disponíveis: $(dart run tool/tenant.dart listar | tr '\n' ' ')" >&2
  exit 64
fi
shift 2

dart run tool/tenant.dart aplicar "$tenant"

if [[ "$alvo" == "run" ]]; then
  exec flutter run "$@"
fi
exec flutter build "$alvo" "$@"
