#!/bin/bash
# usage: merge-if-green.sh <pr> — waits for the checks, merges only if every check run succeeded (two independent checks).
PR=$1
HEAD=$(gh pr view $PR --json headRefOid -q .headRefOid)
sleep 20
gh pr checks $PR --watch --interval 30 >/dev/null 2>&1
# --watch may return while checks are still pending (new push, queued job): wait until none is pending.
# JSON, not columns: check names may contain spaces (« php (1) »).
while [ "$(gh pr checks $PR --json bucket -q '[.[] | select(.bucket == "pending")] | length' 2>/dev/null)" != "0" ]; do sleep 30; done
gh pr checks $PR --json name,bucket -q '.[] | "\(.name)\t\(.bucket)"'
BAD1=$(gh pr checks $PR --json bucket -q '[.[] | select(.bucket != "pass" and .bucket != "skipping")] | length')
BAD2=$(gh pr view $PR --json statusCheckRollup -q '[.statusCheckRollup[] | select((.conclusion // .state) != "SUCCESS" and (.conclusion // .state) != "SKIPPED")] | length')
TOTAL=$(gh pr checks $PR --json name -q 'length')
if [ "${TOTAL:-0}" = "0" ]; then echo "PR$PR NO_CHECKS"; exit 1; fi
if [ "$BAD1" != "0" ] || [ "$BAD2" != "0" ]; then echo "PR$PR NOT_GREEN ($BAD1/$BAD2)"; exit 1; fi
gh pr merge $PR --merge --match-head-commit "$HEAD" 2>&1 | tail -1
echo "PR$PR $(gh pr view $PR --json state -q .state)"
