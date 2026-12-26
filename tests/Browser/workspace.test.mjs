import test from 'node:test';
import assert from 'node:assert/strict';
import workspace from '../../resources/js/workspace.js';

function setup() {
    let resize;
    const media = {
        matches: false,
        addEventListener(_, fn) { resize = fn; },
        removeEventListener(_, fn) { assert.equal(fn, resize); resize = undefined; },
    };
    globalThis.window = { matchMedia: () => media };
    globalThis.document = { documentElement: { style: { overflow: 'auto' } } };
    const button = () => ({
        tabIndex: 0, getClientRects: () => [1],
        focus() { document.activeElement = this; },
    });
    const controls = [button(), button(), button()];
    const refs = {
        drawer: { contains: el => controls.includes(el), querySelectorAll: () => controls },
        closeButton: controls[1], collapseButton: button(), menuButton: button(),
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
