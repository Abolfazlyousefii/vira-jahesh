<div class="cp cd-settings" x-data>
    @php
        $titles=['category'=>'دسته','attribute'=>'ویژگی','template'=>'الگو','brand'=>'برند','unit'=>'واحد'];
        $explain=['category'=>'برای ساخت زیردسته، دستهٔ بالادست را انتخاب کنید.','attribute'=>'مقادیر پرکاربرد را یک بار تعریف کنید و در چند کالا به کار ببرید.','template'=>'برای هر دسته مشخص کنید کدام ویژگی‌ها تنوع می‌سازند و کدام فقط توضیح هستند.','brand'=>'نام برند را برای استفاده در فرم کالا ذخیره کنید.','unit'=>'واحد شمارش کالاهای خود را تعریف کنید. تعدادها فعلاً باید عدد صحیح باشند.','access'=>'خاموش کردن هر قابلیت، اطلاعات ثبت‌شدهٔ آن را حفظ می‌کند.'];
        $hints=['library'=>'دسته‌ها، برند، واحد و ویژگی‌های مشترک','templates'=>'فراخوانی ویژگی‌ها هنگام انتخاب دستهٔ کالا','matrix'=>'تیک زدن ترکیب‌ها و کپی انتخاب‌های کالای دیگر','compatibility'=>'یافتن یک قلم با چند نام، با همان کد و موجودی'];
    @endphp
    <header class="cd-head">
        <div class="cd-row"><span class="cd-emblem"><i data-lucide="layers"></i></span><div><h1>اطلاعات پایه کالا</h1><p>تعریف‌های مشترک برای ثبت و جست‌وجوی کالاها</p></div></div>
        <a class="cp-button" href="{{ route('panel.catalog') }}">کالاهای انبار <i data-lucide="arrow-left"></i></a>
    </header>
    <x-workspace.feedback :notice="$notice" />
    <section class="cd-panel">
        <nav class="cd-nav" aria-label="بخش‌های اطلاعات پایه">
            @foreach(self::SECTIONS as $key=>$label)
                @continue($key!=='access' && (!$flags['library'] || ($key==='template'&&!$flags['templates'])))
                <button type="button" wire:click="section('{{ $key }}')" @if($tab===$key) aria-current="page" @endif>
                    {{ $label }} @if($key!=='access')<small>{{ $all->where('kind',$key)->count() }}</small>@else<i data-lucide="sliders-horizontal"></i>@endif
                </button>
            @endforeach
        </nav>
        <div class="cd-toolbar">
            <div><h2>{{ self::SECTIONS[$tab] }}</h2><p>{{ $explain[$tab] }}</p></div>
            @if($tab!=='access')
                <div class="cd-row">
                    <input type="search" wire:model.live.debounce.250ms="search" placeholder="جست‌وجوی {{ $titles[$tab] }}…" aria-label="جست‌وجوی {{ $titles[$tab] }}">
                    <button class="cp-button cp-primary" type="button" wire:click="begin" @disabled($open)><i data-lucide="plus"></i>{{ $titles[$tab] }} جدید</button>
                </div>
            @endif
        </div>
        @if($tab==='access')
            @foreach(\Modules\Catalog\Support\CatalogFeatures::LABELS as $key=>$label)
                @php($allowed=\Modules\Catalog\Support\CatalogFeatures::allowed($key))
                <div class="cd-line">
                    <div><strong>{{ $label }}</strong><p>{{ $hints[$key] }}</p></div>
                    @if(!$allowed)<small>در این نصب در دسترس نیست</small>
                    @elseif($key==='templates'&&!$flags['library'])<small>نیازمند اطلاعات پایه</small>
                    @else
                        <button type="button" class="cd-switch" role="switch" aria-checked="{{ $flags[$key]?'true':'false' }}" aria-label="{{ $label }}" wire:click="toggleFeature('{{ $key }}')" wire:loading.attr="disabled" @disabled(!auth()->user()->can('modules.manage'))>
                            <span></span>{{ $flags[$key]?'فعال':'غیرفعال' }}
                        </button>
                    @endif
                </div>
            @endforeach
        @else
            @if($open)
                <form wire:submit="save" class="cd-edit" wire:key="edit-{{ $tab }}-{{ $editing??'new' }}" x-init="$nextTick(()=>$refs.entryName.focus())" @keydown.escape.prevent="if(!$event.target.matches('select')) $wire.cancel()">
                    <h3>{{ $editing?'ویرایش':'تعریف' }} {{ $titles[$tab] }}</h3>
                    @if($errors->any())<div class="cp-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
                    <div class="cd-grid">
                        <label>نام {{ $titles[$tab] }}<input required wire:model="entry.name" x-ref="entryName" autocomplete="off"></label>
                        @if(in_array($tab,['category','template']))
                            <label>{{ $tab==='category'?'دستهٔ بالادست':'دستهٔ مرتبط' }}
                                <select wire:model="entry.parent_id"><option value="">{{ $tab==='category'?'دستهٔ اصلی':'الگوی عمومی' }}</option>
                                    @foreach($visible->where('kind','category') as $c)
                                        @if($c->id!==$editing)<option value="{{ $c->id }}">{{ \Modules\Catalog\Models\CatalogDefinition::pathFor($c,$all) }}</option>@endif
                                    @endforeach
                                </select>
                            </label>
                        @elseif($tab==='attribute')
                            <label>نوع ویژگی<select wire:model.live="entry.type">@foreach(self::TYPES as $key=>$type)<option value="{{ $key }}">{{ $type }}</option>@endforeach</select></label>
                            @if(($entry['type']??'list')==='list')
                                <label class="cd-span">مقادیر مجاز<textarea wire:model="entry.values" rows="3" placeholder="هر مقدار در یک سطر یا با ویرگول جدا شود"></textarea></label>
                            @endif
                        @endif
                        @if($tab==='template')
                            @foreach(['axes'=>'تنوع‌ساز · به ترتیب انتخاب','specs'=>'مشخصات ثابت کالا'] as $field=>$label)
                                <fieldset><legend>{{ $label }}</legend>
                                    @forelse($visible->where('kind','attribute')->filter(fn($a)=>$field==='specs'||$a->type==='list') as $a)
                                        <label class="cd-check"><input type="checkbox" wire:model.live="entry.{{ $field }}" value="{{ $a->id }}">{{ $a->name }}
                                            @if($field==='axes' && ($order=array_search($a->id,$entry['axes']??[]))!==false)<small>اولویت {{ $order+1 }}</small>@endif
                                        </label>
                                    @empty<p>{{ $field==='axes'?'برای ساخت تنوع ابتدا یک ویژگی فهرستی تعریف کنید.':'هنوز ویژگی فعالی ندارید.' }}</p>@endforelse
                                </fieldset>
                            @endforeach
                        @endif
                    </div>
                    <div class="cd-row cd-between">
                        <label class="cd-check"><input type="checkbox" wire:model="entry.is_active">فعال برای انتخاب‌های جدید</label>
                        <div class="cd-row"><button type="button" wire:click="cancel" class="cp-button">انصراف</button><button type="submit" class="cp-button cp-primary" wire:loading.attr="disabled"><i data-lucide="check"></i>ذخیره {{ $titles[$tab] }}</button></div>
                    </div>
                    @if($editing)<p>{{ in_array($tab,['category','brand'])?'تغییر نام روی کالاهای این گروه اعمال می‌شود. کدها و اسناد قبلی محفوظ می‌مانند.':'تغییر تعریف، مشخصات ذخیره‌شدهٔ کالاهای قبلی را بازنویسی نمی‌کند.' }}</p>@endif
                </form>
            @endif
            <div wire:loading.delay wire:target="search,section" class="cd-progress" role="status">در حال دریافت فهرست…</div>
            @forelse($entries as $item)
                <div class="cd-line" wire:key="definition-{{ $item->id }}">
                    <div>
                        <strong>{{ $item->name }}</strong>
                        @if(!$visible->has($item->id))<small class="cd-muted">{{ $item->is_active?'وابسته به مورد غیرفعال':'غیرفعال' }}</small>@endif
                        @if($tab==='category')<p>{{ $item->parent_id?\Modules\Catalog\Models\CatalogDefinition::pathFor($item,$all):'دستهٔ اصلی' }}</p>
                        @elseif($tab==='attribute')<p>{{ self::TYPES[$item->type] }} @if($item->type==='list') · {{ count($item->values) }} مقدار @endif</p>
                        @elseif($tab==='template')<p>{{ $all->get($item->parent_id)?->name??'عمومی' }} · {{ count($item->axes) }} تنوع‌ساز · {{ count($item->specs) }} مشخصه</p>@endif
                    </div>
                    <div class="cd-chips">
                        @php($tags=$tab==='attribute'?($item->values??[]):collect($item->axes??[])->map(fn($id)=>$all->get($id)?->name)->all())
                        @foreach(array_slice($tags,0,4) as $tag)<span>{{ $tag }}</span>@endforeach
                        @if(count($tags)>4)<span>{{ count($tags)-4 }} مورد دیگر</span>@endif
                    </div>
                    <button type="button" class="cp-button" aria-label="ویرایش {{ $item->name }}" wire:click="begin({{ $item->id }})" @disabled($open)><i data-lucide="pencil"></i>ویرایش</button>
                </div>
            @empty
                @unless($open)<div class="cd-empty"><i data-lucide="{{ $search?'search':'package' }}"></i><h3>{{ $search?'نتیجه‌ای پیدا نشد':'فهرست '.self::SECTIONS[$tab].' خالی است' }}</h3><p>{{ $search?'عبارت کوتاه‌تری را امتحان کنید.':'با دکمهٔ «'.$titles[$tab].' جدید» شروع کنید.' }}</p></div>@endunless
            @endforelse
        @endif
    </section>
</div>
