import { registerMarketingPreferences } from './marketing-preferences.js';

const scrollLocks = new Set();
let previousOverflow = '';

function sheetState() {
    const token = Symbol('sheet');
    const timers = new Set();
    let alive = true;
    let previousFocus = null;

    const unlock = () => {
        if (!scrollLocks.delete(token)) return;
        if (scrollLocks.size === 0) document.body.style.overflow = previousOverflow;
    };

    return {
        open: false,
        isDragging: false,
        startY: 0,
        dragY: 0,
        init() {
            this.$watch('open', (open) => {
                if (!alive) return;
                if (open) {
                    previousFocus = document.activeElement;
                    if (scrollLocks.size === 0) previousOverflow = document.body.style.overflow;
                    scrollLocks.add(token);
                    document.body.style.overflow = 'hidden';
                    this.$nextTick(() => {
                        if (alive && this.open) this.$refs.dialog?.focus();
                    });
                } else {
                    unlock();
                    if (previousFocus?.isConnected) previousFocus.focus();
                    this.dragY = 0;
                }
            });
        },
        destroy() {
            alive = false;
            for (const timer of timers) clearTimeout(timer);
            timers.clear();
            unlock();
            previousFocus = null;
        },
        closeSheet() {
            this.open = false;
        },
        trapFocus(event) {
            if (!this.open) return;
            const dialog = this.$refs.dialog;
            const controls = [...(dialog?.querySelectorAll('a[href], button, input, select, textarea, [tabindex="0"]') ?? [])]
                .filter((node) => !node.disabled && node.getClientRects().length > 0);
            const first = controls[0] ?? dialog;
            const last = controls.at(-1) ?? dialog;
            if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) {
                event.preventDefault();
                last?.focus();
            } else if (!event.shiftKey && (document.activeElement === last || controls.length === 0)) {
                event.preventDefault();
                first?.focus();
            }
        },
        getClientY(event) {
            return event.touches ? event.touches[0].clientY : event.clientY;
        },
        dragStart(event) {
            if (!event.target.closest('.bs-handle')) return;
            this.isDragging = true;
            this.startY = this.getClientY(event);
            this.dragY = 0;
        },
        dragMove(event) {
            if (this.isDragging) this.dragY = Math.max(0, this.getClientY(event) - this.startY);
        },
        dragEnd() {
            if (!this.isDragging) return;
            this.isDragging = false;
            if (this.dragY > 100) this.open = false;
            this.dragY = 0;
        },
        async copyToClipboard(event, text) {
            const item = event.target.closest('.support-item');
            try {
                await navigator.clipboard.writeText(text);
                if (!alive || !item?.isConnected) return;
                const copyIcon = item.querySelector('.support-copy-icon');
                const checkIcon = item.querySelector('.support-check-icon');
                if (!copyIcon || !checkIcon) return;
                copyIcon.style.display = 'none';
                checkIcon.style.display = 'block';
                const timer = setTimeout(() => {
                    timers.delete(timer);
                    if (!alive || !item.isConnected) return;
                    copyIcon.style.display = '';
                    checkIcon.style.display = 'none';
                }, 1500);
                timers.add(timer);
            } catch {
                // The visible wallet value remains selectable if clipboard access fails.
            }
        },
    };
}

export function registerCoreComponents(Alpine) {
    registerMarketingPreferences(Alpine, sheetState);
    Alpine.data('supportDialog', sheetState);
    Alpine.data('legalSheet', () => ({
        ...sheetState(),
        type: null,
        title: '',
        openSheet(type, title) {
            const template = [...this.$root.querySelectorAll('template[data-legal-type]')]
                .find((node) => node.dataset.legalType === type);
            if (!template) return;
            this.type = type;
            this.title = title || template.dataset.legalTitle || type;
            this.open = true;
        },
        get content() {
            const template = [...this.$root.querySelectorAll('template[data-legal-type]')]
                .find((node) => node.dataset.legalType === this.type);
            if (template?.innerHTML.trim()) return template.innerHTML;
            const empty = document.createElement('p');
            empty.className = 'legal-content__empty';
            empty.textContent = this.$root.dataset.emptyContent || 'No content provided.';
            return empty.outerHTML;
        },
    }));
}
