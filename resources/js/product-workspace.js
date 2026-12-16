import { commerceDialog } from './commerce-dialogs.js';

export function productWorkspace() {
    let timer;
    let pending = false;
    let latest = '';
    const observers = [];
    let clickGuard;
    let unloadGuard;
    let positionGuard;
    let copyTimer;
    const imageDialog = commerceDialog();
    return {
        searchValue: '',
        copiedCode: null,
        copyFeedback: '',
        imagePreview: null,
        async copyProductCode(code) {
            clearTimeout(copyTimer);
            try {
                await navigator.clipboard.writeText(String(code));
                this.copiedCode = code;
                this.copyFeedback = 'کد کالا کپی شد.';
            } catch {
                this.copyFeedback = 'کپی خودکار ممکن نیست؛ کد را انتخاب و کپی کنید.';
            }
            copyTimer = setTimeout(() => { this.copiedCode = null; this.copyFeedback = ''; }, 2500);
        },
        showProductImage(image) {
            if (!image?.url) return;
            const url = new URL(image.url, window.location.href);
            if (url.origin !== window.location.origin) return;
            this.imagePreview = { url: url.pathname + url.search, name: image.name };
            this.$nextTick(() => imageDialog.open(this.$refs.productImage));
        },
        closeProductImage() {
            this.imagePreview = null;
            imageDialog.restore();
        },
        resetCatalogSearch(wire) {
            const input = this.$refs.catalogSearchInput
                ?? this.$el.closest('.cp')?.querySelector('[data-catalog-search]');
            if (input) input.value = '';
            return this.catalogSearch('', wire, true);
        },
        dirty: false,
        saving: false,
        saved: false,
        async saveCatalog(wire, method) {
            const dirty=this.dirty; this.dirty=false; this.saved=false; this.saving=true;
            try { await wire[method](); } finally { this.saving=false; if(!this.saved)this.dirty=dirty; }
        },
        selection: [],
        unpricedCount(rows) {
            return Object.values(rows).filter(row => String(row.price_toman ?? '').trim() === '').length.toLocaleString('fa-IR');
        },
        selectionAll: false,
        excluded: [],
        columns: ['ids','variants','price','stock'],
        searching: false,
        shortSearch: false,
        searchError: false,
        selectProduct(id, checked) {
            if(this.selectionAll) this.excluded = checked ? this.excluded.filter(x=>x!==id) : [...new Set([...this.excluded,id])];
            else this.selection = checked ? [...new Set([...this.selection,id])] : this.selection.filter(x=>x!==id);
        },
        nextVariantInput(event) {
            if(!event.target.matches('input:not([type=checkbox])'))return;
            const row = event.target.closest('.vc-price-item');
            const next = row?.nextElementSibling?.querySelector('.vd-price-row > input[type=text]');
            if(next){next.focus();next.select();}
        },
        currentCatalogFilters(wire) {
            return {search:wire.search,category:wire.categoryFilter,brand:wire.brand,kind:wire.kindFilter,sort:wire.sortBy,mode:wire.mode,warehouse:wire.warehouse,stock:wire.stock,min:wire.minPrice,max:wire.maxPrice,lifecycle:wire.lifecycle,sale:wire.saleFilter,image:wire.imageFilter,price:wire.statusFilter==='without_price'?'without':''};
        },
        catalogOutputUrl(base, filters, output) {
            const url = new URL(base);
            for(const [key,value] of Object.entries(filters)) url.searchParams.set(`filters[${key}]`,value);
            url.searchParams.set('output',output);
            url.searchParams.set('all',this.selectionAll?'1':'0');
            this.selection.forEach(id=>url.searchParams.append('selected[]',id));
            this.excluded.forEach(id=>url.searchParams.append('excluded[]',id));
            return url.toString();
        },
        async restoreCatalogPosition() {
            if(!this.$el.querySelector('#catalog-rows')) return;
            const canonical=()=>{
                const u=new URL(location.href);
                for(const [k,v] of [...u.searchParams]) if(!v || (k==='mode'&&v==='products') || (k==='sortBy'&&v==='newest') || (k==='lifecycle'&&v==='active'))u.searchParams.delete(k);
                u.searchParams.sort();return 'vira:catalog:position:'+u.pathname+u.search;
            };
            let y=0;
            try{y=Number(sessionStorage.getItem(canonical())||0);}catch{}
            if(y>0) {
                for(let i=0;i<40 && document.documentElement.scrollHeight < y+innerHeight;i++) {
                    const button=this.$el.querySelector('[data-catalog-footer] button');
                    if(!button || getComputedStyle(button).display==='none' || button.disabled)break;
                    try{await this.$wire.loadMore();await new Promise(resolve=>requestAnimationFrame(resolve));}catch{break;}
                }
                window.scrollTo({top:y,behavior:'instant'});
            }
            positionGuard=()=>{try{sessionStorage.setItem(canonical(),String(Math.round(window.scrollY)));}catch{}};
            window.addEventListener('scroll',positionGuard,{passive:true});
        },
        init() {
            clickGuard = event => {
                const link = event.target.closest('a[href]');
                if (!this.dirty || !link || link.target === '_blank' || link.hasAttribute('download') || event.ctrlKey || event.metaKey) return;
                if (!window.confirm('تغییرات ذخیره نشده‌اند. از این صفحه خارج می‌شوید؟')) {
                    event.preventDefault(); event.stopImmediatePropagation();
                } else this.dirty = false;
            };
            unloadGuard = event => { if(this.dirty) { event.preventDefault(); event.returnValue = ''; } };
            this.$nextTick?.(()=>this.restoreCatalogPosition());
            document.addEventListener('click',clickGuard,true);
            window.addEventListener('beforeunload',unloadGuard);
        },
        catalogSearch(value, wire, immediate = false) {
            clearTimeout(timer);
            this.searchValue = value;
            latest = value.trim();
            this.shortSearch = latest.length === 1;
            this.searchError = false;
            if(this.shortSearch) return;
            const run = async () => {
                if(pending) return;
                pending = true; this.searching = true;
                try {
                    let sent;
                    do { sent = latest; await wire.set('search',sent); } while(sent !== latest && latest.length !== 1);
                } catch { this.searchError = true; }
                finally { pending = false; this.searching = false; this.selection = []; }
            };
            if(immediate) return run(); else timer = setTimeout(run,300);
        },
        observeCatalog(element, canLoad, load) {
            if(typeof IntersectionObserver === 'undefined') return;
            const observer = new IntersectionObserver(entries => {
                if(element.isConnected && entries.some(e=>e.isIntersecting) && canLoad()) load();
            },{rootMargin:'250px'});
            observer.observe(element); observers.push(observer);
        },
        destroy() {
            clearTimeout(timer); clearTimeout(copyTimer); imageDialog.restore(); observers.forEach(o=>o.disconnect());
            document.removeEventListener('click',clickGuard,true);
            window.removeEventListener('beforeunload',unloadGuard);
            window.removeEventListener('scroll',positionGuard);
        },
    };
}
