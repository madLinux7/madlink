<?php

declare(strict_types=1);

namespace App\Enums;

/** The rights an API token stores in its `abilities`. Page access is stored per page in ApiTokenPageAccess. */
enum TokenAbility: string
{
    case LegalCreate = 'legal_create';
    case LegalEdit = 'legal_edit';
    case LegalDelete = 'legal_delete';
    case InfrastructureEdit = 'infrastructure_edit';
    case InstanceWideLegalsEdit = 'instance_wide_legals_edit';
    case ThemeInstall = 'theme_install';
    case ThemeUninstall = 'theme_uninstall';
    case CreatePages = 'create_pages';
    case DeletePages = 'delete_pages';
    case ManageEmployees = 'manage_employees';
    case ManageInstance = 'manage_instance';

    /** Whether a token needs this right ticked even when it mirrors its owner's permissions. */
    public function needsTick(): bool
    {
        return \in_array($this, [self::DeletePages, self::ManageEmployees, self::ManageInstance], true);
    }

    /**
     * Adds the legal rights that others contain, as on an account: deleting includes creating, creating includes editing.
     *
     * @param  list<string>  $abilities
     * @return list<string>
     */
    public static function withImplied(array $abilities): array
    {
        $implied = match (true) {
            \in_array(self::LegalDelete->value, $abilities, true) => [self::LegalCreate->value, self::LegalEdit->value],
            \in_array(self::LegalCreate->value, $abilities, true) => [self::LegalEdit->value],
            default => [],
        };

        return array_values(array_unique([...$abilities, ...$implied]));
    }
}
