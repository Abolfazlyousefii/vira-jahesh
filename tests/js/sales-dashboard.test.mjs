import test from 'node:test';
import assert from 'node:assert/strict';
import { trendGroups, salesDashboardCharts } from '../../resources/js/sales-dashboard.js';
test('timeline reduction preserves every bucket and exact totals without truncation',()=>{
 const rows=Array.from({length:366},(_,i)=>({id:String(i),label:String(i),value:'9007199254740993'}));
 const result=trendGroups(rows);
 assert.ok(result.length<=12);
 assert.equal(result.reduce((s,r)=>s+BigInt(r.value),0n),366n*9007199254740993n);
 assert.equal(result.at(-1).id.split('|').at(-1),'365');
});
test('charts escape untrusted names, preserve exact tooltip text, and empty receipts do not fabricate slices',()=>{
 const html=salesDashboardCharts({mode:'sellers',rows:[{id:'x',label:'<img onerror=alert(1)>',value:'9007199254740993'}],horizontal:true,unit:'تومان'}).bars();
 assert.ok(!html.includes('<img '));assert.ok(html.includes('۹٬۰۰۷٬۱۹۹٬۲۵۴٬۷۴۰٬۹۹۳'));
 const empty=salesDashboardCharts({methods:[{id:'cash',name:'نقدی',value:'0'}]}).donut();
 assert.ok(!empty.includes('class="donut-segment"'));assert.ok(empty.includes('دریافتی برای این بازه ثبت نشده'));
});
