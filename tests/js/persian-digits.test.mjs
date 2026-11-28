import test from 'node:test';
import assert from 'node:assert/strict';
import { toPersianDigits } from '../../resources/js/persian-digits.js';

test('converts Western digits to Persian digits in visible text', () => {
    assert.equal(toPersianDigits('45,820,000 تومان'), '۴۵,۸۲۰,۰۰۰ تومان');
});

test('normalizes Arabic-Indic digits to Persian digits', () => {
    assert.equal(toPersianDigits('١٢٣٤٥٦٧٨٩٠'), '۱۲۳۴۵۶۷۸۹۰');
});

test('leaves existing Persian digits and non-numeric text unchanged', () => {
    assert.equal(toPersianDigits('۱۲۳ ویرا'), '۱۲۳ ویرا');
    assert.equal(toPersianDigits('VIRA'), 'VIRA');
});

test('converts mixed digit systems without changing separators', () => {
    assert.equal(toPersianDigits('1405/٠٩/07'), '۱۴۰۵/۰۹/۰۷');
});
