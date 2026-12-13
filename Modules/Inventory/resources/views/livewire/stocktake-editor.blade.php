<form class="stocktake-editor stocktake-plan" wire:submit="start" x-data
    @stocktake-lookup-focus.window="$nextTick(() => $refs.lookup?.focus())"
    @stocktake-selection-focus.window="$nextTick(() => $refs.selection?.focus())">
    <div class="stocktake-plan-main">
        <section class="stocktake-panel">
            <header class="stocktake-panel-head stocktake-plan-head">
                <h2><i data-lucide="package-search" aria-hidden="true"></i> فراخوانی اقلام</h2>
                <div class="stocktake-plan-warehouse">
                    <label for="stocktake-warehouse">انبار</label>
                    <select id="stocktake-warehouse" wire:model.live="form.warehouse" required data-required-message="انبار موردنظر را انتخاب کنید.">
                        <option value="">انتخاب انبار</option>
                        @foreach($warehouses as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                    </select>
                </div>
            </header>
            <div class="stocktake-scope-choices" role="group" aria-label="محدودهٔ شمارش">
                @foreach([
                    'warehouse' => ['warehouse', 'کل انبار', 'اقلام دارای سابقهٔ موجودی'],
                    'category' => ['layers', 'دسته‌بندی', 'همهٔ اقلام یک دسته'],
                    'product' => ['package', 'انتخاب کالا', 'یک تنوع یا کل خانواده'],
                ] as $mode => [$icon, $title, $description])
                    <button type="button" class="stocktake-scope-choice" wire:click="chooseScope('{{ $mode }}')"
                        aria-pressed="{{ $scopeMode === $mode ? 'true' : 'false' }}" wire:loading.attr="disabled" wire:target="chooseScope,start">
                        <span class="stocktake-scope-icon"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
                        <span><strong>{{ $title }}</strong><small>{{ $description }}</small></span>
                    </button>
                @endforeach
            </div>
            @if($scopeMode === 'category')
                <div class="stocktake-plan-picker" wire:key="category-scope">
                    <label for="stocktake-category">دستهٔ کالا</label>
                    <select id="stocktake-category" wire:model.live="form.selector" required data-required-message="دستهٔ کالا را انتخاب کنید.">
                        <option value="">انتخاب دسته</option>
                        @foreach($categories as $category)<option value="{{ $category }}">{{ $category }}</option>@endforeach
                    </select>
                    @if($categories->isEmpty())<small>دسته‌ای در کالاهای انبار ثبت نشده است.</small>@endif
                </div>
            @elseif($scopeMode === 'product')
                <div class="stocktake-plan-picker" wire:key="product-scope">
                    @if($selection)
                        <div class="stocktake-plan-selection" tabindex="-1" x-ref="selection">
                            <span><strong>{{ $selection->name }}</strong><small><bdi>{{ $selection->sku }}</bdi> · {{ $form['scope'] === 'group' ? 'همهٔ تنوع‌ها' : 'کد انتخاب‌شده' }}</small></span>
                            <button type="button" class="stocktake-button" wire:click="chooseScope('product')">تغییر کالا</button>
                        </div>
                    @else
                        <label for="stocktake-product-search">جست‌وجوی کالا</label>
                        <input id="stocktake-product-search" type="search" x-ref="lookup" wire:model.live.debounce.260ms="lookup" maxlength="100" autocomplete="off" placeholder="نام کالا، کد داخلی یا بارکد تنوع">
                        <small class="stocktake-picker-status" wire:loading wire:target="lookup" role="status">در حال جست‌وجو…</small>
                        @if(mb_strlen(trim($lookup)) >= 2)
                            <div class="stocktake-lookup-results" wire:loading.class="stocktake-busy" wire:target="lookup">
                                @forelse($options as $option)
                                    @php($group = $option instanceof \Modules\Catalog\Models\ProductGroup)
                                    <button type="button" class="stocktake-lookup-option" wire:key="option-{{ $group ? 'g' : 'p' }}-{{ $option->id }}"
                                        wire:click="chooseProduct('{{ $group ? 'group' : 'sku' }}', {{ $option->id }})" wire:loading.attr="disabled" wire:target="lookup,chooseProduct">
                                        <span><strong>{{ $option->name }}</strong><small><bdi>{{ $option->sku }}</bdi>@if($option->category) · {{ $option->category }}@endif</small></span>
                                        <span class="stocktake-badge" data-status="{{ $group ? 'recount' : 'counting' }}">{{ $group ? number_format($option->variants_count).' تنوع' : ($option->group_id ? 'یک تنوع' : 'کالای ساده') }}</span>
                                    </button>
                                @empty
                                    <p class="stocktake-picker-status">کالایی پیدا نشد. نام کوتاه‌تر یا کد دقیق تنوع را وارد کنید.</p>
                                @endforelse
                            </div>
                        @endif
                    @endif
                </div>
            @endif
        </section>

        <section class="stocktake-panel stocktake-plan-preview" aria-labelledby="stocktake-preview-heading">
            <header class="stocktake-panel-head">
                <h2 id="stocktake-preview-heading">پیش‌نمایش اقلام
                    @if($previewTotal !== null)<small wire:loading.remove wire:target="form.warehouse,form.selector,chooseScope,chooseProduct">{{ number_format($previewTotal) }} ردیف در برگه</small>@endif
                </h2>
                @if($previewTotal)
                    <input type="search" class="stocktake-preview-search" wire:model.live.debounce.260ms="search" maxlength="100" aria-label="جست‌وجو در پیش‌نمایش" placeholder="نام، کد یا مشخصات تنوع">
                    <a class="stocktake-plan-jump" href="#stocktake-session-settings">رفتن به مشخصات جلسه <i data-lucide="arrow-down" aria-hidden="true"></i></a>
                @endif
            </header>
            <div class="stocktake-plan-list" wire:loading.class="stocktake-busy" wire:target="form.warehouse,form.selector,chooseScope,chooseProduct,search,setPage,nextPage,previousPage">
                @if($preview && $preview->count())
                    <div class="stocktake-plan-labels" aria-hidden="true"><span>کالا و تنوع</span><span>کد داخلی</span><span>واحد</span></div>
                    @foreach($preview as $product)
                        <article class="stocktake-plan-row" wire:key="preview-{{ $product->id }}">
                            <div class="stocktake-item">
                                @if($image = $product->imageUrl())<img src="{{ $image }}" alt="" width="44" height="44" loading="lazy">
                                @else<span class="stocktake-item-icon"><i data-lucide="package" aria-hidden="true"></i></span>@endif
                                <span><strong>{{ $product->name }}</strong>@if($variant = \Modules\Inventory\Support\StocktakeScope::variant($product))<small>{{ $variant }}</small>@endif</span>
                            </div>
                            <bdi data-number-format="latin">{{ $product->sku }}</bdi>
                            <small>{{ $product->unit ?: 'واحد ثبت نشده' }}</small>
                        </article>
                    @endforeach
                    @if($preview->hasPages())
                        <footer class="stocktake-panel-foot">
                            <span>{{ number_format($preview->firstItem()) }} تا {{ number_format($preview->lastItem()) }} از {{ number_format($preview->total()) }} ردیف</span>
                            <div class="stocktake-plan-pagination">
                                <button class="stocktake-button" type="button" wire:click="previousPage('preview')" @disabled($preview->onFirstPage()) wire:loading.attr="disabled" wire:target="previousPage,nextPage">قبلی</button>
                                <button class="stocktake-button" type="button" wire:click="nextPage('preview')" @disabled(!$preview->hasMorePages()) wire:loading.attr="disabled" wire:target="previousPage,nextPage">بعدی</button>
                            </div>
                        </footer>
                    @endif
                @else
                    <div class="stocktake-empty stocktake-plan-empty">
                        <i data-lucide="clipboard-list" aria-hidden="true"></i>
                        @if(!$warehouse)
                            <strong>انبار را انتخاب کنید</strong>
                            <span>پس از انتخاب انبار و محدوده، اقلام برگه اینجا نمایش داده می‌شوند.</span>
                        @elseif($previewTotal === null)
                            <strong>{{ $scopeMode === 'category' ? 'دسته را انتخاب کنید' : 'کالا یا تنوع را انتخاب کنید' }}</strong>
                        @elseif($previewTotal === 0)
                            <strong>در این محدوده کالایی پیدا نشد</strong>
                            <span>می‌توانید کالای بدون سابقهٔ موجودی را با «انتخاب کالا» فراخوانی کنید.</span>
                        @else
                            <strong>ردیفی با این جست‌وجو پیدا نشد</strong>
                        @endif
                    </div>
                @endif
            </div>
        </section>
    </div>

    <aside class="stocktake-plan-side" id="stocktake-session-settings" tabindex="-1">
        <section class="stocktake-panel">
            <header class="stocktake-panel-head"><h2><i data-lucide="clipboard-check" aria-hidden="true"></i> مشخصات جلسه</h2></header>
            <dl class="stocktake-plan-summary">
                <div><dt>انبار</dt><dd>{{ $warehouse?->name ?? 'انتخاب نشده' }}</dd></div>
                <div><dt>اقلام برگه</dt><dd>{{ $previewTotal === null ? '—' : number_format($previewTotal).' ردیف' }}</dd></div>
            </dl>
            <div class="stocktake-form">
                <div>
                    <label for="stocktake-title">عنوان جلسه</label>
                    <input id="stocktake-title" wire:model="form.title" required maxlength="120" placeholder="مثلاً شمارش پایان ماه" data-required-message="عنوان جلسه را وارد کنید.">
                </div>
                <div>
                    <label for="stocktake-counter">شمارشگر اول</label>
                    <select id="stocktake-counter" wire:model="form.counter" required data-required-message="شمارشگر اول را انتخاب کنید.">
                        <option value="">انتخاب از کارکنان مجاز</option>
                        @foreach($counters as $counter)<option value="{{ $counter->id }}">{{ $counter->name }}</option>@endforeach
                    </select>
                </div>
                <details class="stocktake-cutoff-details">
                    <summary>یادداشت شروع <small>اختیاری</small></summary>
                    <textarea wire:model="form.cutoff" id="stocktake-cutoff" aria-label="یادداشت شروع" rows="2" maxlength="500" placeholder="شمارهٔ آخرین رسید و حواله یا وضعیت کالاهای فاکتورشده"></textarea>
                </details>
                <label class="stocktake-checkbox"><input type="checkbox" wire:model="form.ready" required data-required-message="بررسی اسناد و آمادگی انبار را تأیید کنید."> اسناد ورود و خروج و وضعیت کالاهای فاکتورشده در محدوده را بررسی کرده‌ام.</label>
            </div>
            <div class="stocktake-plan-lock"><i data-lucide="shield-ban" aria-hidden="true"></i><span>گردش اقلام محدوده از زمان شروع تا پایان جلسه متوقف می‌شود.</span></div>
            <footer class="stocktake-panel-foot stocktake-plan-actions">
                <a class="stocktake-button" href="{{ route('panel.inventory.stocktakes') }}">انصراف</a>
                <button type="submit" class="stocktake-button stocktake-primary stocktake-plan-submit" @disabled(!$previewTotal) wire:loading.attr="disabled" wire:target="start,form.warehouse,form.selector,chooseScope,chooseProduct">
                    <i data-lucide="clipboard-check" aria-hidden="true"></i><span wire:loading.remove wire:target="start">شروع شمارش</span><span wire:loading wire:target="start">در حال تعیین مبنا…</span>
                </button>
            </footer>
        </section>
    </aside>
</form>
