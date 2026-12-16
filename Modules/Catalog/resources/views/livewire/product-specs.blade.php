@if($features['library'])
    <div class="cd-specs">
        @if($features['templates'] && !$editingId && $library->where('kind','template')->isNotEmpty())
            <div class="cd-row cd-between" x-data="{ template: '' }">
                <div><h3>الگوی کالا</h3><p>{{ $templateName ? 'الگوی انتخابی · '.$templateName : 'ویژگی‌ها و مشخصات را از یک الگو بگیرید.' }}</p></div>
                <div class="cd-row">
                    <select x-model="template" aria-label="انتخاب الگو"><option value="">انتخاب الگو</option>
                        @foreach($library->where('kind','template') as $t)<option value="{{ $t->id }}">{{ $t->name }}{{ $t->parent_id?' · '.$library->get($t->parent_id)?->name:'' }}</option>@endforeach
                    </select>
                    <button class="cp-button cp-soft" type="button" :disabled="!template" @click="if ((!$wire.variantFeatures.length && !$wire.form.specs?.length) || confirm('ویژگی‌ها و مشخصات فعلی با الگو جایگزین شوند؟')) $wire.applyTemplate(Number(template))">اعمال الگو</button>
                </div>
            </div>
        @endif
        <details @if($form['specs']??[]) open @endif wire:key="specs-{{ count($form['specs']??[]) }}">
            <summary>مشخصات ثابت کالا <small>{{ count($form['specs']??[]) }} ویژگی · بدون کد و موجودی جدا</small></summary>
            @foreach($form['specs']??[] as $i=>$spec)
                <div class="cd-row cd-spec" wire:key="spec-{{ $i }}-{{ $spec['type'] }}">
                    <label>عنوان<input wire:model="form.specs.{{ $i }}.name" maxlength="40"></label>
                    <label>مقدار
                    @if(in_array($spec['type'],['list','boolean']))
                        <select wire:model="form.specs.{{ $i }}.value"><option value="">انتخاب کنید</option>
                            @foreach($spec['type']==='boolean'?['بله','خیر']:$spec['values'] as $v)<option value="{{ $v }}">{{ $v }}</option>@endforeach
                        </select>
                    @else
                        <input wire:model="form.specs.{{ $i }}.value" maxlength="255" @if($spec['type']==='number') inputmode="decimal" placeholder="عدد" @endif>
                    @endif
                    </label>
                    <button type="button" class="cp-button" wire:click="removeSpec({{ $i }})" aria-label="حذف مشخصه {{ $i+1 }}"><i data-lucide="trash-2"></i></button>
                </div>
            @endforeach
            <div class="cd-row">
                @if($library->where('kind','attribute')->isNotEmpty())
                    <select aria-label="افزودن مشخصه مشترک" @change="if ($el.value) $wire.useAttribute(Number($el.value),'spec'); $el.value=''">
                        <option value="">افزودن از ویژگی‌های مشترک</option>
                        @foreach($library->where('kind','attribute') as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                    </select>
                @endif
                <button class="cp-button" type="button" wire:click="addPrivateSpec"><i data-lucide="plus"></i>مشخصه مخصوص این کالا</button>
            </div>
        </details>
    </div>
@endif
@if($kind==='simple' && $features['compatibility'])
    <label class="cd-alias">نام‌های سازگار (اختیاری)<input wire:model="form.aliases" maxlength="2000" placeholder="نام یا مدل دیگر را با ویرگول جدا کنید"><small>برای یک کالای مشترک با چند نام، یک کد و یک موجودی نگه داشته می‌شود.</small></label>
@endif
