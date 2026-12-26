#!/usr/bin/env bash
# Static security checks for ManasFresh. Exit code 1 when a problem is found.
#   - eval / assert-with-string / create_function / backtick shell
#   - superglobals ($_GET/$_POST/$_REQUEST/$_COOKIE) interpolated or concatenated into SQL
#   - md5()/sha1() used for passwords
#   - hard-coded secrets (private keys, AWS keys, non-empty password literals in config)
#   - inline event handlers / inline <script> in templates (CSP)
set -u
cd "$(dirname "$0")/../.."
FILES=$(find . -name '*.php' -not -path './vendor/*' -not -path './tests/*' -not -path './.git/*')
fail=0
report() { echo "[security-scan] $1"; echo "$2" | sed 's/^/    /'; fail=1; }

out=$(grep -nP '\beval\s*\(|create_function\s*\(|\bassert\s*\(\s*["$]|\b(shell_exec|passthru|popen|pcntl_exec)\s*\(|(?<!->)(?<!::)\b(exec|system)\s*\(' $FILES 2>/dev/null || true)
[ -n "$out" ] && report "dynamic code execution" "$out"

out=$(grep -nE '(SELECT|INSERT|UPDATE|DELETE|WHERE|ORDER BY)[^;]*\$_(GET|POST|REQUEST|COOKIE)' $FILES 2>/dev/null || true)
[ -n "$out" ] && report "superglobal used inside an SQL string" "$out"
out=$(grep -nE '(Database::|->)(query|fetch|fetchAll|fetchValue|fetchColumn|execute|insert|exec|prepare)\s*\([^)]*\$_(GET|POST|REQUEST|COOKIE)' $FILES 2>/dev/null || true)
[ -n "$out" ] && report "superglobal passed straight to a DB call" "$out"

out=$(grep -niE '(md5|sha1)\s*\([^)]*pass' $FILES 2>/dev/null || true)
[ -n "$out" ] && report "weak password hashing" "$out"

out=$(grep -rnE 'BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY|AKIA[0-9A-Z]{16}|sk_live_[0-9a-zA-Z]{10,}' --include='*.php' --include='*.js' --include='*.json' --include='*.sql' . 2>/dev/null | grep -v '^./vendor/' | grep -v '^./assets/vendor/' || true)
[ -n "$out" ] && report "hard-coded secret material" "$out"
CODE=$(find includes/Core includes/Services includes/Install includes/Http bin config -name '*.php' -o -name '*.json' 2>/dev/null)
out=$(grep -nE "['\"](password|smtp_password|sms_webhook_token|app_secret_key|dummy_otp)['\"]\s*(=>\s*['\"]|:\s*\")[^'\"*]{4,}['\"]" $CODE 2>/dev/null || true)
[ -n "$out" ] && report "non-empty secret literal" "$out"
out=$(grep -nE "\('(app_secret_key|smtp_password|sms_webhook_token|dummy_otp)',\s*'[^']+'" database/seed.sql 2>/dev/null || true)
[ -n "$out" ] && report "secret value in seed.sql" "$out"

out=$(grep -rnE '\son(click|load|error|submit|change|input|mouseover)\s*=' --include='*.php' includes/views admin user install *.php 2>/dev/null | grep -v 'includes/views/emails/' || true)
[ -n "$out" ] && report "inline event handler (blocked by CSP)" "$out"
out=$(grep -rnE '<script>|<script\s+(?!src|type="application/(ld\+)?json")' --include='*.php' -P includes/views admin user install *.php 2>/dev/null || true)
[ -n "$out" ] && report "inline <script> (blocked by CSP)" "$out"

out=$(grep -nE 'display_errors[^;]*(1|On|true)' $FILES 2>/dev/null || true)
[ -n "$out" ] && report "display_errors enabled" "$out"

if [ $fail -eq 0 ]; then echo "[security-scan] OK"; fi
exit $fail
