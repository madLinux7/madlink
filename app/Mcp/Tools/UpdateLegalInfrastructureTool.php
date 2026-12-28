<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\InfrastructureCategory;
use App\Enums\InfrastructureStatus;
use App\Http\Requests\LegalInfrastructureWriteRequest;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('update_legal_infrastructure')]
#[Description('Changes the details of the categories you send. Their list of services is replaced, all other categories stay. The change is public at once in generated privacy policies.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class UpdateLegalInfrastructureTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'revision' => $schema->integer()->description('From get_legal_infrastructure')->required(),
            'categories' => $schema->object(array_fill_keys(array_column(InfrastructureCategory::cases(), 'value'), $schema->object([
                'status' => $schema->string()->enum(InfrastructureStatus::class)->required(),
                'services' => $schema->array()->max(50)->items($schema->object([
                    ...array_fill_keys(LegalInfrastructureWriteRequest::TEXT_FIELDS, $schema->string()->max(5000)->nullable()),
                    ...array_fill_keys(LegalInfrastructureWriteRequest::LIST_FIELDS, $schema->array()->items($schema->string())->nullable()),
                    'third_country_status' => $schema->string()->enum(LegalInfrastructureWriteRequest::THIRD_COUNTRY_STATUSES),
                ])->withoutAdditionalProperties()),
            ])->withoutAdditionalProperties()))->withoutAdditionalProperties()->required(),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::EditInfrastructure;
    }

    #[Override]
    protected function run(array $input): array
    {
        $fields = [
            ...array_fill_keys(LegalInfrastructureWriteRequest::TEXT_FIELDS, null),
            ...array_fill_keys(LegalInfrastructureWriteRequest::LIST_FIELDS, null),
            'third_country_status' => null,
        ];
        $changes = array_map(static fn (array $category): array => [
            'status' => $category['status'],
            'services' => array_map(static fn (array $service): array => [...$fields, ...$service], $category['services'] ?? []),
        ], $input['categories']);
        $stored = $this->rest('GET', 'legal-infrastructure')['categories'];
        $saved = $this->rest('PUT', 'legal-infrastructure', ['revision' => $input['revision'], 'categories' => [...$stored, ...$changes]]);

        return ['revision' => $saved['revision'], 'changed' => array_keys($changes)];
    }
}
