import test from 'node:test';
import assert from 'node:assert/strict';
import { pasteQuantities, quantity, createVariantDraft, invoiceComposer } from '../../resources/js/invoice-composer-v3.js';

test('dialog close respects reduced motion and prevents duplicate closing', async () => {
    const previousWindow = globalThis.window;
    let animated = 0, closed = 0;
    const dialog = { open: true, dataset: {}, classList: { contains: () => true },
        animate: () => { animated++; return { finished: Promise.resolve() }; },
        close: () => { closed++; dialog.open = false; }, getAnimations: () => [] };
    try {
        globalThis.window = { matchMedia: () => ({ matches: false }) };
        const composer = invoiceComposer();
        await Promise.all([composer.close(dialog), composer.close(dialog)]);
        assert.equal(animated, 1); assert.equal(closed, 1);
        dialog.open = true;
        globalThis.window.matchMedia = () => ({ matches: true });
        await composer.close(dialog);
        assert.equal(animated, 1); assert.equal(closed, 2);
        assert.equal(dialog.dataset.closing, undefined);
    } finally { globalThis.window = previousWindow; }
});

const rows = Array.from({length:80}, (_,i)=>({id:i+1,sku:`100${i+1}`,name:`گارد ${i}`,size:`مدل ${i}`,color:i%2?'آبی':'قرمز',stock:10,price:100001,options:{}}));
test('paste is atomic, normalizes digits, preserves unmentioned selections and rejects every invalid row',()=>{
    const draft = {3:5};
    assert.deepEqual(pasteQuantities('۱۰۰۱\t۲\n1002\t3',rows,draft), {1:2,2:3,3:5});
    for (const input of ['1001\t2\n999\t3','1001\t2\n1001\t3','1001\t11','1001\t-1','1001\t1.5','1001\tx']) {
        assert.throws(()=>pasteQuantities(input,rows,draft),/ردیف/); assert.deepEqual(draft,{3:5});
    }
    assert.equal(quantity('',10),0);
});
test('all filtered rows are selected, selections survive filters and hidden invalid input blocks totals',()=>{
    const draft = createVariantDraft({},rows,{});
    draft.color='آبی'; draft.selectResults(); assert.equal(draft.totals.count,40);
    draft.color='قرمز'; assert.equal(draft.totals.units,40); assert.equal(draft.visible.length,40);
    draft.quantities[2]='x'; assert.equal(draft.totals.invalid,true);
    draft.clear(); assert.equal(draft.totals.count,0);
});
