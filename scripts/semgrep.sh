#!/bin/bash
#
# Static application security testing with Semgrep.
#
# Scans PHP, JavaScript/TypeScript, and CI YAML against the community packs plus
# the repo's own rules, and exits non-zero on any finding. Runs the pinned
# engine: a local CLI only when it is the pinned release, otherwise the
# digest-pinned image.
#
# Usage:
#   scripts/semgrep.sh [semgrep args...]
#
# Environment:
#   SEMGREP_IMAGE  override the pinned engine image
#
set -euo pipefail

# ---------------------------------------------------------------------------
# Setup
# ---------------------------------------------------------------------------

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd -P)"
cd "${REPO_ROOT}"

# Pin the engine by digest so CI and laptops run the same Semgrep. The tag
# carries the release a local CLI has to match; the digest keeps the image
# immutable. Override SEMGREP_IMAGE when testing a newer engine.
SEMGREP_IMAGE="${SEMGREP_IMAGE:-mirror.gcr.io/semgrep/semgrep:1.177.0@sha256:acaac22ffc7b7cc5926de0751b223bce0b2491c33d18422fa72f632c78d81198}"

# The release the pin names, derived from the reference rather than repeated,
# so overriding SEMGREP_IMAGE moves both together. The digest goes first and
# the tag is everything after the last colon: a registry reference may carry a
# port (`localhost:5000/team/image:tag`), so the first colon is not the tag
# separator.
PINNED_VERSION="${SEMGREP_IMAGE%@*}"
PINNED_VERSION="${PINNED_VERSION##*:}"

# ---------------------------------------------------------------------------
# Helpers
# ---------------------------------------------------------------------------

# run_semgrep : exec the pinned engine (local CLI only when it matches, else Docker)
run_semgrep() {
    if command -v semgrep >/dev/null 2>&1; then
        local local_version
        local_version="$(semgrep --version 2>/dev/null | tail -n 1)"

        if [[ "${local_version}" == "${PINNED_VERSION}" ]]; then
            exec semgrep "${ARGS[@]}"
        fi

        if ! command -v docker >/dev/null 2>&1; then
            echo "Semgrep Version Mismatch: local CLI is ${local_version:-unknown}, but the pin is ${PINNED_VERSION}" >&2
            echo "NOTE: install the pinned release, or install Docker so the digest-pinned image runs it" >&2
            exit 1
        fi
    fi

    if command -v docker >/dev/null 2>&1; then
        exec docker run --rm \
            -v "${REPO_ROOT}:/src" \
            -w /src \
            "${SEMGREP_IMAGE}" \
            semgrep "${ARGS[@]}"
    fi

    echo "Semgrep Is Not Installed: install the Semgrep CLI or Docker, then rerun scripts/semgrep.sh" >&2
    exit 1
}

# ---------------------------------------------------------------------------
# Work
# ---------------------------------------------------------------------------

# Community packs: language rules plus the OWASP / CWE / secrets / supply-chain
# sets Semgrep recommends for a blocking web-app gate. Laravel rules use
# r/php.laravel.security (p/laravel is not published - HTTP 404). p/trailofbits
# is omitted: it flags Sail binding 0.0.0.0, required for host access to the app.
# `semgrep/config.yml` adds the repo's own rules.
CONFIGS=(
    --config p/php
    --config r/php.laravel.security
    --config p/javascript
    --config p/typescript
    --config p/phpcs-security-audit
    --config p/owasp-top-ten
    --config p/cwe-top-25
    --config p/secrets
    --config p/security-audit
    --config p/github-actions
    --config semgrep/config.yml
)

# SHA-pinning every Actions tag is a separate supply-chain project (OpenSSF
# Scorecard). Dependabot bumps action major tags weekly. Keep the rest of the pack.
EXCLUDE_RULES=(
    --exclude-rule yaml.github-actions.security.github-actions-mutable-action-tag.github-actions-mutable-action-tag
    # `exec-use` began reporting plain Eloquent and factory calls - `Model::create`, `Factory::new`,
    # `->query()` - with no `exec`, `shell_exec`, `system`, `passthru`, `popen`, or `proc_open`
    # anywhere under `app/`. That is an upstream `p/php` false positive rather than a finding, and
    # there is nothing in the code to repair, so the rule is excluded until the pack corrects it.
    # Keep the rest of the pack: every other security rule still runs.
    --exclude-rule php.lang.security.exec-use.exec-use
)

# --error exits non-zero on any finding. --strict is omitted: Semgrep cannot
# fully parse GitHub workflow expressions and would exit 3 on a parse warning.
ARGS=(scan "${CONFIGS[@]}" "${EXCLUDE_RULES[@]}" --metrics=off --error "$@")

run_semgrep
