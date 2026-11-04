import {test} from 'node:test';
import assert from 'node:assert/strict';
import {load, sleep} from './_dom.mjs';

const {init} = await load('nok-vragenlijst');

const config = {
    settings: {skip_intro: true, allow_back: true},
    questions: [
        {id: 'q_bmi', type: 'bmi', text: 'BMI', validation: {min: 10, max: 80, error: 'Vul een geldig BMI in (10-80)'}},
        {id: 'q_ja', type: 'radio', text: 'Ja of nee', auto_advance: false,
            options: [{label: 'Ja', value: 'ja'}, {label: 'Nee', value: 'nee'}]},
        {id: 'q_auto', type: 'radio', text: 'Auto', options: [{label: 'Ja', value: 'ja'}, {label: 'Nee', value: 'nee'}]},
    ],
    results: [{id: 'r_x', title: 'Resultaat', condition: 'default', end_action: 'none'}],
};

function mount() {
    const box = document.createElement('div');
    box.className = 'nok-vragenlijst';
    box.innerHTML = '<script type="application/json"></script>';
    box.firstChild.textContent = JSON.stringify(config);
    document.body.appendChild(box);
    init([box]);
    const $ = s => box.querySelector(s);
    const type = (el, value) => {
        el.value = value;
        el.dispatchEvent(new Event('input', {bubbles: true}));
    };
    const blur = el => el.dispatchEvent(new Event('change', {bubbles: true}));
    return {box, $, type, blur, next: $('.nok-vragenlijst__next'), prev: $('.nok-vragenlijst__prev')};
}

const fillBmi = ({$, type}, h = '175', w = '125') => {
    type($('.nok-vragenlijst__bmi-height'), h);
    type($('.nok-vragenlijst__bmi-weight'), w);
};

const enter = el => {
    const event = new KeyboardEvent('keydown', {key: 'Enter', bubbles: true, cancelable: true});
    el.dispatchEvent(event);
    return event;
};

test('clearing a BMI field withdraws the answer', () => {
    const ui = mount();
    fillBmi(ui);
    assert.equal(ui.next.disabled, false);
    ui.type(ui.$('.nok-vragenlijst__bmi-weight'), '');
    assert.equal(ui.next.disabled, true);
});

test('switching to direct entry withdraws the answer', () => {
    const ui = mount();
    fillBmi(ui);
    ui.$('.nok-vragenlijst__bmi-toggle').click();
    assert.equal(ui.next.disabled, true);
});

test('Enter on an emptied field does not move on', () => {
    const ui = mount();
    fillBmi(ui);
    ui.type(ui.$('.nok-vragenlijst__bmi-weight'), '');
    enter(ui.$('.nok-vragenlijst__bmi-weight'));
    assert.ok(ui.$('.nok-vragenlijst__bmi-group'), 'still on the BMI question');
});

test('going back shows the stored BMI and keeps radio answers', () => {
    const ui = mount();
    fillBmi(ui);
    ui.next.click();
    ui.$('input[value="ja"]').click();
    ui.next.click();
    ui.prev.click();
    assert.equal(ui.$('input[value="ja"]').checked, true);
    assert.equal(ui.next.disabled, false);
    ui.prev.click();
    assert.equal(ui.$('.nok-vragenlijst__bmi-value').textContent, '40.8');
    assert.equal(ui.$('.nok-vragenlijst__bmi-result').hidden, false);
    assert.equal(ui.next.disabled, false);
});

test('an out-of-range BMI explains itself on leaving the field, not while typing', () => {
    const ui = mount();
    fillBmi(ui, '1.75', '92');
    const error = ui.$('.nok-vragenlijst__error');
    assert.equal(error.hidden, true);
    ui.blur(ui.$('.nok-vragenlijst__bmi-weight'));
    assert.equal(error.hidden, false);
    assert.match(error.textContent, /10-80/);
    fillBmi(ui);
    assert.equal(error.hidden, true);
});

test('Enter on an out-of-range BMI explains itself', () => {
    const ui = mount();
    fillBmi(ui, '1.75', '92');
    enter(ui.$('.nok-vragenlijst__bmi-weight'));
    assert.equal(ui.$('.nok-vragenlijst__error').hidden, false);
});

test('Enter inside the result screen is left alone', async () => {
    const ui = mount();
    fillBmi(ui);
    ui.next.click();
    ui.$('input[value="ja"]').click();
    ui.next.click();
    ui.$('input[value="ja"]').click();
    await sleep(300);
    const wizard = ui.$('.nok-vragenlijst__wizard');
    assert.equal(wizard.hidden, true);
    const field = document.createElement('input');
    wizard.nextElementSibling.appendChild(field);
    assert.equal(enter(field).defaultPrevented, false);
});

test('radio auto-advance still works', async () => {
    const ui = mount();
    fillBmi(ui);
    ui.next.click();
    ui.$('input[value="nee"]').click();
    ui.next.click();
    assert.ok(ui.$('input[name="q_auto"]'));
    ui.$('input[value="nee"]').click();
    await sleep(300);
    assert.equal(ui.$('.nok-vragenlijst__wizard').hidden, true);
});
