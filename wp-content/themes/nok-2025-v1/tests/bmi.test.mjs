import {test} from 'node:test';
import assert from 'node:assert/strict';
import {load} from './_dom.mjs';

const {classify, checkTreatmentEligibility} = await load('nok-bmi-calculator');

test('BMI bands are half-open: a boundary value belongs to the higher class', () => {
    const table = [[18.4, 0], [18.5, 1], [24.9, 1], [25, 2], [29.9, 2], [30, 3], [34.9, 3], [35, 4], [39.9, 4], [40, 5], [55, 5]];
    for (const [bmi, index] of table) {
        assert.equal(classify(bmi).index, index, `BMI ${bmi}`);
    }
});

test('class and eligibility agree at exactly 35', () => {
    assert.equal(classify(35).index, 4);
    assert.equal(checkTreatmentEligibility(35).regular, true);
});
