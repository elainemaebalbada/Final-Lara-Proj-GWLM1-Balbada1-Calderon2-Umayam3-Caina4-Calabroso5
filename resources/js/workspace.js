export default function workspace() {
    const desktop = window.matchMedia('(min-width: 1024px)');
    let previousOverflow = '';
    let onChange;

    return {
        desktop: desktop.matches,
        sidebarOpen: false,
        sidebarCollapsed: false,

        init() {
            onChange = () => {
                const wasOpen = this.sidebarOpen;
                const focusInSidebar = this.$refs.drawer.contains(document.activeElement);
                this.desktop = desktop.matches;
                this.closeDrawer(false);
                if (wasOpen || (!this.desktop && focusInSidebar)) {
                    this.$nextTick(() => {
                        const button = this.desktop ? this.$refs.collapseButton : this.$refs.menuButton;
                        button.focus({ preventScroll: true });
                    });
                }
            };
            desktop.addEventListener('change', onChange);
        },

        destroy() {
            desktop.removeEventListener('change', onChange);
            if (this.sidebarOpen) document.documentElement.style.overflow = previousOverflow;
        },

        openDrawer() {
            if (this.desktop || this.sidebarOpen) return;
            previousOverflow = document.documentElement.style.overflow;
            document.documentElement.style.overflow = 'hidden';
            this.sidebarOpen = true;
            this.$nextTick(() => {
                if (this.sidebarOpen) this.$refs.closeButton.focus({ preventScroll: true });
            });
        },

        closeDrawer(restore = true) {
            if (!this.sidebarOpen) return;
            this.sidebarOpen = false;
            document.documentElement.style.overflow = previousOverflow;
            if (restore) {
                this.$nextTick(() => {
                    if (!this.desktop && !this.sidebarOpen) this.$refs.menuButton.focus({ preventScroll: true });
                });
            }
        },

        cycleFocus(event) {
            if (!this.sidebarOpen || this.desktop) return;
            const controls = [...this.$refs.drawer.querySelectorAll('a[href], button:not([disabled])')]
                .filter(item => item.tabIndex >= 0 && item.getClientRects().length);
            const first = controls[0];
            const last = controls[controls.length - 1];
            if (!first) return;
            if (!controls.includes(document.activeElement)
                || document.activeElement === (event.shiftKey ? first : last)) {
                event.preventDefault();
                (event.shiftKey ? last : first).focus();
            }
        },
    };
}
