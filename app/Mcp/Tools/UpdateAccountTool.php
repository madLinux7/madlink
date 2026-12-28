<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\QuotaMode;
use App\Enums\QuotaType;
use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\DescribesAccounts;
use App\Mcp\Tools\Concerns\EditsPageAccess;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('update_account')]
#[Description('Changes name, state, permissions, page access and limits of an account. Only the values you send change. Email address and password cannot be changed here. Rights the person holds beyond this token stay as they are, so compare the result with what you asked for.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class UpdateAccountTool extends MadlinkTool
{
    use DescribesAccounts, EditsPageAccess;

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required(),
            'account_version' => $schema->integer()->description('From get_accounts with id')->required(),
            'name' => $schema->string(),
            'is_active' => $schema->boolean(),
            'permissions' => $schema->object([
                'legal_texts' => $schema->object(array_fill_keys(['create', 'edit', 'delete'], $schema->boolean()))
                    ->withoutAdditionalProperties()->description('delete includes create, create includes edit'),
                'instance_wide_legal_texts' => $schema->boolean(),
                'infrastructure_details' => $schema->boolean(),
                'themes' => $schema->object(array_fill_keys(['install', 'uninstall'], $schema->boolean()))
                    ->withoutAdditionalProperties()->description('Only for account owners'),
            ])->withoutAdditionalProperties(),
            'page_access' => $this->pageAccessSchema($schema)->description('Only for employees, and only the pages and areas to change'),
            'limits' => $schema->object(array_fill_keys(array_column(QuotaType::cases(), 'value'), $schema->object([
                'mode' => $schema->string()->enum(QuotaMode::class)->required(),
                'value' => $schema->integer()->min(0)->description('Only for mode custom'),
            ])->withoutAdditionalProperties()))->withoutAdditionalProperties()->description('Only for account owners'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::ManageInstance;
    }

    #[Override]
    protected function run(array $input): array
    {
        $path = 'accounts/'.rawurlencode($input['id']);
        $account = $this->rest('GET', $path);
        if ($account['account_version'] !== (int) $input['account_version']) {
            throw new ToolRefusal('Nothing was saved, because the account changed since you read it. Call get_accounts with its ID, check the changes, then repeat with the new version.');
        }

        $basics = array_intersect_key($input, ['name' => 0, 'is_active' => 0]);
        // Permissions come first, because enabling can depend on a right granted here.
        $steps = array_filter([
            'permissions' => isset($input['permissions']) || isset($input['page_access']) ? ['permissions', $this->rights($account, $input)] : null,
            'name and state' => $basics === [] ? null : ['', $basics],
            'limits' => isset($input['limits']) ? ['limits', ['limits' => $input['limits']]] : null,
        ]);
        if ($steps === []) {
            throw new ToolRefusal('Nothing to change: name at least one value.');
        }
        $saved = [];
        foreach ($steps as $name => [$step, $data]) {
            if ($step === '') {
                $data['account_version'] = $saved['permissions']['account_version'] ?? $input['account_version'];
            }
            try {
                $result = $this->rest('PUT', rtrim($path.'/'.$step, '/'), $data);
            } catch (ToolRefusal $refusal) {
                throw $saved === [] ? $refusal : new ToolRefusal(
                    'Saved: '.implode(', ', array_keys($saved)).". Not saved: {$name}. {$refusal->getMessage()} Call get_accounts with the ID before the next change.",
                );
            }
            $saved[$name] = $result;
        }

        return [
            'id' => $account['id'],
            'saved' => array_keys($saved),
            ...(isset($saved['permissions']) ? [
                // Counted on instead of read back, so a change by someone else in between stays visible as a conflict.
                'account_version' => $saved['permissions']['account_version'] + (int) isset($saved['name and state']),
                'permissions' => $this->permissions($saved['permissions']),
                'page_access' => $this->withoutRowIds($saved['permissions']['page_access']),
            ] : []),
            'is_active' => ($saved['name and state'] ?? $saved['permissions'] ?? $account)['is_active'],
        ];
    }

    /**
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function rights(array $account, array $input): array
    {
        $changes = $input['permissions'] ?? [];

        return [
            'account_version' => $input['account_version'],
            'legal' => [...$account['global_legal_capabilities'], ...($changes['legal_texts'] ?? [])],
            ...(isset($changes['infrastructure_details']) ? ['infrastructure' => ['edit' => $changes['infrastructure_details']]] : []),
            ...(isset($changes['instance_wide_legal_texts']) ? ['instance_wide_legals' => ['edit' => $changes['instance_wide_legal_texts']]] : []),
            ...(isset($changes['themes']) ? ['themes' => $changes['themes']] : []),
            'page_access' => $this->mergePageAccess($account['page_access'], $input['page_access'] ?? []),
        ];
    }
}
