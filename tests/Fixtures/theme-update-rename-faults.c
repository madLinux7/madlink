#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <signal.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

/* Test-only syscall interception, scoped to one temporary theme root. */
int rename(const char *source, const char *target)
{
    static int (*next_rename)(const char *, const char *);
    static int journals;
    static int injected;
    if (!next_rename) next_rename = dlsym(RTLD_NEXT, "rename");
    const char *root = getenv("MADLINK_RENAME_ROOT");
    const char *wanted = getenv("MADLINK_RENAME_PHASE");
    const char *mode = getenv("MADLINK_RENAME_MODE");
    const char *phase = "";
    if (root && strncmp(target, root, strlen(root)) == 0) {
        if (strstr(target, "/.madlink/update-journal-")) phase = ++journals == 1 ? "journal" : "commit";
        else if (strstr(target, "/.madlink/backup-")) phase = "backup";
        else if (strstr(source, "/.madlink/stage-")) phase = "activation";
        else if (strstr(target, "/.madlink/installed-example.json")) phase = "metadata";
        else if (strstr(target, "/.madlink/generation.json")) phase = "signal";
    }
    int match = !injected && wanted && mode && strcmp(phase, wanted) == 0;
    if (match && strcmp(mode, "fail") == 0) {
        injected = 1;
        errno = EIO;
        return -1;
    }
    int result = next_rename(source, target);
    if (match && result == 0 && strcmp(mode, "kill") == 0) {
        injected = 1;
        kill(getpid(), SIGKILL);
    }
    return result;
}
