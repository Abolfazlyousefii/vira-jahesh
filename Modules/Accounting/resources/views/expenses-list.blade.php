@use('Modules\Accounting\Actions\ExpenseBook')
@if(!$years->count())
    <div class="tr-card tr-empty"><span class="tr-mark"><i data-lucide="calendar-days"></i></span><h2>سال مالی تعریف نشده است</h2><p>برای ثبت هزینه، ابتدا باید سال مالی در دفتر حسابداری باز شود.</p></div>
@else
    @if(in_array($tab,['expenses','pending']))
    <section class="tr-card ex-summary" aria-label="خلاصهٔ هزینه‌ها">
        <div class="tr-totals">
            @foreach([['receipt-text','جمع برگه‌های قطعی سال',$stats->cost??0,''],['clock','ماندهٔ پرداختنی این برگه‌ها',$stats->unpaid??0,'tr-terminal'],['wallet','تنخواه قابل‌خرج اکنون',$funds->whereNull('closed_at')->sum('available'),'tr-bank']] as [$icon,$label,$sum,$tone])
                <div class="tr-kpi {{ $tone }}"><span class="tr-mark"><i data-lucide="{{ $icon }}"></i></span>
                    <div><span>{{ $label }}</span><strong><bdi>{{ $money($sum) }}</bdi> <small>تومان</small></strong></div>
                </div>
            @endforeach
        </div>
        @if($liquidity || $issued!==null)
        <details class="ex-liquidity">
            <summary><i data-lucide="chart-no-axes-combined"></i>وضعیت نقدینگی و چک‌ها<i data-lucide="chevron-down"></i></summary>
            <div class="ex-values">
                @foreach($liquidity as $key=>$total)
                    <div><small>{{ ['cash'=>'صندوق','bank'=>'بانک','terminal'=>'کارت‌خوان'][$key] }} · سال انتخابی</small><bdi>{{ $money($total) }} تومان</bdi></div>
                @endforeach
                @if($issued!==null)<div><small>چک‌های تجاری صادرشده و باز · همهٔ سال‌ها</small><bdi>{{ $money($issued) }} تومان</bdi></div>@endif
            </div>
            <p class="tr-help">ارقام خزانه از دفتر قطعی خوانده می‌شوند. ماندهٔ کارت‌خوان و تعهد چک‌ها جدا نمایش داده می‌شوند.</p>
        </details>
        @endif
    </section>
    @endif
    <section class="tr-card tr-register">
        <div class="tr-section">
            <div class="tr-tabs" role="group" aria-label="بخش هزینه و تنخواه">
                @foreach($tabs as $id=>$name)
                    <button wire:click="switchTab('{{ $id }}')" aria-pressed="{{ $tab===$id?'true':'false' }}">{{ $name }}@if($id==='pending')<b class="ex-count">{{ $stats->pending }}</b>@endif</button>
                @endforeach
            </div>
            <small wire:loading.delay role="status">در حال به‌روزرسانی…</small>
            <small>{{ $rows?$rows->total().' برگه':($tab==='funds'?'همهٔ سال‌های مالی':'معین‌های هزینه') }}</small>
        </div>
        @if($rows)
            @if($movement)
                <div class="tr-sum"><strong>گردش {{ $funds[$movement]->name }}</strong><span>همهٔ سال‌ها</span><span>ماندهٔ دفتر <bdi>{{ $money($funds[$movement]->balance) }}</bdi> تومان</span></div>
            @endif
            <div class="tr-filters">
                <label class="tr-search"><i data-lucide="search"></i><input aria-label="جست‌وجوی برگه" type="search" wire:model.live.debounce.350ms="q" placeholder="شماره، عنوان، شخص یا کد پیگیری"></label>
                @if($tab!=='pending')
                    <select aria-label="وضعیت برگه" wire:model.live="status"><option value="">همهٔ وضعیت‌ها</option>@foreach($states as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
                    @unless($movement)<option value="unpaid">دارای مانده</option>@endunless</select>
                @endif
                <select aria-label="روش پرداخت" wire:model.live="method"><option value="">همهٔ روش‌ها</option>@foreach($methods as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select>
            </div>
            @if($rows->count())
            <table class="tr-table">
                <thead><tr><th>شماره و تاریخ</th><th>عنوان و دسته</th><th>طرف‌حساب</th><th>روش</th><th>مبلغ (تومان)</th><th>وضعیت</th><th>عملیات</th></tr></thead>
                <tbody>
                @foreach($rows as $e)
                    <tr wire:key="exp-row-{{ $e->id }}">
                        <td><bdi dir="ltr">{{ ExpenseBook::number($e->id) }}</bdi><small><bdi dir="ltr">{{ $date($e->date) }}</bdi></small></td>
                        <td><strong>{{ $e->title }}</strong><small>{{ $e->category_name?:$kinds[$e->kind] }}</small></td>
                        <td>{{ $e->party_name??'—' }}<small>{{ $e->author }}</small></td>
                        <td>{{ $methods[$e->method] }}@if($e->fund_id)<small>{{ $funds[$e->fund_id]->name }}</small>@endif</td>
                        <td><bdi class="ex-num">{{ $money($e->amount) }}</bdi>@if($e->remaining)<small>مانده {{ $money($e->remaining) }}</small>@endif</td>
                        <td><span class="ex-badge {{ $e->status }}">{{ $states[$e->status] }}</span>@if($e->method==='due' && $e->status==='posted' && !$e->remaining)<small>پرداخت متصل شد</small>@endif</td>
                        <td><button class="tr-link" wire:click="show({{ $e->id }})" aria-label="مشاهدهٔ برگه {{ $e->id }}">{{ $e->status==='pending' && $post?'بررسی':'مشاهده' }}<i data-lucide="arrow-left"></i></button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if($rows->hasPages())<div class="tr-pages">{{ $rows->links() }}</div>@endif
            @else
                <div class="tr-empty">
                    <span class="tr-mark"><i data-lucide="{{ $tab==='pending'?'check-circle-2':'receipt-text' }}"></i></span>
                    @if($q!=='' || $method || $status)<h2>برگه‌ای با این مشخصات پیدا نشد</h2><button class="tr-link" wire:click="{{ $movement?'movements('.$movement.')':"switchTab('$tab')" }}">پاک کردن فیلترها</button>
                    @elseif($movement)<h2>این تنخواه هنوز گردش ندارد</h2>
                    @elseif($tab==='pending')<h2>برگه‌ای در انتظار بررسی نیست</h2>
                    @else<h2>هنوز هزینه‌ای در این سال ثبت نشده است</h2><p>هزینه‌های نقدی، بانکی، تنخواه و پرداخت‌نشده را اینجا پیگیری کنید.</p>
                    @if($write && $open)<button class="tr-link" wire:click="start('expense')">ثبت اولین هزینه<i data-lucide="arrow-left"></i></button>@endif
                    @endif
                </div>
            @endif
        @elseif($tab==='funds')
            @forelse($funds as $f)
                <article class="ex-fund" wire:key="fund-{{ $f->id }}">
                    <div class="tr-section">
                        <div class="tr-title"><span class="tr-mark"><i data-lucide="wallet"></i></span><div><h2>{{ $f->name }} @if($f->closed_at)<small>بسته شده</small>@endif</h2><small>{{ $f->party_name }} · تفصیلی {{ $f->code }}</small></div></div>
                        <div class="tr-actions">
                            <button class="tr-link" wire:click="movements({{ $f->id }})">گردش</button>
                            @unless($f->closed_at)
                                @if($manage && !$f->balance)<button class="tr-link" wire:confirm="تنخواه بسته شود؟ پس از بستن، قابل استفاده نخواهد بود." wire:click="closeFund({{ $f->id }})">بستن تنخواه</button>@endif
                                @if($cash)<button class="tr-btn" wire:click="start('load',{{ $f->id }})" @disabled($f->balance>=$f->ceiling)>شارژ</button>
                                <button class="tr-btn" wire:click="start('refund',{{ $f->id }})" @disabled(!$f->available)>برگشت وجه</button>@endif
                                @if($write)<button class="tr-btn tr-primary" wire:click="start('expense',{{ $f->id }})" @disabled(!$f->available)>ثبت هزینه</button>@endif
                            @endunless
                        </div>
                    </div>
                    <div class="ex-values">
                        @foreach(['ceiling'=>'سقف تنخواه','balance'=>'ماندهٔ دفتر','pending'=>'در انتظار تأیید','available'=>'قابل‌خرج'] as $key=>$name)
                            <div><small>{{ $name }}</small><strong>{{ $money($f->$key) }} <small>تومان</small></strong></div>
                        @endforeach
                    </div>
                </article>
            @empty
                <div class="tr-empty"><span class="tr-mark"><i data-lucide="wallet"></i></span><h2>هنوز تنخواهی تعریف نشده است</h2><p>هر تنخواه مسئول، سقف و گردش مستقل دارد.</p>
                    @if($manage)<button class="tr-link" wire:click="configure('fund')">تعریف اولین تنخواه<i data-lucide="arrow-left"></i></button>@endif
                </div>
            @endforelse
        @else
            <table class="tr-table"><thead><tr><th>دستهٔ هزینه</th><th>معین حسابداری</th><th>وضعیت</th>@if($manage)<th>عملیات</th>@endif</tr></thead>
                <tbody>@foreach($categories as $c)<tr wire:key="cat-{{ $c->id }}"><td><strong>{{ $c->label }}</strong></td><td>{{ $c->code }} · {{ $c->account }}</td>
                <td><span class="ex-badge {{ $c->usable?'posted':'' }}">{{ $c->usable?'فعال':($c->active?'معین یا والد غیرفعال':'غیرفعال') }}</span></td>
                @if($manage)<td><button class="tr-link" wire:click="toggle({{ $c->id }})" wire:confirm="وضعیت این دسته تغییر کند؟ تغییر روی برگه‌های قطعی اثر ندارد.">{{ $c->active?'غیرفعال کردن':'فعال کردن' }}</button></td>@endif</tr>@endforeach</tbody>
            </table>
            @if(!$categories->count())<div class="tr-empty">دستهٔ هزینه تعریف نشده است.</div>@endif
        @endif
    </section>
@endif
