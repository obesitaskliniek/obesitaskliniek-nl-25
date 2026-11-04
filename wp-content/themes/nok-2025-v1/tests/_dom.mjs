// Minimal browser globals so theme modules can be imported under node:test.
import {JSDOM} from 'jsdom';

const dom = new JSDOM('<!doctype html><body></body>', {pretendToBeVisual: true});
const w = dom.window;
Object.assign(globalThis, {
    window: w,
    document: w.document,
    HTMLElement: w.HTMLElement,
    Event: w.Event,
    CustomEvent: w.CustomEvent,
    AbortController: w.AbortController,
    KeyboardEvent: w.KeyboardEvent,
    MutationObserver: w.MutationObserver,
    CSS: {escape: s => s, supports: () => false},
    requestAnimationFrame: f => setTimeout(f, 0),
});

// .min.mjs is what anonymous visitors get: NOK_TEST_MIN=1 runs the same tests against it.
const ext = process.env.NOK_TEST_MIN ? '.min.mjs' : '.mjs';
export const load = name => import(new URL(`../assets/js/${name}${ext}`, import.meta.url));
export const sleep = ms => new Promise(r => setTimeout(r, ms));
