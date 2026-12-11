import test from 'node:test';
import assert from 'node:assert/strict';
import {productWorkspace} from '../../resources/js/product-workspace.js';

test('all filtered selection supports explicit exclusions without changing other rows',()=>{
    const ui=productWorkspace();
    ui.selectProduct(3,true);ui.selectProduct(7,true);ui.selectProduct(3,false);
    assert.deepEqual(ui.selection,[7]);
    ui.selectionAll=true;ui.selectProduct(12,false);ui.selectProduct(13,false);ui.selectProduct(12,true);
    assert.deepEqual(ui.excluded,[13]);
    const url=new URL(ui.catalogOutputUrl('http://127.0.0.1:8000/panel/catalog/output',{mode:'variants',search:'کابل'},'list'));
    assert.equal(url.searchParams.get('all'),'1');assert.equal(url.searchParams.get('excluded[]'),'13');assert.equal(url.searchParams.get('filters[search]'),'کابل');
});

test('search skips one character and serializes the newest value after a slow prior response',async()=>{
    const ui=productWorkspace();let release;const calls=[];
    const wire={set(key,value){calls.push(value);return calls.length===1?new Promise(resolve=>release=resolve):Promise.resolve();}};
    ui.catalogSearch('ک',wire,true);assert.deepEqual(calls,[]);
    const first=ui.catalogSearch('کابل',wire,true);
    ui.catalogSearch('چراغ',wire,true);assert.equal(ui.searching,true);release();await first;
    assert.deepEqual(calls,['کابل','چراغ']);assert.equal(ui.searching,false);assert.equal(ui.searchError,false);
});

test('failed search keeps a visible failure state instead of claiming no matches',async()=>{
    const ui=productWorkspace();await ui.catalogSearch('کالا',{set:()=>Promise.reject(new Error('Network'))},true);
    assert.equal(ui.searchError,true);assert.equal(ui.searching,false);
});

test('clearing filters also clears an input inside the nested toolbar scope', async () => {
    const ui = productWorkspace();
    const input = { value: 'چراغ' };
    const calls = [];
    ui.$refs = {};
    ui.$el = { closest: () => ({ querySelector: () => input }) };
    await ui.resetCatalogSearch({ set: async (key, value) => calls.push([key, value]) });
    assert.equal(input.value, '');
    assert.equal(ui.searchValue, '');
    assert.deepEqual(calls, [['search', '']]);
});


test('saving suppresses leave guard only for successful saves and restores it on validation failure',async()=>{
    const ui=productWorkspace();ui.dirty=true;
    await ui.saveCatalog({save:async()=>{}},'save');assert.equal(ui.dirty,true);assert.equal(ui.saving,false);
    await ui.saveCatalog({save:async()=>{assert.equal(ui.dirty,false);ui.saved=true;}},'save');assert.equal(ui.dirty,false);
    ui.dirty=true;await assert.rejects(ui.saveCatalog({save:async()=>{throw new Error('offline');}},'save'));assert.equal(ui.dirty,true);
});
