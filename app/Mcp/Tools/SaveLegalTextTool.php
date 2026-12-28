<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\LegalType;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('save_legal_text')]
#[Description('Creates a legal text, or changes the one with id. A change is public at once on every page that uses the text. Send external_url to link to an existing text, otherwise the content: details for an imprint, privacy_config for a privacy policy, content_markdown for terms_of_service and cancellation_policy.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class SaveLegalTextTool extends MadlinkTool
{
    private const array IMPRINT_TEXTS = [
        'company' => 255, 'contact_persons' => 2000, 'address' => 500, 'email' => 255, 'phone' => 50, 'vat_id' => 50,
        'legal_form' => 2000, 'representative' => 2000,
        'register_type' => 2000, 'register_court' => 2000, 'register_number' => 2000,
        'supervisory_authority' => 2000, 'professional_chamber' => 2000, 'professional_title' => 2000,
        'professional_country' => 2000, 'professional_rules' => 2000, 'professional_rules_url' => 2000,
        'additional_info' => 5000,
        'dispute_resolution_name' => 255, 'dispute_resolution_address' => 500, 'dispute_resolution_url' => 500,
    ];

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('Changes this text. Values you leave out stay'),
            'type' => $schema->string()->enum(LegalType::class)->description('Required for a new text and fixed afterwards'),
            'name' => $schema->string()->max(255)->description('Internal name. Required for a new text'),
            'external_url' => $schema->string()->max(2048)->nullable(),
            'content_markdown' => $schema->string()->max(50000)->nullable(),
            'privacy_config' => $schema->object([
                'company' => $schema->string()->max(255)->nullable(),
                'address' => $schema->string()->max(500)->nullable(),
                'email' => $schema->string()->max(255)->nullable(),
                'dsb_status' => $schema->string()->enum(['appointed', 'not_appointed'])->description('Data protection officer'),
                'dsb_contact' => $schema->string()->max(2000)->nullable(),
                'additional_processing' => $schema->string()->max(10000)->nullable(),
            ])->withoutAdditionalProperties()->nullable(),
            'operator_type' => $schema->string()->enum(['natural_person', 'legal_entity']),
            ...array_map(static fn (int $length): Type => $schema->string()->max($length)->nullable(), self::IMPRINT_TEXTS),
            ...array_fill_keys(['register_required', 'supervision_required', 'regulated_profession'], $schema->boolean()->nullable()),
            'dispute_resolution_participating' => $schema->boolean()->description('true needs the other three dispute_resolution values'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::SaveLegalTexts;
    }

    #[Override]
    protected function run(array $input): array
    {
        if (! isset($input['id'])) {
            $text = $this->rest('POST', 'legals', $input);
        } else {
            $path = 'legals/'.rawurlencode($input['id']);
            $text = $this->rest('PUT', $path, $this->merge($this->rest('GET', $path), array_diff_key($input, ['id' => 0])));
        }

        return [
            ...array_intersect_key($text, array_flip(['id', 'type', 'name'])),
            'warnings' => $text['completeness']['warnings'],
        ];
    }

    /**
     * The REST API wants the complete content with every change.
     *
     * @param  array<string, mixed>  $text
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function merge(array $text, array $changes): array
    {
        $content = isset($changes['external_url'])
            ? ['privacy_config' => null, 'content_markdown' => null]
            : array_intersect_key($text, ['privacy_config' => 0, 'content_markdown' => 0]);
        $switchesToContent = isset($changes['privacy_config']) || isset($changes['content_markdown']);
        if (isset($changes['privacy_config'])) {
            $changes['privacy_config'] = [...($text['privacy_config'] ?? []), ...$changes['privacy_config']];
        }

        return [
            'name' => $text['name'],
            'external_url' => $switchesToContent ? null : $text['external_url'],
            ...$content,
            ...array_filter($text, static fn (string $field): bool => str_starts_with($field, 'dispute_resolution_'), ARRAY_FILTER_USE_KEY),
            ...$changes,
        ];
    }
}
