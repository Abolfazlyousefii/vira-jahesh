import test from 'node:test';
import assert from 'node:assert/strict';
import { createInvoiceArchive } from '../../resources/js/invoice-archive.js';

test('invoice scrolling refuses overlapping requests and recovers after failure', async () => {
 let finish, calls = 0;
 const list = createInvoiceArchive({loadMoreInvoices:()=>{calls++;return new Promise(resolve=>{finish=resolve;});}});
 const pending=list.load();
 await list.load();
 assert.equal(calls,1);
 assert.equal(list.loading,true);
 finish();await pending;
 assert.equal(list.loading,false);
 const retry = createInvoiceArchive({loadMoreInvoices:async()=>{if(calls++===1)throw new Error('offline');}});
 await retry.load();assert.equal(retry.failed,true);
 await retry.load();assert.equal(retry.failed,false);
 retry.destroy();await retry.load();assert.equal(calls,3);
});
