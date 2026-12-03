<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class EmailNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_rejects_unicode_and_whitespace_variants_of_existing_identity(): void
    {
        $user = User::factory()->owner()->create(['email' => 'ä@example.com']);
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('users')->insert([
            'id' => (string) Str::ulid(),
            'email' => "\tÄ@EXAMPLE.COM\r\n",
            'name' => 'Duplicate',
        ]);
    }

    public function test_user_model_stores_canonical_email_on_initial_schema(): void
    {
        $user = User::factory()->owner()->create(['email' => "\t OWNER@EXAMPLE.COM \r\n"]);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'owner@example.com']);
    }
}
