import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ledgerBrowser } from '../../resources/js/ledger-browser.js';

test('account finder normalizes digits, Arabic spelling and combines branch with text', () => {
    const finder = ledgerBrowser();
    finder.term = '۱١۰۲';
    assert.equal(finder.includes('1102 بانک', '1'), true);
    finder.group = '2';
    assert.equal(finder.includes('1102 بانک', '1'), false);
    finder.term = 'بدهی جاري';
    assert.equal(finder.includes('21 بدهی‌  جاری', '2'), true);
});

test('an ambiguous term focuses a result and never jumps to the first ledger', () => {
    const finder = ledgerBrowser();
    const events=[];
    const link=code=>({dataset:{code},offsetWidth:30,focus(){events.push('focus'+code)},click(){events.push('click'+code)}});
    const options = [link('1101'),link('1102')];
    finder.$refs = {chart:{querySelectorAll:()=>options}};
    finder.term='۱۱';finder.choose();
    finder.term='۱۱۰۲';finder.choose();
    assert.deepEqual(events,['focus1101','click1102']);
});
