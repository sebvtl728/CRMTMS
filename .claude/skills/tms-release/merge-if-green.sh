#!/bin/bash
# usage: merge-if-green.sh <pr> — waits for the checks, merges only if every check run succeeded (two independent checks).
PR=$1
HEAD=$(gh pr view $PR --json headRefOid -q .headRefOid)
sleep 20
gh pr checks $PR --watch --interval 30 >/dev/null 2>&1
# --watch may return while checks are still pending (new push, queued job): wait until none is pending.
while gh pr checks $PR 2>&1 | awk '{print $2}' | grep -qE '^(pending|queued|in_progress)$'; do sleep 30; done
gh pr checks $PR 2>&1 | awk '{print $1"\t"$2}'
BAD1=$(gh pr checks $PR 2>&1 | awk '{print $2}' | grep -cv '^pass$')
BAD2=$(gh pr view $PR --json statusCheckRollup -q '[.statusCheckRollup[] | select((.conclusion // .state) != "SUCCESS")] | length')
if [ "$BAD1" != "0" ] || [ "$BAD2" != "0" ]; then echo "PR$PR NOT_GREEN ($BAD1/$BAD2)"; exit 1; fi
gh pr merge $PR --merge --match-head-commit "$HEAD" 2>&1 | tail -1
echo "PR$PR $(gh pr view $PR --json state -q .state)"
