<x-layouts.website-admin title="تنظیمات فروشگاه">
    @if(session('notice'))<p class="alert alert-success" role="status">{{ session('notice') }}</p>@endif
    <nav class="site-settings-tabs" aria-label="بخش‌های تنظیمات">
        @foreach($sections + ['sms' => ['label' => 'پیامک'], 'gateways' => ['label' => 'درگاه‌های پرداخت'], 'others' => ['label' => 'سایر تنظیمات اسکریپت']] as $key => $definition)
            <a href="{{ route('website.settings', ['section' => $key]) }}" @if($section === $key) aria-current="page" @endif>{{ $definition['label'] }}</a>
        @endforeach
    </nav>
    <div class="card"><div class="card-body">
        @if(isset($sections[$section]))
            <h2>{{ $sections[$section]['label'] }}</h2>
            <form action="{{ route('website.settings.update') }}" method="post" enctype="multipart/form-data">
                @csrf @method('put')
                <input type="hidden" name="section" value="{{ $section }}">
                <div class="row">
                    @foreach($sections[$section]['fields'] as $key => [$label, $type, $max])
                        <div class="{{ $type === 'textarea' ? 'col-md-12' : 'col-md-6' }} form-group">
                            <label for="site-{{ $key }}">{{ $label }}</label>
                            @if($type === 'textarea')
                                <textarea class="form-control" id="site-{{ $key }}" name="{{ $key }}" rows="3" maxlength="{{ $max }}">{{ old($key, $settings[$key]) }}</textarea>
                            @elseif($type === 'indexing')
                                <select class="form-control" id="site-{{ $key }}" name="{{ $key }}"><option value="off" @selected(old($key, $settings[$key]) === 'off')>غیرفعال</option><option value="on" @selected(old($key, $settings[$key]) === 'on')>فعال</option></select>
                            @elseif($type === 'file')
                                @if($image = \Modules\Storefront\Models\SiteProfile::mediaUrl($key))<img class="site-brand-preview" src="{{ $image }}" alt="{{ $label }} فعلی">@endif
                                <input class="form-control" id="site-{{ $key }}" type="file" name="{{ $key }}" accept="image/jpeg,image/png,image/webp,image/gif" aria-describedby="hint-{{ $key }}">
                                <p id="hint-{{ $key }}">JPEG، PNG، WebP یا GIF؛ حداکثر ۵ مگابایت.</p>
                                @if($image)<label><input type="checkbox" name="remove_{{ $key }}" value="1"> حذف تصویر فعلی</label>@endif
                            @else
                                <input class="form-control" id="site-{{ $key }}" name="{{ $key }}" type="{{ $type }}" value="{{ old($key, $settings[$key]) }}" maxlength="{{ $max }}" @if(in_array($type, ['email', 'url'])) dir="ltr" @endif @if($key === 'title') required @endif>
                            @endif
                            @error($key)<p class="site-field-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <button class="btn btn-primary" type="submit">ذخیره تغییرات</button>
                <a class="btn btn-outline-primary" href="{{ route('storefront.home') }}" target="_blank" rel="noopener">مشاهده فروشگاه</a>
            </form>
        @else
            <h2>{{ ['sms' => 'تنظیمات پیامک', 'gateways' => 'درگاه‌های پرداخت', 'others' => 'سایر تنظیمات اسکریپت'][$section] }}</h2>
            @if($section === 'sms')
                <p>پنل پیامک، ورود با کد، تأیید شماره و پیام‌های سفارش در اسکریپت اصلی وجود دارند. اتصال سرویس پیامک و حساب خریدار هنوز به این نصب منتقل نشده است.</p>
            @elseif($section === 'gateways')
                <p>درگاه‌ها، پرداخت اقساطی و نمایش لوگوی درگاه در اسکریپت اصلی وجود دارند. فعال‌سازی این بخش به انتقال چرخه سفارش و تأیید پرداخت نیاز دارد؛ پرداخت اینترنتی در این نصب فعال نیست.</p>
            @else
                <p>تنظیمات فاکتور، مالیات، گردکردن مبلغ، اعتبار و معرفی کاربران و اعلان زنده در اسکریپت اصلی وجود دارند. این بخش‌ها به موتور سفارش، کیف پول و اعلان همان اسکریپت وابسته‌اند و هنوز منتقل نشده‌اند.</p>
            @endif
            <p>این بخش هنوز قابل تنظیم نیست.</p>
        @endif
    </div></div>
</x-layouts.website-admin>