import {test} from 'node:test';
import assert from 'node:assert/strict';
import {viraChart} from '../../Modules/Accounting/resources/assets/chart.js';

function model() {
    const data={
        revision:3, kinds:{asset:'دارایی'}, packs:{}, defaults:[],
        families:[{code:'party',name:'اشخاص'},{code:'bank',name:'بانک'}],
        accounts:[['1','دارایی','group',''],['11','نقد و بانک','parent','1'],['1102','بانک','leaf','11'],['1104','حساب دیگر','leaf','11']]
            .map(([code,name,level,parent])=>({code,name,level,parent,active:true,detail:'required',groups:['bank'],nature:'debit',center:'required'})),
        centers:[{code:'101',kind:'center',name:'دفتر'}],
        details:[{code:'01',name:'بانک ملت',groups:['bank']},{code:'02',name:'بانک ملی',groups:['bank']},{code:'P-000001',name:'شخص',groups:['party'],party:true}],
    };
    const m=viraChart(data,true);m.init();return m;
}

test('loads the book path, searches Persian numbers and respects family membership',()=>{
    const m=model();
    assert.equal(m.leaf.code,'1102');
    assert.equal(m.find('١١۰۲')[0].name,'بانک');
    assert.equal(m.options.length,2);
    m.column=3;m.columnQuery='ملی';assert.equal(m.filtered(3)[0].code,'02');
    m.pick('1104');assert.equal(m.column,-1);
    assert.ok(m.lineError('P-000001','101'));
    assert.ok(m.lineError('01',''));
    assert.equal(m.lineError('01','101'),'');
});
test('draft edit clones the record and does not change it on validation failure',()=>{
    const m=model();m.initForm('leaf',m.leaf);
    m.form.groups=[];assert.ok(m.validate('leaf',m.form,'1102'));
    assert.deepEqual(m.leaf.groups,['bank']);
    m.initForm('leaf');assert.equal(m.form.code,'1101');
    assert.ok(m.validate('leaf',{...m.form,name:'تازه',code:'9901'},''));
});
test('a stale version does not change local data or report success',async()=>{
    const m=model();m.$wire={saveChart:async()=>({error:'بازخوانی کنید'})};
    assert.equal(await m.persist('group',{}),false);
    assert.equal(m.revision,3);assert.equal(m.error,'بازخوانی کنید');assert.equal(m.busy,false);
});
test('the client adopts the returned server version and prevents concurrent saves',async()=>{
    const m=model();let finish;
    m.$wire={saveChart:()=>new Promise(resolve=>{finish=resolve})};
    const request=m.persist('defaults',{});
    assert.equal(await m.persist('defaults',{}),false);
    finish({state:{revision:4}});assert.ok(await request);
    assert.equal(m.revision,4);assert.equal(m.busy,false);
});
test('limits directory rendering without truncating searches or hiding selected detail',()=>{
    const m=model();
    m.details=Array.from({length:250},(_,i)=>({code:String(i+1),name:'نام '+(i+1),groups:['bank']}));
    m.navigate('details');
    assert.equal(m.displayedDetails.length,40);
    m.term='۲۵۰';
    assert.deepEqual(m.displayedDetails.map(d=>d.code),['250']);
    m.navigate('chart');m.pick('1102');
    assert.equal(m.displayedDetails.length,0);
    assert.equal(m.displayedOptions.length,40);
    m.chooseDetail('250');
    assert.equal(m.detail.code,'250');
    assert.ok(m.displayedOptions.some(d=>d.code==='250'));
    m.pick('1104');
    assert.equal(m.displayedOptions.length,40);
    assert.equal(m.lineError('','101'),'برای این معین، انتخاب تفصیلی الزامی است.');
});
