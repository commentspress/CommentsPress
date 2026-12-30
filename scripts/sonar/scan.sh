#!/usr/bin/env bash
# scan.sh - SonarQube analysis of CommentsPress (settings in sonar-project.properties).
# Usage: bash scripts/sonar/scan.sh [main|mr]
#
# Run after PHPUnit has written build/logs/clover.xml and test-results/junit.xml. main (the default) analyses the
# default branch, mr sends a pull request analysis from a merge request pipeline. Needs SONAR_HOST_URL_SELF (or
# SONAR_HOST_URL) and SONAR_TOKEN_SELF (or SONAR_TOKEN). The SonarScanner CLI, with its own Java, is downloaded once
# into .sonar-scanner/ (git-ignored, cached in CI); it is the Linux build, so on Windows run this from WSL.
# Optional: SONAR_PROJECT_VERSION (default: the VERSION file).
set -euo pipefail

cd "$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"

mode="${1:-main}"
host="${SONAR_HOST_URL_SELF:-${SONAR_HOST_URL:-}}"
token="${SONAR_TOKEN_SELF:-${SONAR_TOKEN:-}}"
version="${SONAR_PROJECT_VERSION:-$(tr -d '[:space:]' < VERSION)}"
cli_version=8.3.1.16491

if [ -z "$host" ] || [ -z "$token" ]; then
  echo "scan.sh: set SONAR_TOKEN_SELF and SONAR_HOST_URL_SELF" >&2
  exit 1
fi

args=(-Dsonar.projectVersion="$version")
case "$mode" in
  main) ;;
  mr)
    if [ -z "${CI_MERGE_REQUEST_IID:-}" ]; then
      echo "scan.sh: mr only works in a merge request pipeline" >&2
      exit 1
    fi
    # New-code detection compares with the target branch, which a merge request checkout does not have.
    target="$CI_MERGE_REQUEST_TARGET_BRANCH_NAME"
    git fetch --quiet --no-tags origin "+refs/heads/$target:refs/remotes/origin/$target"
    args+=(-Dsonar.pullrequest.key="$CI_MERGE_REQUEST_IID"
      -Dsonar.pullrequest.branch="$CI_MERGE_REQUEST_SOURCE_BRANCH_NAME"
      -Dsonar.pullrequest.base="$target")
    ;;
  *) echo "usage: scan.sh [main|mr]" >&2; exit 2 ;;
esac

scanner=".sonar-scanner/sonar-scanner-$cli_version-linux-x64/bin/sonar-scanner"
if [ ! -x "$scanner" ]; then
  echo "Downloading SonarScanner CLI $cli_version" >&2
  mkdir -p .sonar-scanner
  curl -fsSL --retry 3 -o .sonar-scanner/cli.zip \
    "https://binaries.sonarsource.com/Distribution/sonar-scanner-cli/sonar-scanner-cli-$cli_version-linux-x64.zip"
  unzip -q -o .sonar-scanner/cli.zip -d .sonar-scanner
  rm -f .sonar-scanner/cli.zip
fi

SONAR_TOKEN="$token" "$scanner" -Dsonar.host.url="$host" "${args[@]}"
