<?php

declare(strict_types=1);

namespace App\Enums;

enum LegalType: string
{
    case Imprint = 'imprint';
    case PrivacyPolicy = 'privacy_policy';
    case TermsOfService = 'terms_of_service';
    case CancellationPolicy = 'cancellation_policy';

    public function labelDe(): string
    {
        return match ($this) {
            self::Imprint => 'Impressum',
            self::PrivacyPolicy => 'Datenschutz',
            self::TermsOfService => 'AGB',
            self::CancellationPolicy => 'Widerrufsbelehrung',
        };
    }

    public function labelEn(): string
    {
        return match ($this) {
            self::Imprint => 'Imprint',
            self::PrivacyPolicy => 'Privacy Policy',
            self::TermsOfService => 'Terms of Service',
            self::CancellationPolicy => 'Cancellation Policy',
        };
    }

    public function labelForLocale(string $locale): string
    {
        return strtolower($locale) === 'de' ? $this->labelDe() : $this->labelEn();
    }

    /** Optional types are not legally required to publish (TOS, Cancellation). */
    public function isOptional(): bool
    {
        return match ($this) {
            self::TermsOfService, self::CancellationPolicy => true,
            default => false,
        };
    }

    /** Types that accept markdown content input. */
    public function supportsMarkdown(): bool
    {
        return match ($this) {
            self::TermsOfService, self::CancellationPolicy => true,
            default => false,
        };
    }

    /** Types that use a Blade template renderer (vs. stored content). */
    public function supportsTemplate(): bool
    {
        return $this === self::PrivacyPolicy;
    }

    public function canonicalPath(): string
    {
        return match ($this) {
            self::Imprint => 'imprint',
            self::PrivacyPolicy => 'data-privacy',
            self::TermsOfService => 'tos',
            self::CancellationPolicy => 'cancellation-policy',
        };
    }

    public function germanPath(): string
    {
        return match ($this) {
            self::Imprint => 'impressum',
            self::PrivacyPolicy => 'datenschutz',
            self::TermsOfService => 'agb',
            self::CancellationPolicy => 'widerruf',
        };
    }

    /**
     * Every public path of every type, canonical and German.
     *
     * @return list<string>
     */
    public static function publicPaths(): array
    {
        return array_merge(...array_map(
            fn (self $type): array => [$type->canonicalPath(), $type->germanPath()],
            self::cases(),
        ));
    }

    public static function fromPublicPath(string $path): ?self
    {
        return array_find(
            self::cases(),
            fn ($type) => \in_array(
                $path,
                [$type->canonicalPath(), $type->germanPath()],
                true,
            ),
        );
    }
}
