#!/usr/bin/env bash
# End-to-end smoke test against a running instance. Usage: tests/http_smoke.sh http://127.0.0.1:8080 admin 'Password'
BASE=${1:-http://127.0.0.1:8080}; USER=${2:-admin}; PASS=${3:-}
J=$(mktemp); pass=0; fail=0
csrf() { curl -s -b $J -c $J "$BASE/$1" | grep -oP 'name="_csrf" value="\K[a-f0-9]+' | head -1; }
ok()   { pass=$((pass+1)); echo "PASS $1"; }
bad()  { fail=$((fail+1)); echo "FAIL $1"; }
T=$(csrf admin/login.php)
code=$(curl -s -o /dev/null -w '%{http_code}' -b $J -c $J -d "_csrf=$T&username=$USER&password=$PASS" "$BASE/admin/login.php")
[ "$code" = 302 ] && ok "login" || bad "login ($code)"
for p in admin/index.php admin/students.php admin/student_edit.php admin/import_students.php admin/exams.php admin/subjects.php "admin/exam_view.php?id=1" \
  "admin/marks.php?exam_id=1" admin/import_marks.php "admin/results.php?exam_id=1" "admin/publish.php?exam_id=1" admin/geography.php "admin/geography.php?tab=districts" "admin/geography.php?tab=schools" \
  admin/users.php admin/audit.php "admin/audit.php?tab=system" admin/backups.php admin/profile.php "admin/reports.php?type=national&exam_id=1" \
  "admin/reports.php?type=region&exam_id=1" "admin/reports.php?type=district&exam_id=1" "admin/reports.php?type=school&exam_id=1" "admin/reports.php?type=subject&exam_id=1" \
  "admin/reports.php?type=top&exam_id=1" "admin/reports.php?type=years" "admin/reports.php?type=school&exam_id=1&print=1"; do
  out=$(curl -s -b $J -c $J -w '\n%{http_code}' "$BASE/$p"); c=${out##*$'\n'}
  if [ "$c" = 200 ] && ! echo "$out" | grep -qiE 'Warning:|Fatal error|Notice:|Deprecated:|Parse error|Uncaught'; then ok "$p"; else bad "$p ($c)"; echo "$out" | grep -iE 'Warning|Fatal|Notice|Deprecated|Uncaught' | head -3; fi
done
echo "pass=$pass fail=$fail"; echo $J > /tmp/admin_jar_path
