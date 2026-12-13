import assert from 'node:assert/strict';
import test from 'node:test';
import { validationMessage } from '../../resources/js/persian-form-validation.js';

const field = (type, validity, extra = {}) => ({ type, validity, dataset: {}, ...extra });

test('required text, selection and checkbox have distinct Persian messages', () => {
    assert.equal(validationMessage(field('text', { valueMissing: true })), 'این فیلد را تکمیل کنید.');
    assert.equal(validationMessage(field('select-one', { valueMissing: true })), 'یک گزینه را انتخاب کنید.');
    assert.equal(validationMessage(field('checkbox', { valueMissing: true })), 'برای ادامه، این گزینه را تأیید کنید.');
    assert.equal(validationMessage(field('text', { valueMissing: true }, { dataset: { requiredMessage: 'عنوان جلسه را وارد کنید.' } })), 'عنوان جلسه را وارد کنید.');
});

test('browser validity is used without copying its English text', () => {
    assert.equal(validationMessage(field('email', { typeMismatch: true })), 'یک نشانی ایمیل معتبر وارد کنید.');
    assert.equal(validationMessage(field('url', { typeMismatch: true })), 'یک نشانی وب معتبر وارد کنید.');
    assert.equal(validationMessage(field('number', { rangeOverflow: true })), 'مقدار واردشده بیشتر از حد مجاز است.');
    assert.equal(validationMessage(field('text', { customError: true }, { validationMessage: 'Invalid input.' })), 'مقدار واردشده معتبر نیست.');
    assert.equal(validationMessage(field('text', { customError: true }, { validationMessage: 'این کد معتبر نیست.' })), 'این کد معتبر نیست.');
});
