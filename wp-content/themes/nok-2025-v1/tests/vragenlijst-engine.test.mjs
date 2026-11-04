import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {load} from './_dom.mjs';

const {evaluateRule, VragenlijstEngine} = await load('nok-vragenlijst');
const published = JSON.parse(readFileSync(new URL('./fixtures/inclusie-check.published.json', import.meta.url)));

const leaf = (op, value) => ({question: 'q', op, value});

function outcome(config, bmi, comorbidity) {
    const engine = new VragenlijstEngine(config);
    engine.start();
    engine.setAnswer('q_bmi', String(bmi));
    let step = engine.next();
    while (step.type === 'question') {
        engine.setAnswer(step.question.id, comorbidity && step.question.id === 'q_diabetes' ? 'ja' : 'nee');
        step = engine.next();
    }
    return step.result?.id;
}

test('an empty rule group matches nobody', () => {
    assert.equal(evaluateRule({match: 'all', rules: []}, {}), false);
    assert.equal(evaluateRule({match: 'any', rules: []}, {}), false);
});

test('a rule without a comparison value never matches', () => {
    for (const value of ['', ' ', null, undefined]) {
        for (const op of ['==', '!=', '>=', '<=', '>', '<']) {
            assert.equal(evaluateRule(leaf(op, value), {q: '20'}), false, `${op} ${JSON.stringify(value)}`);
        }
    }
    assert.equal(evaluateRule(leaf('==', ''), {q: false}), false);
});

test('a blank rule leaf never matches', () => {
    assert.equal(evaluateRule({question: '', op: '<', value: '35'}, {q: '30'}), false);
});

test('ordering compares numbers only and accepts a Dutch decimal comma', () => {
    assert.equal(evaluateRule(leaf('>=', '27,5'), {q: '100'}), true);
    assert.equal(evaluateRule(leaf('>=', '27,5'), {q: '9.5'}), false);
    assert.equal(evaluateRule(leaf('>=', 35), {q: 'abc'}), false);
    assert.equal(evaluateRule(leaf('>=', 35), {q: '35plus'}), false);
    assert.equal(evaluateRule(leaf('>=', 40), {q: '1e5'}), false);
    assert.equal(evaluateRule(leaf('>=', 35), {q: '35'}), true);
    assert.equal(evaluateRule(leaf('<', '35'), {q: 34.9}), true);
});

test('equality still works for text and booleans', () => {
    assert.equal(evaluateRule(leaf('==', 'ja'), {q: 'ja'}), true);
    assert.equal(evaluateRule(leaf('!=', 'ja'), {q: 'nee'}), true);
    assert.equal(evaluateRule(leaf('==', 'true'), {q: true}), true);
    assert.equal(evaluateRule(leaf('==', 1), {q: true}), true);
    assert.equal(evaluateRule(leaf('!=', 'ja'), {}), false);
});

test('a null condition falls through to the default result', () => {
    const engine = new VragenlijstEngine({
        questions: [],
        results: [{id: 'r_a', condition: null}, {id: 'r_b', condition: 'default'}],
    });
    assert.equal(engine.getResult().id, 'r_b');
});

test('a required checkbox has to be ticked', () => {
    const engine = new VragenlijstEngine({questions: [{id: 'c', type: 'checkbox'}], results: []});
    engine.start();
    engine.setAnswer('c', false);
    assert.equal(engine.canAdvance(), false);
    engine.setAnswer('c', true);
    assert.equal(engine.canAdvance(), true);
});

test('published inclusie-check outcomes stay the same', () => {
    const table = [
        [26.9, false, 'r_not_eligible'],
        [27, false, 'r_not_eligible'],
        [30, false, 'r_nokclinics'],
        [30, true, 'r_nokclinics'],
        [34.9, true, 'r_nokclinics'],
        [35, false, 'r_nokclinics'],
        [35, true, 'r_eligible'],
        [39.9, false, 'r_nokclinics'],
        [40, false, 'r_eligible'],
        [40, true, 'r_eligible'],
    ];
    for (const [bmi, comorbidity, expected] of table) {
        assert.equal(outcome(published, bmi, comorbidity), expected, `BMI ${bmi}, comorbidity ${comorbidity}`);
    }
});

// Open clinical item: see plan-hardening-queue.md, Q0. When the published rule is
// corrected, update the fixture and move BMI 27-29.9 with comorbidity into the table above.
test('Q0: published rule sends BMI 28 with comorbidity to not-eligible; the completed rule does not', () => {
    assert.equal(outcome(published, 28, true), 'r_not_eligible');

    const completed = structuredClone(published);
    const clinics = completed.results.find(r => r.id === 'r_nokclinics');
    const blank = clinics.condition.rules[0].rules.find(r => r.question === '');
    assert.ok(blank, 'blank leaf no longer in fixture: this test can go');
    blank.question = 'q_bmi';
    assert.equal(outcome(completed, 28, true), 'r_nokclinics');
    assert.equal(outcome(completed, 28, false), 'r_not_eligible');
});
