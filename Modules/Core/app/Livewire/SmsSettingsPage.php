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

    public string $patternCode = '';

    public array $credentialsForm = [];

    public array $savedCredentialFlags = [];

    public string $testPhone = '';

    public function mount(): void
    {
        parent::mount();
        $this->loadProviderSettings();
    }

    public function updatedProvider(): void
    {
        $this->guard();
        $this->loadProviderCredentials();
    }

    private function loadProviderSettings(): void
    {
        $settings = SmsSetting::find(1);
        if ($settings) {
            $this->provider = $settings->provider;
            $this->isEnabled = $settings->is_enabled;
            $this->patternCode = $settings->pattern_code ?? '';
        }

        $this->loadProviderCredentials();
    }

    private function loadProviderCredentials(): void
    {
        $settings = SmsSetting::find(1);
        $stored = data_get($settings?->credentials ?? [], $this->provider, []);
        $this->patternCode = (string) ($stored['pattern_code'] ?? ($settings?->provider === $this->provider ? ($settings->pattern_code ?? '') : ''));
        $fields = app(SmsGatewayManager::class)->providers()[$this->provider]['credential_fields'] ?? [];

        $this->credentialsForm = [];
        $this->savedCredentialFlags = [];

        foreach ($fields as $key => $field) {
            $isSecret = (bool) ($field['secret'] ?? false);
            $this->credentialsForm[$key] = $isSecret ? '' : (string) ($stored[$key] ?? '');
            $this->savedCredentialFlags[$key] = filled($stored[$key] ?? null);
        }
    }

    public function save(): void
    {
        $this->guard();
        $this->patternCode = WorkspaceAccess::digits($this->patternCode);

        $providers = app(SmsGatewayManager::class)->providers();
        $providerFields = $providers[$this->provider]['credential_fields'] ?? [];
        $rules = [
            'provider' => ['required', Rule::in(array_keys($providers))],
            'isEnabled' => ['required', 'boolean'],
            'patternCode' => ['nullable', 'regex:/^[0-9]{1,20}$/'],
            'credentialsForm' => ['array'],
        ];

        foreach ($providerFields as $key => $field) {
            $rules['credentialsForm.'.$key] = ['nullable', 'string', 'max:255'];
        }

        $data = $this->validate($rules, [
            'provider.in' => 'سامانه پیامکی انتخاب‌شده معتبر نیست.',
            'patternCode.regex' => 'شناسه پترن باید فقط شامل عدد باشد.',
        ]);

        $existing = SmsSetting::find(1);
        $credentials = $existing?->credentials ?? [];
        $providerCredentials = data_get($credentials, $data['provider'], []);

        foreach ($providerFields as $key => $field) {
            $value = trim((string) ($data['credentialsForm'][$key] ?? ''));
            if ($value !== '') {
                $providerCredentials[$key] = $value;
            }
        }

        $hasErrors = false;
        if ($data['isEnabled']) {
            foreach ($providers[$data['provider']]['required_credentials'] ?? [] as $key) {
                if (blank($providerCredentials[$key] ?? null)) {
                    $label = $providerFields[$key]['label'] ?? $key;
                    $this->addError('credentialsForm.'.$key, $label.' را وارد کنید.');
                    $hasErrors = true;
                }
            }

            if (blank($data['patternCode'])) {
                $this->addError('patternCode', 'شناسه پترن تأییدشده را وارد کنید.');
                $hasErrors = true;
            }
        }

        if ($hasErrors) {
            return;
        }

        $providerCredentials['pattern_code'] = $data['patternCode'] ?: null;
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

        $this->loadProviderCredentials();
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
        $providers = app(SmsGatewayManager::class)->providers();

        return view('core::livewire.sms-settings', [
            'providers' => $providers,
            'credentialFields' => $providers[$this->provider]['credential_fields'] ?? [],
        ])->layoutData(['title' => 'تنظیمات پیامکی']);
    }
}
