<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Override;

#[Table(key: 'user_id', keyType: 'string', incrementing: false, timestamps: false)]
#[Fillable([
    'legal_create',
    'legal_edit',
    'legal_delete',
    'theme_install',
    'theme_uninstall',
    'infrastructure_edit',
    'instance_wide_legals_edit',
])]
class GlobalUserPermission extends Model
{
    #[Override]
    protected function casts(): array
    {
        return [
            'legal_create' => 'boolean',
            'legal_edit' => 'boolean',
            'legal_delete' => 'boolean',
            'theme_install' => 'boolean',
            'theme_uninstall' => 'boolean',
            'infrastructure_edit' => 'boolean',
            'instance_wide_legals_edit' => 'boolean',
        ];
    }
}
