// Regression tests for the bug hunt findings BH-001 and BH-002.
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {load, sleep} from './_dom.mjs';

const {init} = await load('nok-vragenlijst');
const published = JSON.parse(readFileSync(new URL('./fixtures/inclusie-check.published.json', import.meta.url), 'utf8'));

function mount(config) {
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
    return {box, $, type};
}

const clickNext = ui => ui.$('.nok-vragenlijst__next').click();

test('bh001_number_the_rules_cannot_read_is_refused_with_a_message', () => {
    // type=number accepts these spellings, but the rules read plain decimals only. Letting one
    // through would fail every rule and silently give "niet in aanmerking".
    for (const value of ['3.5e1', '.5']) {
        const ui = mount(published);
        ui.$('.nok-vragenlijst__bmi-toggle').click();
        const direct = ui.$('.nok-vragenlijst__bmi-direct-input');
        ui.type(direct, value);
        assert.equal(ui.$('.nok-vragenlijst__next').disabled, true, value);
        direct.dispatchEvent(new window.KeyboardEvent('keydown', {key: 'Enter', bubbles: true, cancelable: true}));
        assert.equal(ui.$('.nok-vragenlijst__error').hidden, false, value);
        assert.match(ui.$('.nok-vragenlijst__error').textContent, /geldig nummer/, value);
    }
});

test('bh001_direct_bmi_entry_reaches_the_right_result', async () => {
    const ui = mount(published);
    ui.$('.nok-vragenlijst__bmi-toggle').click();
    ui.type(ui.$('.nok-vragenlijst__bmi-direct-input'), '35');
    assert.equal(ui.$('.nok-vragenlijst__next').disabled, false);
    clickNext(ui);
    for (const id of ['q_diabetes', 'q_bloeddruk', 'q_gewrichtsklachten', 'q_osas', 'q_andere_aandoening']) {
        ui.$(`input[name="${id}"][value="${id === 'q_diabetes' ? 'ja' : 'nee'}"]`).click();
        await sleep(0);
        clickNext(ui);
    }
    assert.equal(ui.$('.nok-vragenlijst__result-title')?.textContent,
        published.results.find(r => r.id === 'r_eligible').title,
        'BMI 35 with diabetes is eligible');
});

test('bh002_out_of_range_number_without_custom_message_still_explains_itself', () => {
    // The editor stores validation.error as undefined when left blank (QuestionEditor.js:238).
    const ui = mount({
        settings: {skip_intro: true},
        questions: [{id: 'q_n', type: 'number', label: 'Leeftijd', validation: {min: 18, max: 65}}],
        results: [{id: 'r_x', title: 'R', condition: 'default', end_action: 'none'}],
    });
    const input = ui.$('.nok-vragenlijst__input');
    ui.type(input, '12');
    assert.equal(ui.$('.nok-vragenlijst__next').disabled, true);
    input.dispatchEvent(new window.KeyboardEvent('keydown', {key: 'Enter', bubbles: true, cancelable: true}));
    const error = ui.$('.nok-vragenlijst__error');
    assert.equal(error.hidden, false, 'Next is disabled, so the patient must be told why');
    assert.match(error.textContent, /18.*65/);
});
