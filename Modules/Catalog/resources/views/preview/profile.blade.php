<dialog x-ref="profile" class="vd-modal vd-profile" aria-labelledby="vd-profile-title" @click="if($event.target===$el)$el.close()">
    <div class="vd-drawer">
        <header class="vd-profile-head">
            <div class="vd-thumb"><template x-if="profile&&picture(profile)"><img :src="picture(profile)" alt=""></template><span x-text="profile?.name?.slice(0,1)" x-show="profile&&!picture(profile)"></span></div>
            <div><h2 id="vd-profile-title" x-text="profile?.name"></h2>
                <p><bdi dir="ltr" data-number-format="latin" x-text="focusCode||profile?.code"></bdi> · <span x-text="profile?.category||'بدون دسته'"></span> · <span x-text="profile?.brand||'بدون برند'"></span></p>
            </div>
            <button class="vd-icon" autofocus aria-label="بستن پروندهٔ کالا" @click="$refs.profile.close()"><i data-lucide="x"></i></button>
        </header>
        <div class="vd-tabs">
            <button x-show="profile?.kind==='variants'" :aria-pressed="pane==='variants'" @click="changePane('variants')">تنوع‌ها <span x-text="number(profile?.rows.length||0)"></span></button>
            <button :aria-pressed="pane==='stock'" @click="changePane('stock',focusCode)">موجودی انبارها</button>
            <button :aria-pressed="pane==='spec'" @click="changePane('spec',focusCode)">مشخصات</button>
        </div>
        <div class="vd-drawer-body" x-ref="drawerBody">
            <div class="vd-scope" x-show="subset.length && !focusCode">
                <span x-text="number(subset.length)+' تنوع منطبق با فیلترها'"></span>
                <button class="vd-link" @click="subset=[];find=''">همهٔ تنوع‌ها</button>
            </div>
            <div x-show="focusCode && profile?.kind==='variants'" class="vd-scope">
                <b data-number-format="latin" x-text="profileRows[0]?.options.join(' / ')"></b>
                <button class="vd-link" @click="focusCode='';subset=[];find=''">کل محصول</button>
            </div>
            <div x-show="pane!=='spec'" class="vd-scope">
                <span x-text="focusCode?'همین قلم':subset.length?'موجودی نتایج':profile?.kind==='variants'?'همهٔ تنوع‌ها':'موجودی کالا'"></span>
                <select x-model="scope" aria-label="محدودهٔ انبار در پرونده"><option value="">همهٔ انبارها</option><template x-for="(w,i) in warehouses"><option :value="String(i)" x-text="w"></option></template></select>
            </div>
            <div class="vd-totals" x-show="pane!=='spec'">
                <template x-for="metric in [['physical','فیزیکی'],['blocked','مسدود'],['reserved','رزرو فعال'],['free','آزاد']]">
                    <div :class="metric[0]==='free'&&totals.free?'vd-highlight':''">
                        <small x-text="metric[1]"></small><b x-text="number(totals[metric[0]])"></b>
                    </div>
                </template>
            </div>
            <section x-show="pane==='stock'">
                <p class="vd-formula">آزاد = فیزیکی − مسدود − رزرو فعال</p>
                <div class="vd-split"><h3>تفکیک موجودی</h3><span x-text="'واحد · '+profile?.unit"></span></div>
                <div class="vd-breakdown">
                    <div><span>انبار</span><span>فیزیکی</span><span>مسدود</span><span>رزرو</span><span>آزاد</span></div>
                    <template x-for="(w,i) in warehouses">
                        <div x-show="scope===''||String(i)===scope">
                            <button class="vd-link" @click="scope=String(i)" x-text="w"></button>
                            <template x-for="k in ['physical','blocked','reserved','free']"><span x-text="number(balance(profileRows,String(i))[k])"></span></template>
                        </div>
                    </template>
                </div>
                <button x-show="scope!==''" class="vd-link" @click="scope=''">بازگشت به همهٔ انبارها</button>
            </section>
            <section x-show="pane==='variants'">
                <div class="vd-search">
                    <i data-lucide="search"></i><input aria-label="جست‌وجو در تنوع‌ها" type="search" x-model.debounce.120ms="find" @input="profileLimit=20" placeholder="مدل، ویژگی یا کد تنوع…">
                    <small role="status" x-text="number(results.length)+' نتیجه'"></small>
                </div>
                <div class="vd-lines">
                    <div class="vd-vline"><span>تنوع و کد</span><span>قیمت (تومان)</span><span>آزاد</span><span>فروش</span></div>
                    <template x-for="row in results.slice(0,profileLimit)" :key="row.code">
                        <button class="vd-vline" @click="changePane('stock',row.code)">
                            <span><strong data-number-format="latin" dir="auto" x-text="row.options.join(' / ')||profile.name"></strong><small><bdi dir="ltr" data-number-format="latin" x-text="row.code"></bdi></small></span>
                            <bdi x-text="getPrice([row])"></bdi>
                            <b x-text="number(balance([row],scope).free)"></b>
                            <small x-text="profile.draft?'پیش‌نویس':row.sale&&profile.sale?'فعال':'متوقف'"></small>
                        </button>
                    </template>
                </div>
                <p class="vd-empty" x-show="!results.length">تنوعی با این مشخصات پیدا نشد.</p>
                <button x-show="results.length>profileLimit" class="vd-btn" @click="profileLimit+=20" x-text="'نمایش بیشتر · '+number(profileLimit)+' از '+number(results.length)"></button>
            </section>
            <section x-show="pane==='spec'">
                <template x-if="profile"><div class="vd-facts">
                    <template x-for="pair in [['واحد',profile.unit],['قیمت (تومان)',getPrice(profileRows)],['وضعیت',profile.draft?'پیش‌نویس':profile.sale&&profileRows.some(r=>r.sale)?'فروش فعال':'فروش متوقف'],['بارکد',profile.barcode],['کد سازنده',profile.mpn],['حداقل موجودی',number(profile.min)], [profile.spec,profile.value],['توضیحات',profile.description]].filter(x=>x[0]&&x[1])">
                        <div class="vd-split"><span x-text="pair[0]"></span><b data-number-format="latin" x-text="pair[1]"></b></div>
                    </template>
                </div></template>
            </section>
        </div>
        <footer class="vd-foot">
            <button class="vd-btn primary" @click="start(profile)"><i data-lucide="square-pen"></i>ویرایش کالا</button>
            <button class="vd-btn" @click="start(profile,true)"><i data-lucide="copy-plus"></i>ساخت کالای مشابه</button>
        </footer>
    </div>
</dialog>
