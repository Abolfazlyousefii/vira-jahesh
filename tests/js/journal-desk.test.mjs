import { test } from 'node:test';
import assert from 'node:assert/strict';
import { groupJournalAmount, journalEditorUi } from '../../resources/js/journal-editor.js';

test('groups exact digits without rounding or hiding invalid input', () => {
    assert.equal(groupJournalAmount('۱۲۳۴۵۶۷'), '۱,۲۳۴,۵۶۷');
    assert.equal(groupJournalAmount('١٢٣٬٤٥٦'), '١٢٣,٤٥٦');
    assert.equal(groupJournalAmount('1000000000000'), '1,000,000,000,000');
    for (const raw of ['', '0', '-12', '12.3', '2e3', '۲ ریال']) assert.equal(groupJournalAmount(raw), raw);
});

test('desk shortcuts never post a document or run over a dialog', () => {
    const m=journalEditorUi();
    const actions=[];
    m.command=key=>actions.push(key);
    const press=(key,extra={})=>m.shortcut({key,preventDefault(){},...extra});
    press('F2');press('F4');press('Enter',{ctrlKey:true});press('Enter',{altKey:true});press('F9');
    m.isOpen=true;press('F2');press('F4');
    assert.deepEqual(actions,['save','copy','review','insert','ledger']);
});

test('typed and calculated amounts use the same Persian digits and keep the caret in place', () => {
    const m = journalEditorUi();
    const field = { value: '12,٣45,678', selectionStart: 4, setSelectionRange(start, end) { this.range = [start, end]; } };
    m.groupInput(field);
    assert.equal(field.value, '۱۲,۳۴۵,۶۷۸');
    assert.deepEqual(field.range, [4, 4]);
    field.value = '-123';
    m.groupInput(field);
    assert.equal(field.value, '-123');
});

test('Alt+B targets only the active empty line, including before totals refresh', () => {
    const m = journalEditorUi();
    const filled = [];
    let amount = '';
    m.active = 2;
    m.$wire = { balanceRow: index => filled.push(index) };
    m.row = () => ({querySelector: () => null, querySelectorAll: () => [{value: amount},{value:''}]});
    m.$root = {querySelector: () => null};
    m.$refs = {};
    m.command('balance');
    amount = '۱۰۰';
    m.command('balance');
    assert.deepEqual(filled, [2]);
});
