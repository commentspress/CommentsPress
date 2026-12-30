#!/usr/bin/env bash
set -euo pipefail

# aptInstall.sh <apt-get install args...> — apt-get update + install for CI containers, hardened against
# the corrupted downloads the Docker Desktop (macOS) runners produce under load: "Hash Sum mismatch" on
# .debs and "At least one invalid signature was encountered" on the index files. The same files download
# cleanly one at a time, from the Mac host and from a container; it's apt's pipelined, parallel fetching
# through Docker Desktop's VM networking that gets corrupted, intermittently.
#
#   * Pipeline-Depth 0: one request per connection at a time — the classic fix for exactly these errors
#     behind a NAT/proxy layer that mishandles HTTP pipelining.
#   * Retries 5: re-fetch transient failures (apt doesn't retry a hash mismatch by itself).
#   * Whole-command retries: a failed `update` wipes the lists so a corrupt InRelease is fetched fresh; a
#     failed `install` re-runs, re-downloading only the files that failed (good ones stay in the cache).
#
# Writes its apt config into /etc/apt/apt.conf.d, so any later apt-get in the same job gets it too.
# Needs root; CI containers run as root.

ATTEMPTS=3
export DEBIAN_FRONTEND=noninteractive

cat > /etc/apt/apt.conf.d/80-ci-apt-hardening <<'EOF'
Acquire::http::Pipeline-Depth "0";
Acquire::Retries "5";
EOF

retry() {
  local what=$1; shift
  for attempt in $(seq 1 "$ATTEMPTS"); do
    if "$@"; then return 0; fi
    echo "aptInstall.sh: $what failed (attempt $attempt/$ATTEMPTS)" >&2
    if [[ $attempt -lt $ATTEMPTS ]]; then
      if [[ $what == update ]]; then rm -rf /var/lib/apt/lists/*; fi
      sleep $((attempt * 5))
    fi
  done
  echo "aptInstall.sh: $what still failing after $ATTEMPTS attempts" >&2
  return 1
}

# `apt-get update` exits 0 on some index errors (it only warns), so -o APT::Update::Error-Mode=any makes
# a bad signature an actual failure the retry can see.
retry update apt-get update -o APT::Update::Error-Mode=any
[[ $# -eq 0 ]] || retry install apt-get install -y "$@"
