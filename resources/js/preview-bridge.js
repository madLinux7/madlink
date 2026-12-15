import {
    invalidateThemeRender,
    mountThemeDocument,
    patchThemeDocument,
    showThemeDiagnostic,
    themeRenderGeneration,
} from "./theme-runtime.js";

function canPatchPreviewText() {
    const root = document.querySelector("[data-preview-root]");
    if (root?.dataset.previewRender !== "canonical") return false;
    try {
        if (
            JSON.parse(document.documentElement.dataset.themeScripts || "[]")
                .length
        )
            return false;
        if (
            JSON.parse(
                document.documentElement.dataset.themeDiagnostics || "[]",
            ).length
        )
            return false;
    } catch {
        return false;
    }
    // A directive on a text slot owns its content; only server rendering can
    // reconcile that dependency. Canonical slots must be plain text leaves.
    return ![
        ...document.querySelectorAll(
            "[data-preview-title], [data-preview-bio], [data-preview-link-title]",
        ),
    ].some((node) =>
        [...node.attributes].some(
            ({ name }) => name.startsWith("x-") || name.startsWith(":"),
        ),
    );
}

function patchPreviewText(text) {
    if (!text || typeof text !== "object") return;
    if (typeof text.title === "string") {
        document.querySelectorAll("[data-preview-title]").forEach((node) => {
            if (node.textContent !== text.title) node.textContent = text.title;
        });
        document
            .querySelectorAll("[data-preview-profile-image]")
            .forEach((image) => {
                image.alt = text.title;
            });
    }
    if (typeof text.bio === "string") {
        document.querySelectorAll("[data-preview-bio]").forEach((node) => {
            if (node.textContent !== text.bio) {
                const preservesNewlines = [
                    "pre",
                    "pre-wrap",
                    "pre-line",
                    "break-spaces",
                ].includes(getComputedStyle(node).whiteSpace);
                const content = document.createDocumentFragment();
                for (const part of text.bio.split(/(\r\n|\r|\n)/)) {
                    if (!preservesNewlines && /^[\r\n]+$/.test(part))
                        content.append(document.createElement("br"));
                    content.append(document.createTextNode(part));
                }
                node.replaceChildren(content);
            }
            node.hidden = text.bio === "";
        });
    }
    if (Array.isArray(text.links)) {
        const titles = new Map(
            text.links
                .filter(
                    (link) =>
                        typeof link?.key === "string" &&
                        typeof link.title === "string",
                )
                .map((link) => [link.key, link.title]),
        );
        document
            .querySelectorAll("[data-preview-links] [data-preview-link-id]")
            .forEach((link) => {
                const title = titles.get(link.dataset.previewLinkId);
                const node = link.querySelector("[data-preview-link-title]");
                if (node && title !== undefined && node.textContent !== title)
                    node.textContent = title;
                if (
                    title !== undefined &&
                    link.closest("[data-preview-links]").dataset
                        .previewLinkType === "link_tile"
                ) {
                    link.querySelectorAll(
                        "[data-preview-link-thumbnail]",
                    ).forEach((image) => {
                        image.alt = title;
                    });
                }
            });
    }
}

export function startPreviewScheduling() {
    let schedules = {};
    let serverNow = 0;
    let receivedAt = 0;
    let timer = null;
    let stopped = false;
    let currentMetadata = null;
    let incoming = null;
    const warnings = new Map();
    const opacityOverrides = new Map();
    const moving = new Map();
    let animationFrame = null;
    const positionWarnings = () => {
        if (stopped) return;
        for (const [node, warning] of warnings) {
            const rect = node.getBoundingClientRect();
            warning.hidden =
                !node.isConnected || rect.width === 0 || rect.height === 0;
            Object.assign(warning.style, {
                left: `${rect.left + window.scrollX}px`,
                top: `${rect.top + window.scrollY}px`,
                width: `${rect.width}px`,
                height: `${rect.height}px`,
                borderRadius: getComputedStyle(node).borderRadius,
            });
        }
    };
    const trackMotion = () => {
        animationFrame = null;
        if (stopped || moving.size === 0) return;
        positionWarnings();
        animationFrame = requestAnimationFrame(trackMotion);
    };
    const endMotion = () => {
        moving.clear();
        cancelAnimationFrame(animationFrame);
        animationFrame = null;
    };
    const onTransition = (event) => {
        if (
            !moving.has(event.target) &&
            ![...warnings.keys()].some(
                (node) =>
                    event.target === node || event.target.contains?.(node),
            )
        )
            return;
        const properties = moving.get(event.target) || new Set();
        if (event.type === "transitionrun") {
            properties.add(event.propertyName);
            moving.set(event.target, properties);
            if (animationFrame === null)
                animationFrame = requestAnimationFrame(trackMotion);
        } else {
            properties.delete(event.propertyName);
            if (properties.size === 0) moving.delete(event.target);
            positionWarnings();
            if (moving.size === 0) endMotion();
        }
    };
    const restoreOpacity = (node) => {
        const original = opacityOverrides.get(node);
        if (!original) return;
        if (original.value)
            node.style.setProperty(
                "opacity",
                original.value,
                original.priority,
            );
        else node.style.removeProperty("opacity");
        opacityOverrides.delete(node);
    };
    const sizes = new ResizeObserver(positionWarnings);
    sizes.observe(document.body);
    const syncWarning = (node, scheduled, active) => {
        if (!scheduled) return;
        let warning = warnings.get(node);
        if (warning) {
            warning.dataset.previewScheduleState = active
                ? "active"
                : "excluded";
        } else {
            warning = document.createElement("span");
            warning.dataset.previewScheduleWarning = "";
            warning.dataset.previewScheduleState = active
                ? "active"
                : "excluded";
            warning.setAttribute("role", "img");
        }
        warning.setAttribute(
            "aria-label",
            document.documentElement.lang === "de"
                ? active
                    ? "Derzeit innerhalb des Veröffentlichungszeitraums"
                    : "Derzeit außerhalb des Veröffentlichungszeitraums"
                : active
                  ? "Currently within its publication window"
                  : "Currently outside its publication window",
        );
        if (warnings.has(node)) return;
        warning.innerHTML =
            '<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 3h10v5l-5 4 5 4v5H7v-5l5-4-5-4V3Z"/><path d="M7 7h10M7 17h10"/></svg>';
        document.body.append(warning);
        warnings.set(node, warning);
        sizes.observe(node);
    };

    const evaluate = () => {
        clearTimeout(timer);
        timer = null;
        if (stopped) return;
        const now = serverNow + Date.now() - receivedAt;
        let next = Infinity;
        document
            .querySelectorAll("[data-preview-links] [data-preview-link-id]")
            .forEach((node) => {
                if (node.closest("template")) return;
                const schedule = schedules[node.dataset.previewLinkId];
                const start = Number.isFinite(schedule?.start)
                    ? schedule.start
                    : null;
                const end = Number.isFinite(schedule?.end)
                    ? schedule.end
                    : null;
                const excluded =
                    (start !== null && now < start) ||
                    (end !== null && now > end);
                const scheduled = start !== null || end !== null;
                const active = scheduled && !excluded;
                node.toggleAttribute("data-preview-time-excluded", excluded);
                node.toggleAttribute("data-preview-time-active", active);
                const opacity = active ? "1" : "0.33";
                // Inline !important declarations outrank preview-owned stylesheets.
                if (scheduled && getComputedStyle(node).opacity !== opacity) {
                    if (!opacityOverrides.has(node))
                        opacityOverrides.set(node, {
                            value: node.style.getPropertyValue("opacity"),
                            priority: node.style.getPropertyPriority("opacity"),
                        });
                    node.style.setProperty("opacity", opacity, "important");
                }
                if (!scheduled) restoreOpacity(node);
                syncWarning(node, scheduled, active);
                if (start !== null && start > now) next = Math.min(next, start);
                if (end !== null && end >= now) next = Math.min(next, end + 1);
            });
        for (const [node, warning] of warnings) {
            if (
                !node.isConnected ||
                (!node.hasAttribute("data-preview-time-excluded") &&
                    !node.hasAttribute("data-preview-time-active"))
            ) {
                warning.remove();
                restoreOpacity(node);
                moving.delete(node);
                sizes.unobserve(node);
                warnings.delete(node);
            }
        }
        for (const target of moving.keys()) {
            if (
                !target.isConnected ||
                ![...warnings.keys()].some(
                    (node) => target === node || target.contains(node),
                )
            )
                moving.delete(target);
        }
        if (moving.size === 0) endMotion();
        positionWarnings();
        if (Number.isFinite(next))
            timer = setTimeout(
                evaluate,
                Math.min(2147483647, Math.max(1, next - now)),
            );
    };
    const reconcile = () => {
        const raw = document.body.dataset.previewSchedules || "{}";
        if (raw !== currentMetadata || incoming?.raw === raw) {
            try {
                const metadata = JSON.parse(raw);
                schedules = metadata.links || {};
                serverNow = Number.isFinite(metadata.now)
                    ? metadata.now
                    : Date.now();
            } catch {
                schedules = {};
                serverNow = Date.now();
            }
            receivedAt =
                incoming?.raw === raw ? incoming.receivedAt : Date.now();
            currentMetadata = raw;
        }
        incoming = null;
        endMotion();
        sizes.disconnect();
        for (const node of warnings.keys()) {
            if (node.isConnected) sizes.observe(node);
        }
        sizes.observe(document.body);
        const root = document.querySelector("[data-preview-root]");
        if (root) sizes.observe(root);
        evaluate();
    };
    const resume = () => {
        stopped = false;
        evaluate();
    };
    const suspend = () => {
        stopped = true;
        clearTimeout(timer);
        timer = null;
        endMotion();
    };
    document.addEventListener("madlink-theme-mounted", reconcile);
    document.addEventListener("visibilitychange", evaluate);
    window.addEventListener("online", evaluate);
    window.addEventListener("pageshow", resume);
    window.addEventListener("pagehide", suspend);
    window.addEventListener("resize", positionWarnings);
    document.addEventListener("scroll", positionWarnings, true);
    for (const type of ["transitionrun", "transitionend", "transitioncancel"])
        document.addEventListener(type, onTransition, true);
    reconcile();
    return {
        refresh: evaluate,
        receive(parsed) {
            incoming = {
                raw: parsed.body.dataset.previewSchedules || "{}",
                receivedAt: Date.now(),
            };
        },
        dispose() {
            suspend();
            sizes.disconnect();
            for (const node of opacityOverrides.keys()) restoreOpacity(node);
            for (const type of [
                "transitionrun",
                "transitionend",
                "transitioncancel",
            ])
                document.removeEventListener(type, onTransition, true);
            for (const warning of warnings.values()) warning.remove();
            warnings.clear();
            window.removeEventListener("resize", positionWarnings);
            document.removeEventListener("scroll", positionWarnings, true);
            document.removeEventListener("madlink-theme-mounted", reconcile);
            document.removeEventListener("visibilitychange", evaluate);
            window.removeEventListener("online", evaluate);
            window.removeEventListener("pageshow", resume);
            window.removeEventListener("pagehide", suspend);
            document
                .querySelectorAll(
                    "[data-preview-time-excluded], [data-preview-time-active]",
                )
                .forEach((node) => {
                    node.removeAttribute("data-preview-time-excluded");
                    node.removeAttribute("data-preview-time-active");
                });
        },
    };
}

export function startPreviewBridge() {
    const pageId = document.documentElement.dataset.previewPageId;
    const scheduling = startPreviewScheduling();
    let revision = -1;
    let delivery = -1;
    let port = null;

    window.addEventListener("message", (event) => {
        if (event.origin !== location.origin || event.source !== parent) return;
        if (
            event.data?.type !== "madlink-preview-connect" ||
            event.data.pageId !== pageId ||
            !event.ports[0]
        )
            return;
        scheduling.refresh();
        port?.close();
        port = event.ports[0];
        port.onmessage = async ({ data: message }) => {
            if (
                message?.pageId !== pageId ||
                !Number.isInteger(message.revision) ||
                message.revision < revision
            )
                return;
            if (message.type === "madlink-preview-patch") {
                revision = message.revision;
                invalidateThemeRender();
                if (
                    typeof message.theme === "string" &&
                    /^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/.test(message.theme)
                ) {
                    document.dispatchEvent(
                        new CustomEvent("madlink-theme-watch", {
                            detail: message.theme,
                        }),
                    );
                }
                if (
                    message.theme ===
                        document.documentElement.dataset.themeSlug &&
                    canPatchPreviewText()
                ) {
                    await patchThemeDocument(
                        () => patchPreviewText(message.text),
                        () => message.revision === revision,
                    );
                }
                // Render-derived fields and unrecognized Alpine dependencies are always
                // reconciled by the authorized server renderer, never guessed from CSS.
                return;
            }
            if (message.type === "madlink-preview-error") {
                showThemeDiagnostic(
                    document.documentElement.lang === "de"
                        ? "Die Vorschau konnte nicht aktualisiert werden. Der Entwurf bleibt erhalten."
                        : "The preview could not be updated. Your draft is preserved.",
                );
                return;
            }
            if (
                message.type !== "madlink-preview-render" ||
                typeof message.html !== "string"
            )
                return;
            if (
                !Number.isInteger(message.generation) ||
                message.generation < delivery
            )
                return;
            delivery = message.generation;
            revision = message.revision;
            const parsed = new DOMParser().parseFromString(
                message.html,
                "text/html",
            );
            if (parsed.documentElement.dataset.previewPageId !== pageId) return;
            scheduling.receive(parsed);
            const mounted = await mountThemeDocument(
                parsed,
                () =>
                    message.revision === revision &&
                    message.generation === delivery,
            );
            if (
                message.revision === revision &&
                message.generation === delivery
            ) {
                port?.postMessage({
                    type: mounted
                        ? "madlink-preview-mounted"
                        : "madlink-preview-failed",
                    pageId,
                    revision: message.revision,
                    generation: message.generation,
                });
            }
        };
        port.start();
        port.postMessage({ type: "madlink-preview-ready", pageId });
    });

    // Navigation stays disabled even for core links that have a real no-JS href.
    document.addEventListener(
        "click",
        (event) => {
            if (!(event.target instanceof Element)) return;
            const link = event.target.closest("a[href]");
            if (link) event.preventDefault();
            const previewLink = event.target.closest(
                "[data-preview-links] [data-preview-link-id]",
            );
            if (previewLink) {
                event.preventDefault();
                port?.postMessage({
                    type: "madlink-preview-link-click",
                    pageId,
                    linkKey: previewLink.dataset.previewLinkId,
                });
            } else if (event.target.closest("[data-preview-profile-image]")) {
                port?.postMessage({
                    type: "madlink-preview-avatar-click",
                    pageId,
                });
            }
        },
        true,
    );
    document.addEventListener(
        "submit",
        (event) => event.preventDefault(),
        true,
    );
    // The preview takes no file: one dragged here from the editor must not be
    // opened in the frame, and these events never reach the dashboard window.
    for (const type of ["dragover", "drop"])
        document.addEventListener(
            type,
            (event) => {
                if (!event.dataTransfer?.types.includes("Files")) return;
                event.preventDefault();
                event.dataTransfer.dropEffect = "none";
            },
            true,
        );
    parent.postMessage(
        { type: "madlink-preview-frame-ready", pageId },
        location.origin,
    );

    return () => {
        invalidateThemeRender();
        port?.postMessage({ type: "madlink-theme-changed", pageId });
    };
}

export function startDevelopmentRefresh(onChange) {
    let stopped = false;
    let timer = null;
    let lastState = document.documentElement.dataset.themeRevision;
    let lastValid = null;
    let activeUrl = document.documentElement.dataset.themeRefreshUrl;
    const developmentEnabled = Boolean(activeUrl);
    let selectedTheme = null;
    let pending = null;

    document.addEventListener("madlink-theme-watch", ({ detail: slug }) => {
        if (!developmentEnabled || selectedTheme === slug) return;
        selectedTheme = slug;
        const next = new URL(activeUrl, location.href);
        next.pathname =
            next.pathname.slice(0, next.pathname.lastIndexOf("/") + 1) +
            encodeURIComponent(slug);
        if (next.pathname !== activeUrl) {
            activeUrl = next.pathname;
            lastState = null;
            lastValid = null;
            pending?.abort();
        }
    });

    document.addEventListener("madlink-theme-mounted", () => {
        if (
            selectedTheme &&
            selectedTheme !== document.documentElement.dataset.themeSlug
        )
            return;
        const url = document.documentElement.dataset.themeRefreshUrl;
        if (url !== activeUrl) {
            activeUrl = url;
        }
        lastState = document.documentElement.dataset.themeRevision;
        lastValid = true;
    });

    const poll = async () => {
        if (stopped || !activeUrl) return;
        pending = new AbortController();
        const url = activeUrl;
        try {
            const response = await fetch(url, {
                cache: "no-store",
                credentials: "omit",
                signal: pending.signal,
            });
            if (response.status === 404) {
                stopped = true;
                return;
            }
            if (!response.ok) throw new Error("Theme refresh unavailable.");
            const { data } = await response.json();
            if (stopped || url !== activeUrl) return;
            const state = data.revision;
            const validityChanged =
                data.valid !== lastValid && (lastValid !== null || !data.valid);
            lastValid = data.valid;
            if (state !== lastState || validityChanged) {
                lastState = state;
                invalidateThemeRender();
                if (data.valid) {
                    showThemeDiagnostic("");
                    void Promise.resolve(onChange()).catch(() =>
                        showThemeDiagnostic(
                            "Theme refresh failed. Correct the local files to continue.",
                        ),
                    );
                } else {
                    showThemeDiagnostic(
                        data.errors?.join(" ") ||
                            "Theme unavailable. Correct the local theme files to continue.",
                    );
                }
            }
        } catch (error) {
            if (error.name !== "AbortError" && !stopped)
                showThemeDiagnostic(
                    "Theme refresh unavailable. Retrying automatically.",
                );
        } finally {
            pending = null;
            if (!stopped) timer = setTimeout(poll, 1000);
        }
    };
    if (activeUrl) timer = setTimeout(poll, 1000);
    window.addEventListener("pagehide", () => {
        stopped = true;
        clearTimeout(timer);
        pending?.abort();
    });
    window.addEventListener("pageshow", (event) => {
        if (event.persisted && activeUrl) {
            stopped = false;
            timer = setTimeout(poll, 1000);
        }
    });
}

export async function refreshPublicDocument() {
    const generation = themeRenderGeneration();
    const response = await fetch(location.href, {
        cache: "no-store",
        credentials: "omit",
        headers: { "X-Madlink-Theme-Refresh": "1" },
    });
    if (generation !== themeRenderGeneration()) return;
    if (!response.ok) {
        showThemeDiagnostic(
            "Theme unavailable. Correct the local theme files to continue.",
        );
        return;
    }
    const parsed = new DOMParser().parseFromString(
        await response.text(),
        "text/html",
    );
    if (generation !== themeRenderGeneration()) return;
    if (
        parsed.documentElement.dataset.previewPageId !==
        document.documentElement.dataset.previewPageId
    )
        return;
    await mountThemeDocument(parsed);
}
