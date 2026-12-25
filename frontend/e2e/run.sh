#!/usr/bin/env bash
# Browser tests with a quiet server log. Usage: e2e/run.sh [playwright arguments]
cd "$(dirname "$0")/.." && VITE_CONFIG_NATIVE_IGNORE_WARNING=true npx playwright test "$@" 2>&1 | grep -v '^\[WebServer\]'
exit "${PIPESTATUS[0]}"
