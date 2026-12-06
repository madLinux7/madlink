---
title: Ctrl+C at an install.sh prompt did not end the installer
date: "2026-12-06"
category: logic-errors
module: Guided installer (install.sh)
problem_type: logic_error
component: infrastructure
severity: medium
symptoms:
  - "Ctrl+C at the domain, time zone, email, SMTP host, port or size prompt showed the validation error and asked again, every time"
  - "Ctrl+C at the SMTP user, SMTP password or MaxMind key prompt was taken as an empty answer and the wizard moved on"
  - "Ctrl+C at the language prompt continued in English"
root_cause: logic_error
resolution_type: code_fix
framework_version: "bash 5.3"
tags: [bash, install-sh, gum, subshell, command-substitution, errexit, trap, ctrl-c]
---

# Ctrl+C at an install.sh prompt did not end the installer

## Problem

`install.sh` asks every question through `gum`, which exits with status 130 when the user presses Ctrl+C. The helper `gum_or_exit` turned that into `exit 130`, but every text, choice and validated prompt runs inside a command substitution such as `A_DOMAIN=$(ask_valid ...)`. There `exit` ends only the subshell, so the installer kept going. The yes/no confirmations run in the main shell and already ended it.

## Symptoms

- Validated prompts (`ask_valid`) re-prompted endlessly. A gum stub exiting 130 looped about 2000 times in three seconds.
- Plain input prompts returned an empty string, and the wizard continued with it.
- `choose_language`, which reads its answer through `case $(gum_or_exit choose ...)`, fell through to English.

## What Didn't Work

- **Relying on `set -e`.** `install.sh` runs under `set -euo pipefail`, but outside POSIX mode bash clears `-e` in command-substitution subshells unless `shopt -s inherit_errexit` is set (bash manual, "Command Execution Environment"). `inherit_errexit` would not have covered `case $(...)` or `if` contexts either, because `set -e` ignores failures there.
- **`kill -TERM "$$"` plus `trap 'exit 130' INT TERM` alone.** `$$` names the main shell even inside a subshell, so the signal reaches it. But when bash receives a trapped signal while it waits for a command, it runs the trap only after that command finishes (bash manual, "Signals"). The main shell was waiting for the outer `$(ask_valid ...)`. That subshell never finished, because its own loop went on prompting after the inner `$(ask_input ...)` died. The new test timed out (status 124) with this version.

## Solution

Two guards, both needed:

1. `gum_or_exit` signals the main shell, and `main` turns the signal into a normal exit, so the `EXIT` trap still removes the temporary files:

   ```bash
   if ((rc == 130)); then
       # Inside $(...) exit only leaves the subshell, so stop the main shell too.
       kill -TERM "$$"
       exit 130
   fi
   ```

   ```bash
   trap cleanup EXIT
   trap 'exit 130' INT TERM
   ```

2. Every helper that loops over a prompt ends its own subshell when the prompt fails, so the command the main shell waits for actually completes:

   ```bash
   value=$(ask_input "$header" "$value" "$@") || exit $?
   ```

## Why This Works

Guard 2 unwinds each nested subshell. Guard 1 makes sure the main shell stops once the outermost substitution returns, even where its status is ignored, as in `case $(...)` or an `if` condition. Neither is enough alone: without guard 2 the loop never returns, and without guard 1 `choose_language` continues with a default.

## Prevention

- `tests/test-install-env.sh` stubs `gum` with a script that exits 130. It checks that `ask_valid` and `choose_language` both end with status 130. Removing either guard makes one of those checks fail. The `trap` line in `main` is mirrored by the test rather than exercised, because the test cannot run `main`.
- A new prompt helper that loops, or that runs a prompt inside another `$(...)`, needs the `|| exit $?` of guard 2. Add a stub-130 case for it to the test.
- Read a prompt's answer into a variable first (`answer=$(gum_or_exit ...)`) rather than inside `case $(...)` or `if [[ $(...) ]]`, so a failure is not silently discarded.
