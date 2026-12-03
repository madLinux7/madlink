<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['scope', 'config'])]
class LegalInfrastructure extends Model
{
    use HasFactory;

    protected $table = 'legal_infrastructure';

    protected $primaryKey = 'scope';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['config' => 'array'];
    }
}
