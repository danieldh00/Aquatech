#!/usr/bin/env bash
# Tests the version selection of .github/scripts/ghcr-opruimen.sh with a fixed versions list.
# Run: bash ops/servertaken/tests/ghcr-opruimen.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
SCRIPT="$HERE/../../../.github/scripts/ghcr-opruimen.sh"
d() { printf 'sha256:%064d' "$1"; }
s() { printf 'sha256-%064d' "$1"; }
JSON="[
 {\"id\":1,\"name\":\"$(d 1)\",\"created_at\":\"2026-01-01T10:00:00Z\",\"metadata\":{\"container\":{\"tags\":[\"1.0.0\"]}}},
 {\"id\":2,\"name\":\"$(d 2)\",\"created_at\":\"2026-01-01T10:00:05Z\",\"metadata\":{\"container\":{\"tags\":[\"$(s 1).sig\"]}}},
 {\"id\":3,\"name\":\"$(d 3)\",\"created_at\":\"2026-01-01T09:59:00Z\",\"metadata\":{\"container\":{\"tags\":[]}}},
 {\"id\":4,\"name\":\"$(d 4)\",\"created_at\":\"2026-02-01T10:00:00Z\",\"metadata\":{\"container\":{\"tags\":[\"1.1.0\"]}}},
 {\"id\":5,\"name\":\"$(d 5)\",\"created_at\":\"2026-02-01T10:00:05Z\",\"metadata\":{\"container\":{\"tags\":[\"$(s 4).sig\"]}}},
 {\"id\":6,\"name\":\"$(d 6)\",\"created_at\":\"2026-02-01T09:59:30Z\",\"metadata\":{\"container\":{\"tags\":[]}}},
 {\"id\":7,\"name\":\"$(d 7)\",\"created_at\":\"2026-03-01T10:00:00Z\",\"metadata\":{\"container\":{\"tags\":[\"1.2.0\",\"latest\"]}}},
 {\"id\":8,\"name\":\"$(d 8)\",\"created_at\":\"2026-03-01T09:59:30Z\",\"metadata\":{\"container\":{\"tags\":[]}}}
]"
got="$(printf '%s' "$JSON" | bash "$SCRIPT" select 1 | sort -n | tr '\n' ' ')"
# keep=1: latest (7) + newest other image (4); their untagged children (6, 8) and signature (5) stay; 1, 2, 3 go.
[ "$got" = "1 2 3 " ] || { echo "FAIL: got '$got'" >&2; exit 1; }
got="$(printf '%s' "$JSON" | bash "$SCRIPT" select 3 | tr '\n' ' ')"
[ -z "${got// }" ] || { echo "FAIL: keep=3 must delete nothing, got '$got'" >&2; exit 1; }
echo "ghcr-opruimen: ok"
# ADR 0167: the `develop` channel tag is pinned like master: with tag develop on 1, keep=1 deletes nothing (was 1 2 3).
DEV="${JSON/\"1.0.0\"]/\"1.0.0\",\"develop\"]}"
got="$(printf '%s' "$DEV" | bash "$SCRIPT" select 1 | sort -n | tr '\n' ' ')"
[ -z "${got// }" ] || { echo "FAIL: develop (1) with its signature (2) and child (3) must stay, got '$got'" >&2; exit 1; }
echo "ghcr-opruimen develop: ok"
# Attestations are tagged sha256-<digest> without a suffix: they stay with their image, and never count as an image.
ATT="${JSON/$(s 4).sig/$(s 4)}"; ATT="${ATT/$(s 1).sig/$(s 1)}"
got="$(printf '%s' "$ATT" | bash "$SCRIPT" select 1 | sort -n | tr '\n' ' ')"
[ "$got" = "1 2 3 " ] || { echo "FAIL: attestation without suffix, got '$got'" >&2; exit 1; }
echo "ghcr-opruimen attestation: ok"
