<?php

namespace Modules\Core\Livewire;

use Illuminate\Validation\Rule;
use Modules\Core\Models\SmsSetting;
use Modules\Core\Services\SmsGatewayManager;
use Modules\Core\Support\IranianMobile;
use Modules\Core\Support\WorkspaceAccess;
use Throwable;

class SmsSettingsPage extends WorkspacePage
{
    protected string $module = 'Core';

    protected string $permission = 'settings.manage';

    public string $provider = 'melipayamak';

    public bool $isEnabled = false;

    public string $username = '';

    public string $apiPassword = '';

    public string $patternCode = '';

    public string $testPhone = '';

    public function mount(): void
    {
        parent::mount();
        $this->loadProviderSettings();
    }

    public function updatedProvider(): void
    {
        $this->guard();
        $settings = SmsSetting::find(1);
        $credentials = data_get($settings?->credentials ?? [], $this->provider, []);
        $this->username = (string) ($credentials['username'] ?? '');
        $this->apiPassword = '';
    }

    private function loadProviderSettings(): void
    {
        $settings = SmsSetting::find(1);
        if (! $settings) {
            return;
        }

        $this->provider = $settings->provider;
        $this->isEnabled = $settings->is_enabled;
        $this->patternCode = $settings->pattern_code ?? '';
        $credentials = data_get($settings->credentials ?? [], $this->provider, []);
        $this->username = (string) ($credentials['username'] ?? '');
        $this->apiPassword = '';
    }

    public function save(): void
    {
        $this->guard();
        $this->patternCode = WorkspaceAccess::digits($this->patternCode);

        $providers = app(SmsGatewayManager::class)->providers();
        $data = $this->validate([
            'provider' => ['required', Rule::in(array_keys($providers))],
            'isEnabled' => ['required', 'boolean'],
            'username' => ['nullable', 'string', 'max:190'],
            'apiPassword' => ['nullable', 'string', 'max:255'],
            'patternCode' => ['nullable', 'regex:/^[0-9]{1,20}$/'],
        ], [
            'provider.in' => 'سامانه پیامکی انتخاب‌شده معتبر نیست.',
            'patternCode.regex' => 'شناسه پترن باید فقط شامل عدد باشد.',
        ]);

        $existing = SmsSetting::find(1);
        $credentials = $existing?->credentials ?? [];
        $providerCredentials = data_get($credentials, $data['provider'], []);

        if (filled($data['username'])) {
            $providerCredentials['username'] = trim($data['username']);
        }

        if ($data['apiPassword'] !== '') {
            $providerCredentials['password'] = $data['apiPassword'];
        }

        if ($data['isEnabled']) {
            if (blank($providerCredentials['username'] ?? null)) {
                $this->addError('username', 'نام کاربری سامانه پیامکی را وارد کنید.');
            }

            if (blank($providerCredentials['password'] ?? null)) {
                $this->addError('apiPassword', 'رمز وب‌سرویس یا کلید API را وارد کنید.');
            }

            if (blank($data['patternCode'])) {
                $this->addError('patternCode', 'شناسه پترن تأییدشده را وارد کنید.');
            }

            if ($this->getErrorBag()->isNotEmpty()) {
                return;
            }
        }

        $credentials[$data['provider']] = $providerCredentials;

        SmsSetting::updateOrCreate(
            ['id' => 1],
            [
                'provider' => $data['provider'],
                'is_enabled' => $data['isEnabled'],
                'pattern_code' => $data['patternCode'] ?: null,
                'credentials' => $credentials,
            ]
        );

        $this->apiPassword = '';
        $this->notice = 'تنظیمات سامانه پیامکی ذخیره شد.';
    }

    public function sendTest(SmsGatewayManager $gateways): void
    {
        $this->guard();
        $this->testPhone = IranianMobile::normalize($this->testPhone);

        $this->validate([
            'testPhone' => ['required', 'regex:/^09[0-9]{9}$/'],
        ], [
            'testPhone.required' => 'شماره موبایل آزمایشی را وارد کنید.',
            'testPhone.regex' => 'شماره موبایل معتبر وارد کنید.',
        ]);

        $settings = SmsSetting::find(1);
        if (! $gateways->isConfigured($settings)) {
            $this->addError('testPhone', 'ابتدا تنظیمات اتصال و پترن را کامل و فعال کنید.');

            return;
        }

        try {
            $gateways->sendOtp($settings, $this->testPhone, '123456');
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('testPhone', 'ارسال آزمایشی موفق نبود؛ اطلاعات اتصال و شناسه پترن را بررسی کنید.');

            return;
        }

        $this->notice = 'درخواست پیامک آزمایشی ارسال شد؛ وضعیت تحویل را در پنل سامانه پیامکی بررسی کنید.';
    }

    public function render()
    {
        $this->guard();
        $settings = SmsSetting::find(1);

        return view('core::livewire.sms-settings', [
            'providers' => app(SmsGatewayManager::class)->providers(),
            'credentialsSaved' => filled(data_get($settings?->credentials ?? [], $this->provider.'.password')),
        ])->layoutData(['title' => 'تنظیمات پیامکی']);
    }
}
