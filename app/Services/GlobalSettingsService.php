<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\GlobalSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class GlobalSettingsService
{
    public function __construct(
        private readonly MailAvailabilityService $mail,
        private readonly MediaLimitsService $limits,
        private readonly LegalInfrastructureState $infrastructure,
        private readonly LegalService $legal,
    ) {}

    /** @return array{stored: array<string, bool>, effective: array<string, bool>, mail_available: bool, lock_reason: string|null, limits: array{max_image_dimension: int, max_media_size: int}} */
    public function snapshot(): array
    {
        $values = DB::table('global_settings')->pluck('value', 'key');
        $status = $this->mail->status();
        $stored = $effective = [];
        foreach (GlobalSetting::cases() as $setting) {
            $stored[$setting->value] = ($values[$setting->value] ?? null) === 'true';
            $effective[$setting->value] = $stored[$setting->value] && (\in_array($setting, [GlobalSetting::CentralLegalTextManagement, GlobalSetting::StrictEuComplianceMode, GlobalSetting::McpServer], true) || $status['available']);
        }

        return [
            'stored' => $stored,
            'effective' => $effective,
            'mail_available' => $status['available'],
            'lock_reason' => $status['reason'],
            'limits' => $this->limits->snapshot(),
        ];
    }

    public function enabled(GlobalSetting $setting): bool
    {
        return $this->snapshot()['effective'][$setting->value];
    }

    public function canDeliver(GlobalSetting $setting): bool
    {
        $state = $this->snapshot();
        if (! $state['stored'][$setting->value]) {
            return false;
        }
        if (! $state['mail_available']) {
            throw new RuntimeException('Transactional mail is temporarily unavailable.');
        }

        return true;
    }

    /** @param array{forgot_password_feature?: bool, email_invites_feature?: bool, central_legal_text_management?: bool, strict_eu_compliance_mode?: bool, mcp_server?: bool, limits?: array{max_image_dimension?: int, max_media_size?: int}} $settings */
    public function update(array $settings): array
    {
        return DB::transaction(function () use ($settings): array {
            $this->infrastructure->lock();
            $previous = $this->infrastructure->snapshot()->enabled;
            $mailSettings = [GlobalSetting::ForgotPassword->value, GlobalSetting::EmailInvites->value];
            $storedMailSettings = DB::table('global_settings')->whereIn('key', $mailSettings)->pluck('value', 'key');
            $mailActivation = false;
            foreach ($mailSettings as $key) {
                if (($settings[$key] ?? false) && ($storedMailSettings[$key] ?? null) !== 'true') {
                    $mailActivation = true;
                }
            }
            if ($mailActivation && ! $this->mail->status()['available']) {
                throw ValidationException::withMessages(['settings' => ['Mail availability must be verified before activation.']]);
            }
            foreach (GlobalSetting::cases() as $setting) {
                if (! \array_key_exists($setting->value, $settings)) {
                    continue;
                }
                DB::table('global_settings')->updateOrInsert(['key' => $setting->value], [
                    'value' => $settings[$setting->value] ? 'true' : 'false',
                ]);
            }

            foreach ($settings['limits'] ?? [] as $key => $value) {
                DB::table('global_settings')->updateOrInsert(['key' => $key], ['value' => (string) $value]);
            }

            if (\array_key_exists(GlobalSetting::CentralLegalTextManagement->value, $settings) && $previous !== $settings[GlobalSetting::CentralLegalTextManagement->value]) {
                $this->infrastructure->advance();
                $this->legal->refreshInfrastructure($this->infrastructure->snapshot());
            }

            return $this->snapshot();
        }, 5);
    }
}
