<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LegalType;
use App\Theming\ValidThemeScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Override;

class Legal extends Model
{
    use HasUlids;

    public const IMPRINT_DETAIL_FIELDS = ['operator_type', 'legal_form', 'representative', 'register_type', 'register_court', 'register_number', 'supervisory_authority', 'professional_chamber', 'professional_title', 'professional_country', 'professional_rules', 'professional_rules_url', 'register_required', 'supervision_required', 'regulated_profession'];

    protected $appends = ['is_external', 'is_active'];

    protected $attributes = ['instance_wide' => false];

    /**
     * Fillable via mass assignment. Note: structured imprint fields (company,
     * address, etc.) are kept fillable for imprint-type rows; the new fields
     * (external_url, privacy_config, content_markdown, content_html, type)
     * support the other legal document kinds.
     */
    protected $fillable = [
        'type',
        'name',
        'company',
        'contact_persons',
        'address',
        'email',
        'phone',
        'vat_id',
        ...self::IMPRINT_DETAIL_FIELDS,
        'additional_info',
        'dispute_resolution_participating',
        'dispute_resolution_name',
        'dispute_resolution_address',
        'dispute_resolution_url',
        'external_url',
        'privacy_config',
        'content_markdown',
        'content_html',
    ];

    #[Override]
    protected function casts(): array
    {
        return [
            'type' => LegalType::class,
            'dispute_resolution_participating' => 'boolean',
            'instance_wide' => 'boolean',
            'privacy_config' => 'array',
            'register_required' => 'boolean',
            'supervision_required' => 'boolean',
            'regulated_profession' => 'boolean',

            'generated_revision' => 'integer',
            'reviewed_infrastructure_revision' => 'integer',
        ];
    }

    /** External URL mode: legal document is a link, not stored content. */
    protected function isExternal(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => ! empty($attributes['external_url']),
        );
    }

    /** Active = has an external URL or complete, rendered content for its type. */
    protected function isActive(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes): bool {
                if (! empty($attributes['external_url'])) {
                    return true;
                }

                $type = $attributes['type'] ?? LegalType::Imprint->value;

                return match ($type) {
                    LegalType::PrivacyPolicy->value => ! empty($attributes['content_html']),
                    LegalType::TermsOfService->value,
                    LegalType::CancellationPolicy->value, => ! empty($attributes['content_html']),
                    default => ! empty($attributes['company'])
                        && ! empty($attributes['address'])
                        && ! empty($attributes['email']),
                };
            },
        );
    }

    /** Whether a page or the instance may publish this text; an imprint is published even when incomplete. */
    public function isDeliverable(): bool
    {
        return $this->type === LegalType::Imprint || $this->is_active;
    }

    /** Includes pages with a faulty theme: the text is still assigned to them. */
    public function pages(): BelongsToMany
    {
        return $this->belongsToMany(Page::class, 'page_legal_map')->withoutGlobalScope(ValidThemeScope::class)->withTimestamps();
    }

    /** Scope by legal document type. */
    public function scopeOfType(Builder $query, LegalType $type): Builder
    {
        return $query->where('type', $type->value);
    }
}
