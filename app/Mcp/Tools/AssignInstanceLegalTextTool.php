<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\LegalType;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('assign_instance_legal_text')]
#[Description('Sets or clears the text of a type that applies to the whole instance, such as its imprint.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class AssignInstanceLegalTextTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(LegalType::class)->required(),
            'legal_text_id' => $schema->string()->nullable()->description('null removes the text')->required(),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::AssignInstanceLegalTexts;
    }

    #[Override]
    protected function run(array $input): array
    {
        $this->rest('PUT', 'instance-legals/'.$input['type'], ['legal_id' => $input['legal_text_id']]);

        return ['type' => $input['type'], 'legal_text_id' => $input['legal_text_id']];
    }
}
