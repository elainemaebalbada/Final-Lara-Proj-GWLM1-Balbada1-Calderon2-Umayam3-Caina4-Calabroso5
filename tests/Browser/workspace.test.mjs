import test from 'node:test';
import assert from 'node:assert/strict';
import workspace from '../../resources/js/workspace.js';

function setup({
    storage = new Map(),
    scrollKey = 'aquora:sidebar-scroll:1',
    storageUnavailable = false,
} = {}) {
    let resize;
    const media = {
        matches: false,
        addEventListener(_, fn) { resize = fn; },
        removeEventListener(_, fn) { assert.equal(fn, resize); resize = undefined; },
    };
    globalThis.window = {
        matchMedia: () => media,
        get sessionStorage() {
            if (storageUnavailable) throw new Error('Storage unavailable');

            return {
                getItem: key => storage.get(key) ?? null,
                setItem: (key, value) => storage.set(key, value),
                removeItem: key => storage.delete(key),
            };
        },
    };
    globalThis.document = { documentElement: { style: { overflow: 'auto' } } };
    const button = () => ({
        tabIndex: 0, getClientRects: () => [1],
        focus() { document.activeElement = this; },
    });
    const controls = [button(), button(), button()];
    const refs = {
        drawer: { contains: el => controls.includes(el), querySelectorAll: () => controls },
        closeButton: controls[1], collapseButton: button(), menuButton: button(),
        sidebarNavigation: { scrollTop: 0, dataset: { scrollKey } },
    };
    const state = Object.assign(workspace(), { $refs: refs, $nextTick: fn => fn() });
    state.init();
    return { state, controls, refs, breakpoint(value) { media.matches = value; resize(); } };
}

test('opening and closing restores focus and original scroll setting', () => {
    const { state, refs } = setup();
    state.openDrawer();
    assert.equal(document.activeElement, refs.closeButton);
    assert.equal(document.documentElement.style.overflow, 'hidden');
    state.closeDrawer();
    assert.equal(document.activeElement, refs.menuButton);
    assert.equal(document.documentElement.style.overflow, 'auto');
    state.destroy();
});

test('Tab and Shift+Tab wrap at the edges of the mobile sidebar', () => {
    const { state, controls } = setup();
    state.openDrawer();
    controls[2].focus();
    let prevented = 0;
    const preventDefault = () => prevented++;
    state.cycleFocus({ shiftKey: false, preventDefault });
    assert.equal(document.activeElement, controls[0]);
    state.cycleFocus({ shiftKey: true, preventDefault });
    assert.equal(document.activeElement, controls[2]);
    state.closeDrawer();
    state.cycleFocus({ shiftKey: true, preventDefault });
    assert.equal(prevented, 2);
    state.destroy();
});

test('desktop resize releases scroll and keeps desktop collapse preference', () => {
    const { state, refs, breakpoint } = setup();
    state.sidebarCollapsed = true;
    state.openDrawer();
    breakpoint(true);
    assert.equal(state.sidebarOpen, false);
    assert.equal(document.activeElement, refs.collapseButton);
    assert.equal(document.documentElement.style.overflow, 'auto');
    assert.equal(state.sidebarCollapsed, true);
    state.openDrawer();
    assert.equal(state.sidebarOpen, false);
    state.destroy();
});

test('sidebar scroll position survives a new page in the same employee session', () => {
    const storage = new Map();

    const firstPage = setup({ storage });
    firstPage.refs.sidebarNavigation.scrollTop = 340;
    firstPage.state.rememberSidebarScroll();
    firstPage.state.destroy();

    const secondPage = setup({ storage });
    assert.equal(secondPage.refs.sidebarNavigation.scrollTop, 340);
    assert.equal(document.documentElement.style.overflow, 'auto');
    secondPage.state.destroy();
});

test('sidebar scroll is separate for each employee', () => {
    const storage = new Map([['aquora:sidebar-scroll:1', '280']]);

    const employee = setup({ storage, scrollKey: 'aquora:sidebar-scroll:2' });

    assert.equal(employee.refs.sidebarNavigation.scrollTop, 0);

    employee.refs.sidebarNavigation.scrollTop = 100;
    employee.state.rememberSidebarScroll();

    assert.equal(storage.get('aquora:sidebar-scroll:1'), '280');
    assert.equal(storage.get('aquora:sidebar-scroll:2'), '100');

    employee.state.destroy();
});

test('signing out clears the current employee scroll position', () => {
    const storage = new Map([['aquora:sidebar-scroll:1', '180']]);
    const { state, refs } = setup({ storage });

    state.clearSidebarScroll();

    refs.sidebarNavigation.scrollTop = 250;
    state.rememberSidebarScroll();

    assert.equal(storage.has('aquora:sidebar-scroll:1'), false);

    state.destroy();
});

test('invalid stored scroll values are ignored', () => {
    for (const value of ['invalid', '-20', 'Infinity', '']) {
        const storage = new Map([['aquora:sidebar-scroll:1', value]]);
        const { state, refs } = setup({ storage });

        assert.equal(refs.sidebarNavigation.scrollTop, 0);

        state.destroy();
    }
});

test('navigation and sign out still work when storage is unavailable', () => {
    const { state, refs } = setup({ storageUnavailable: true });

    assert.equal(refs.sidebarNavigation.scrollTop, 0);
    assert.doesNotThrow(() => state.rememberSidebarScroll());
    assert.doesNotThrow(() => state.clearSidebarScroll());

    state.openDrawer();
    assert.equal(state.sidebarOpen, true);

    state.closeDrawer();
    assert.equal(state.sidebarOpen, false);

    state.destroy();
});
