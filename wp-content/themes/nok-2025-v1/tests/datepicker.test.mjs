// West of UTC, where date-only strings parsed as UTC land on the previous day.
process.env.TZ = 'America/Curacao';

const {test} = await import('node:test');
const {default: assert} = await import('node:assert/strict');
const {load} = await import('./_dom.mjs');
const {init} = await load('nok-datepicker');

function picker(value) {
    const trigger = document.createElement('button');
    trigger.dataset.datepicker = '';
    trigger.dataset.mode = 'month';
    trigger.dataset.value = value;
    document.body.appendChild(trigger);
    const before = new Set(document.querySelectorAll('[class$="__title"]'));
    init([trigger]);
    const title = [...document.querySelectorAll('[class$="__title"]')].find(t => !before.has(t));
    let popup = title;
    while (popup && !popup.querySelector('[class*="__calendar"]')) popup = popup.parentElement;
    return {trigger, title, popup, next: popup.querySelector('[class*="__nav--next"]')};
}

test('next month from the 30th of January is February', () => {
    const {title, next} = picker('2027-01-30');
    next.click();
    assert.match(title.textContent, /februari/i);
});

test('a date-only value stays on its own month west of UTC', () => {
    const {title, next} = picker('2027-01-01');
    next.click();
    assert.match(title.textContent, /februari/i);
});

test('clicking a day selects that calendar day, not the day before', () => {
    const {trigger, popup, next} = picker('2027-04-15');
    next.click();
    next.click();
    let picked = null;
    trigger.addEventListener('datepicker:change', e => { picked = e.detail.date; });
    popup.querySelector('[data-date="2027-06-01"]').click();
    assert.deepEqual([picked.getFullYear(), picked.getMonth(), picked.getDate()], [2027, 5, 1]);
});
