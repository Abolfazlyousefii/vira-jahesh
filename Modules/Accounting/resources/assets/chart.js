// All writes go through the book lock and chart revision in ChartWorkspace.
export function viraChart(state,canConfigure) {
    const normalize = value => String(value ?? '').replace(/[۰-۹٠-٩]/g, digit => String(digit.charCodeAt(0) & 15))
        .replace(/[يى]/g,'ی').replace(/ك/g,'ک').replace(/[\s\u200c]+/g,' ').trim();
    const match = (row, q) => normalize([row.code, row.name, row.extra].join(' ')).toLowerCase()
        .includes(normalize(q).toLowerCase());
    const byCode = (a,b) => a.code.localeCompare(b.code,'en',{numeric:true});
    const types = { group:'گروه حساب', parent:'حساب کل', leaf:'حساب معین', detail:'تفصیلی شناور',
        family:'گروه تفصیلی', center:'مرکز هزینه یا پروژه' };
    const rule = {off:'غیرفعال',optional:'اختیاری',required:'الزامی'};
    const signs = {debit:'بدهکار',credit:'بستانکار',both:'دوماهیتی'};
    return {
        ...state, types, signs, rule, canConfigure, busy:false, archived:false,
        tab:'chart', path:['','','',''], directoryLimit:40, optionsLimit:40, level:0, family:'all', filter:'all', term:'', query:'', cursor:0,
        column:-1, columnQuery:'',
        dialog:'', kind:'', editing:'', form:{groups:[],name:'',code:''}, error:'', notice:'', pack:'trade', timer:null, mapping:{},
        testDetail:'', testCenter:'', tested:false, backTo:null,
        get group(){return this.at(this.path[0])},
        get parent(){return this.at(this.path[1])},
        get leaf(){return this.at(this.path[2])},
        get detail(){return this.options.find(d=>d.code===this.path[3])},
        get options(){return this.leaf && this.leaf.detail!=='off' ? this.details.filter(d=>d.groups.some(g=>this.leaf.groups.includes(g))).sort(byCode) : []},
        get selected(){return [this.group, this.parent, this.leaf, this.detail]},
        get searchHits(){return this.find(this.query).slice(0,30)},
        get familyRows(){return this.details.filter(d=>(this.family==='all'||d.groups.includes(this.family))&&match(d,this.term)).sort(byCode)},
        get displayedDetails(){return this.tab==='details'?this.familyRows.slice(0,this.directoryLimit):[]},
        get displayedOptions(){return this.tab==='chart'?this.filtered(3).slice(0,this.optionsLimit):[]},
        chooseDetail(code){
            this.path[3]=code;
            const index=this.options.findIndex(d=>d.code===code);
            if(index>=this.optionsLimit)this.optionsLimit=(Math.floor(index/40)+1)*40;
        },
        get centerRows(){return this.centers.filter(c=>(this.filter==='all'||c.kind===this.filter)&&match(c,this.term)).sort(byCode)},
        get changed(){return this.defaults.some(d=>this.mapping[d.key]!==d.code)},
        get packRows(){return this.packs[this.pack]?.items.map(([parent,code,name])=>({parent,code,name}))||[]},
        get additions(){return this.packRows.filter(r=>!this.at(r.code)&&!this.accounts.some(a=>a.parent===r.parent&&normalize(a.name)===normalize(r.name)))},
        init(){
            this.restoreMap();
            const bank=this.defaults.find(d=>d.key==='bank')?.code||'1102';
            this.pick(this.accounts.find(a=>a.code===bank&&a.active)?.code||this.visibleLeaves[0]?.code||this.accounts[0]?.code);
        },
        get editableGroups(){return this.families.filter(f=>this.kind!=='detail'||f.code!=='party')},
        get availableGroups(){return this.leaf?.groups.filter(g=>g!=='party')||[]},
        get archiveCount(){return this.accounts.filter(a=>!a.active).length},
        get visibleLeaves(){return this.accounts.filter(a=>a.level==='leaf'&&a.active)},
        async persist(operation,data,original=''){
            if(!this.canConfigure||this.busy)return false;
            this.error='';this.busy=true;
            try {
                const result=await this.$wire.saveChart(operation,this.revision,JSON.parse(JSON.stringify(data)),original);
                if(!result?.state){
                    this.error=result?.error||'ذخیره انجام نشد. صفحه را بازخوانی کنید.';
                    return false;
                }
                Object.assign(this,result.state);
                this.restoreMap();
                return true;
            } catch {
                this.error='پاسخ ذخیره دریافت نشد. اتصال را بررسی و صفحه را بازخوانی کنید.';
                return false;
            } finally {this.busy=false}
        },
        at(code){return this.accounts.find(a=>a.code===code)},
        rows(i,parent=this.path[i-1]){
            if(i===3) return this.options;
            return this.accounts.filter(a=>(a.active||this.archived)&&a.level===['group','parent','leaf'][i]&&(i===0||a.parent===parent)).sort(byCode);
        },
        filtered(i){
            const rows=this.rows(i);
            return this.column===i && this.columnQuery ? rows.filter(r=>match(r,this.columnQuery)) : rows;
        },
        filterColumn(i){
            this.column=i;this.columnQuery='';
            this.$nextTick(()=>this.$root.querySelectorAll('.cl-filter input')[i].focus());
        },
        clearColumn(){
            this.column=-1;this.columnQuery='';
        },
        familyNames(groups){return this.families.filter(f=>groups?.includes(f.code)).map(f=>f.name).join('، ')},
        forDetail(d){return this.accounts.filter(x=>x.active&&x.level==='leaf'&&x.groups.some(g=>d.groups.includes(g)))},
        names(row){let s=[];for(let a=row; a; a=this.at(a.parent))s.unshift(a.name);return s.join(' / ')},
        find(q){
            if(!normalize(q))return [];
            return [...this.accounts.filter(a=>a.active||this.archived),...this.details.map(d=>({...d,level:'detail'})),...this.centers.map(c=>({...c,level:'center'}))]
                .filter(row=>match(row,q)).sort((a,b)=>Number(b.code===normalize(q))-Number(a.code===normalize(q))||byCode(a,b));
        },
        pick(code){
            const row=this.at(code);
            if(!row)return;
            this.clearColumn();
            const parent=this.at(row.parent);
            const group=row.level==='group'?row:row.level==='parent'?parent:this.at(parent.parent);
            const p=row.level==='group'?this.rows(1,group.code)[0]:row.level==='parent'?row:parent;
            const leaf=row.level==='leaf'?row:p?this.rows(2,p.code)[0]:null;
            this.path=[group.code,p?.code||'',leaf?.code||'',''];
            this.optionsLimit=40;
        },
        choose(i,row){
            this.clearColumn();
            if(i===3)this.chooseDetail(row.code);
            else this.pick(row.code);
            this.level=i===3||i===2&&this.leaf?.detail==='off'?i:i+1;
            this.$nextTick(()=>{
                this.$root.querySelectorAll('.cl-list').forEach((list,index)=>{
                    if(index>i)list.scrollTop=0;
                    if(index===i)list.querySelector('[aria-pressed=true]')?.scrollIntoView({block:'nearest'});
                });
            });
        },
        navigate(tab){
            this.clearColumn();
            this.error='';this.directoryLimit=40;this.tab=tab;this.query='';this.term='';this.filter='all';this.cursor=0;
        },
        visit(row){
            this.query='';this.cursor=0;
            if(row.level==='detail'||row.level==='center'){
                this.navigate(row.level==='detail'?'details':'centers');
                this.family='all';this.term=row.code;
            }else{
                this.navigate('chart');this.pick(row.code);
                this.level=['group','parent','leaf'].indexOf(row.level);
                this.$nextTick(()=>this.$root.querySelectorAll('.cl-list [aria-pressed=true]').forEach(x=>x.scrollIntoView({block:'nearest'})));
            }
        },
        pickResult(){if(this.searchHits[this.cursor])this.visit(this.searchHits[this.cursor])},
        step(delta){const n=this.searchHits.length;if(!n)return;this.cursor=(this.cursor+delta+n)%n;
            this.$nextTick(()=>this.$root.querySelector('.cl-results [aria-selected=true]')?.scrollIntoView({block:'nearest'}))},
        focusRow(event,delta){
            const current=event.target.closest('.cl-choice');
            if(!current)return;
            const next=delta===1?current.nextElementSibling:current.previousElementSibling;
            next?.focus();
        },
        restoreMap(){this.mapping=Object.fromEntries(this.defaults.map(d=>[d.key,d.code]))},
        compatible(role,a){
            return a.active && a.level==='leaf' && a.parent===role.parent && (a.nature===role.nature||a.nature==='both')
                && (role.family ? a.groups.includes(role.family) : a.detail!=='required')
                && (role.family!=='party'||a.detail==='required'&&a.groups.length===1);
        },
        allowedFor(key){return this.accounts.filter(a=>this.compatible(this.defaults.find(d=>d.key===key),a)).sort(byCode)},
        async saveMap(){
            if(await this.persist('defaults',this.mapping))this.message('حساب‌های پیش‌فرض ذخیره شدند.');
        },
        dataFor(kind){
            return ({detail:this.details,center:this.centers,family:this.families})[kind] || this.accounts;
        },
        get isAccount(){return ['group','parent','leaf'].includes(this.kind)},
        get parents(){return this.accounts.filter(a=>a.level===(this.kind==='leaf'?'parent':'group')).sort(byCode)},
        nextCode(kind,prefix){
            const list=this.dataFor(kind);
            for(let i=1;i<=list.length+1;i++){
                const code=prefix+String(i).padStart(kind==='leaf'?2:kind==='detail'?4:kind==='center'?3:1,'0');
                if(!list.some(r=>r.code===code))return code;
            }
        },
        initForm(kind,row=null){
            this.kind=kind;this.editing=row?.code||'';this.error='';
            const parent=(kind==='leaf'?this.parent:kind==='parent'?this.group:null)?.code||'';
            const groups=this.tab==='chart'?this.availableGroups:['all','party'].includes(this.family)?[]:[this.family];
            this.form=row?{...row,groups:[...(row.groups||[])]}:{
                level:kind,code:this.nextCode(kind,parent),name:'',parent,nature:this.at(parent)?.nature||'debit',detail:'off',center:'off',
                groups:kind==='detail'?[...groups]:[],kind:kind==='group'?'asset':this.filter==='project'?'project':'center',extra:''
            };
        },
        changeParent(code){
            this.form.parent=code;
            this.form.code=this.nextCode(this.kind,code);
            this.form.nature=this.at(code)?.nature||'debit';
        },
        validate(kind,row,original){
            if(!normalize(row.name))return 'نام را وارد کنید.';
            if(!/^[0-9]{1,16}$/.test(row.code) || /^0+$/.test(row.code))return 'کد باید عددی، غیرصفر و حداکثر ۱۶ رقم باشد.';
            const list=this.dataFor(kind);
            if(original&&row.code!==original)return 'کد ثبت‌شده قابل تغییر نیست.';
            if(list.some(x=>x.code!==original&&x.code===row.code))return 'این کد قبلاً استفاده شده است.';
            if(list.some(x=>x.code!==original&&(x.parent||'')===(row.parent||'')&&normalize(x.name)===normalize(row.name)))
                return 'این نام در همین فهرست تکراری است.';
            if(kind==='parent'||kind==='leaf'){
                if(this.at(row.parent)?.level!==(kind==='leaf'?'parent':'group'))return 'حساب بالادست را انتخاب کنید.';
                if(!row.code.startsWith(row.parent))return 'کد باید با کد حساب بالادست شروع شود.';
            }
            if(kind==='detail'||kind==='leaf'&&row.detail!=='off'){
                if(!row.groups.length||row.groups.some(g=>!this.families.some(f=>f.code===g)))return 'حداقل یک گروه تفصیلی انتخاب کنید.';
            }
            if(kind==='leaf'&&this.defaults.some(d=>d.code===original&&!this.compatible(d,row)))
                return 'این معین در حساب‌های پیش‌فرض استفاده شده است. ابتدا معین جایگزین انتخاب کنید.';
            return '';
        },
        async apply(){
            const kind=this.kind;
            const saved={...this.form,code:normalize(this.form.code),name:this.form.name.trim(),groups:[...(this.form.groups||[])]};
            if(kind==='leaf'&&saved.detail==='off')saved.groups=[];
            this.error=this.validate(kind,saved,this.editing);
            if(this.error||!await this.persist(kind,saved,this.editing))return false;
            this.term='';this.query='';this.clearColumn();
            if(this.isAccount){
                this.pick(saved.code);
                this.level=['group','parent','leaf'].indexOf(kind);
            }else if(kind==='detail'){
                if(this.tab==='chart'&&this.options.some(d=>d.code===saved.code)){
                    this.chooseDetail(saved.code);this.level=3;
                }else{
                    this.navigate('details');this.family=saved.groups.includes(this.family)?this.family:saved.groups[0];
                }
            }else if(kind==='family')this.family=saved.code;
            else this.filter=saved.kind;
            return true;
        },
        lineError(detail,center){
            const a=this.leaf;
            if(!a?.active)return 'یک حساب معین فعال انتخاب کنید.';
            if(!detail&&a.detail==='required')return 'برای این معین، انتخاب تفصیلی الزامی است.';
            if(detail&&!this.options.some(d=>d.code===detail))return 'این تفصیلی برای معین انتخاب‌شده مجاز نیست.';
            if(!center&&a.center==='required')return 'مرکز هزینه یا پروژه را انتخاب کنید.';
            if(center&&(a.center==='off'||!this.centers.some(c=>c.code===center)))return 'این مرکز هزینه یا پروژه مجاز نیست.';
            return '';
        },
        message(text){
            this.notice=text;
            clearTimeout(this.timer);
            this.timer=setTimeout(()=>this.notice='',3600);
        },
        show(mode){
            if(this.busy||(!this.canConfigure&&mode!=='test'))return;
            this.dialog=mode;this.error='';this.tested=false;
            this.backTo=document.activeElement;
            if(mode==='test'){if(!this.leaf?.active)this.pick(this.visibleLeaves[0]?.code);this.testDetail=this.detail?.code||'';this.testCenter=''}
            this.$nextTick(()=>{
                this.$refs.modal.showModal();
                this.$refs.modal.scrollTop=0;
                if(mode==='editor')this.$refs.name.focus();
            });
        },
        close(){if(!this.busy)this.$refs.modal.close()},
        openEditor(kind,row=null){
            this.initForm(kind,row);
            this.show('editor');
        },
        async submit(){
            if(this.busy)return;
            if(this.dialog==='test'){
                this.error=this.lineError(this.testDetail,this.testCenter);
                this.tested=!this.error;
                return;
            }
            if(this.dialog==='templates'){
                const added=this.additions;
                if(!added.length||!await this.persist('template',{key:this.pack}))return;
                this.pick(added[0].code);this.level=2;this.navigate('chart');
                this.message(added.length+' معین به ساختار حساب‌ها اضافه شد.');
            }else if(this.dialog==='archive'||this.dialog==='restore'){
                const code=this.leaf.code;
                if(!await this.persist(this.dialog,{code}))return;
                const restore=this.dialog==='restore';
                this.pick(restore?code:this.parent.code);
                this.message(restore?'حساب دوباره فعال شد.':'حساب بایگانی شد.');
            }else{
                if(!await this.apply())return;
                this.message(this.types[this.kind]+(this.editing?' ویرایش شد.':' ثبت شد.'));
            }
            this.close();
            this.$nextTick(()=>this.$root.querySelectorAll('.cl-list [aria-pressed=true]').forEach(x=>x.scrollIntoView({block:'nearest'})));
        }
    };
}
