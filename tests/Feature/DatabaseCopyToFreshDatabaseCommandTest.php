<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\EmailAddress;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class DatabaseCopyToFreshDatabaseCommandTest extends TestCase
{
    private string $directory;

    private string $target;

    private string $backup;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'madlink-refresh-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0o700, true);
        $this->target = $this->directory.DIRECTORY_SEPARATOR.'database.sqlite';
        $this->backup = $this->directory.DIRECTORY_SEPARATOR.'backup_database.sqlite';

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->target,
        ]);
        DB::purge('sqlite');

        $this->seedBackupDatabase();
        $this->createLegacyTarget();
    }

    #[\Override]
    protected function tearDown(): void
    {
        DB::purge('sqlite');

        foreach ([$this->target, $this->backup] as $database) {
            if (! is_file($database)) {
                continue;
            }

            unlink($database);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }

        parent::tearDown();
    }

    public function test_it_rebuilds_the_target_and_copies_every_application_table(): void
    {
        $targetChecksum = hash_file('sha256', $this->target);
        $this->connection($this->backup)->exec(
            "UPDATE global_settings SET value = 'true' WHERE key = 'forgot_password_feature'",
        );

        $this->artisan('database:copy-to-fresh-db', ['--force' => true])
            ->assertSuccessful();

        $this->assertNotSame($targetChecksum, hash_file('sha256', $this->target));

        $source = $this->connection($this->backup);
        $target = $this->connection($this->target);

        $this->assertSame($this->applicationTables($source), $this->applicationTables($target));
        $this->assertFalse($this->tableExists($target, 'previous_target'));
        $this->assertNotSame($this->columnsFor($source, 'legals'), $this->columnsFor($target, 'legals'));

        foreach ($this->applicationTables($source) as $table) {
            $this->assertSame($this->countRows($source, $table), $this->countRows($target, $table), $table);
        }

        $this->assertSame(
            $source->query("SELECT credential FROM passkeys WHERE id = '01JTESTPASSKEY0000000000000'")->fetchColumn(),
            $target->query("SELECT credential FROM passkeys WHERE id = '01JTESTPASSKEY0000000000000'")->fetchColumn(),
        );
        $this->assertSame(
            $source->query("SELECT payload FROM sessions WHERE id = 'test-session'")->fetchColumn(),
            $target->query("SELECT payload FROM sessions WHERE id = 'test-session'")->fetchColumn(),
        );
        foreach (['global_user_permissions', 'legal_infrastructure', 'legals', 'page_user_permissions'] as $table) {
            $columns = implode(', ', array_map(static fn (string $column): string => '"'.$column.'"', $this->columnsFor($target, $table)));
            $order = match ($table) {
                'global_user_permissions' => 'user_id',
                'legal_infrastructure' => 'scope',
                default => 'id',
            };
            $query = "SELECT {$columns} FROM {$table} ORDER BY {$order}";
            $this->assertSame($source->query($query)->fetchAll(PDO::FETCH_ASSOC), $target->query($query)->fetchAll(PDO::FETCH_ASSOC), $table);
        }
        $this->assertFalse($target->query('PRAGMA foreign_key_check')->fetch() !== false);
        $this->assertSame(
            'true',
            $target->query("SELECT value FROM global_settings WHERE key = 'forgot_password_feature'")->fetchColumn(),
        );
    }

    public function test_it_requires_force_without_changing_the_target(): void
    {
        $targetChecksum = hash_file('sha256', $this->target);

        $this
            ->artisan('database:copy-to-fresh-db')
            ->assertFailed()
            ->expectsOutput('This command replaces the configured SQLite database. Re-run it with --force.');

        $this->assertSame($targetChecksum, hash_file('sha256', $this->target));
    }

    public function test_it_preserves_the_target_when_the_backup_schema_is_incompatible(): void
    {
        $source = $this->connection($this->backup);
        $source->exec('ALTER TABLE users ADD COLUMN unexpected_column text');
        $targetChecksum = hash_file('sha256', $this->target);

        $this
            ->artisan('database:copy-to-fresh-db', ['--force' => true])
            ->assertFailed()
            ->expectsOutput('The backup database columns do not match the fresh schema for table users.');

        $this->assertSame($targetChecksum, hash_file('sha256', $this->target));
    }

    public function test_it_preserves_the_target_when_the_backup_is_missing(): void
    {
        unlink($this->backup);
        $targetChecksum = hash_file('sha256', $this->target);

        $this
            ->artisan('database:copy-to-fresh-db', ['--force' => true])
            ->assertFailed()
            ->expectsOutput("The backup database is missing or unreadable: {$this->backup}");

        $this->assertSame($targetChecksum, hash_file('sha256', $this->target));
    }

    private function seedBackupDatabase(): void
    {
        $originalDatabase = config('database.connections.sqlite.database');

        try {
            Config::set('database.connections.sqlite.database', $this->backup);
            DB::purge('sqlite');
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => 'sqlite',
                '--force' => true,
                '--no-interaction' => true,
            ]));
        } finally {
            Config::set('database.connections.sqlite.database', $originalDatabase);
            DB::purge('sqlite');
        }

        $backup = $this->connection($this->backup);

        $backup->exec(<<<'SQL'
            INSERT INTO users (id, email, password, name, locale, role, is_active, authentication_version)
            VALUES ('01JTESTUSER000000000000000', 'test@example.com', 'password', 'Test User', 'en', 'superadmin', 1, 3);
            INSERT INTO global_user_permissions (user_id, legal_create, theme_install)
            VALUES ('01JTESTUSER000000000000000', 1, 1);
            INSERT INTO pages (id, slug, title, theme, theme_config, is_published, owner_user_id)
            VALUES ('01JTESTPAGE000000000000000', 'test-page', 'Test page', 'aviditas', '{"font":{"custom":true,"head":{"family":"geist","weight":700},"body":{"family":"geist","weight":500}}}', 1, '01JTESTUSER000000000000000');
            INSERT INTO links (id, page_id, title, url, favicon_position, is_visible)
            VALUES ('01JTESTLINK000000000000000', '01JTESTPAGE000000000000000', 'Test link', 'https://example.com', 'top-left', 1);
            INSERT INTO legals (id, name, type, company)
            VALUES ('01JTESTLEGAL00000000000000', 'Test legal', 'imprint', 'Test company');
            INSERT INTO page_legal_map (page_id, legal_id)
            VALUES ('01JTESTPAGE000000000000000', '01JTESTLEGAL00000000000000');
            INSERT INTO page_user_permissions (id, user_id, page_id, profile, design, links, support, analytics, can_change_slug)
            VALUES ('01JTESTACCESS00000000000000', '01JTESTUSER000000000000000', '01JTESTPAGE000000000000000', 'write', 'read', 'write', 'none', 'read', 1);
            INSERT INTO passkeys (id, user_id, name, credential_id, credential, created_at, updated_at)
            VALUES ('01JTESTPASSKEY0000000000000', '01JTESTUSER000000000000000', 'Test device', 'credential-id', '{"id":"credential-id"}', '2026-07-28 12:00:00', '2026-07-28 12:00:00');
            INSERT INTO security_audits (id, actor_user_id, target_user_id, event, metadata, created_at)
            VALUES ('01JTESTAUDIT00000000000000', '01JTESTUSER000000000000000', '01JTESTUSER000000000000000', 'login.succeeded', '{"method":"password"}', '2026-07-28 12:00:00');
            INSERT INTO sessions (id, user_id, payload, last_activity)
            VALUES ('test-session', '01JTESTUSER000000000000000', 'serialized-session', 1722168000);
            INSERT INTO personal_access_tokens (tokenable_type, tokenable_id, name, token, created_at, updated_at)
            VALUES ('App\\Models\\User', 1, 'previous', 'test-token', '2026-07-28 12:00:00', '2026-07-28 12:00:00');
            INSERT INTO page_views (id, page_id, referrer, country, visited_at)
            VALUES ('01JTESTVIEW000000000000000', '01JTESTPAGE000000000000000', 'https://example.com', 'DE', '2026-07-28 12:00:00');
            INSERT INTO link_clicks (id, link_id, page_id, clicked_at)
            VALUES ('01JTESTCLICK00000000000000', '01JTESTLINK000000000000000', '01JTESTPAGE000000000000000', '2026-07-28 12:00:00');
            SQL);

        $backup->exec(<<<'SQL'
            UPDATE legal_infrastructure SET config = '{"status":"unknown","services":[]}';
            UPDATE global_settings SET value = '7' WHERE key = 'legal_infrastructure_revision';
            UPDATE legals SET legal_form = 'GmbH', representative = 'Test Representative',
                generated_revision = 7, reviewed_infrastructure_revision = 6,
                content_html_en = '<p>English content</p>', generated_signature = 'source-signature';
            SQL);

        $this->reorderLegalColumns($backup);
    }

    private function reorderLegalColumns(PDO $backup): void
    {
        $columns = array_reverse($backup->query('PRAGMA table_info("legals")')->fetchAll(PDO::FETCH_ASSOC));
        $definitions = array_map(static function (array $column): string {
            $definition = '"'.str_replace('"', '""', $column['name']).'" '.$column['type'];
            if ($column['notnull']) {
                $definition .= ' NOT NULL';
            }
            if ($column['dflt_value'] !== null) {
                $definition .= ' DEFAULT '.$column['dflt_value'];
            }
            if ($column['pk']) {
                $definition .= ' PRIMARY KEY';
            }

            return $definition;
        }, $columns);
        $columnList = implode(', ', array_map(static fn (array $column): string => '"'.str_replace('"', '""', $column['name']).'"', $columns));
        $backup->exec('PRAGMA foreign_keys = OFF');
        $backup->exec('DROP TABLE page_legal_map');
        $backup->exec('ALTER TABLE legals RENAME TO source_legals');
        $backup->exec('CREATE TABLE legals ('.implode(', ', $definitions).')');
        $backup->exec("INSERT INTO legals ({$columnList}) SELECT {$columnList} FROM source_legals");
        $backup->exec(<<<'SQL'
            DROP TABLE source_legals;
            CREATE TABLE page_legal_map (
                id integer NOT NULL PRIMARY KEY AUTOINCREMENT,
                page_id varchar NOT NULL,
                legal_id varchar NOT NULL,
                created_at datetime NULL,
                updated_at datetime NULL,
                FOREIGN KEY (page_id) REFERENCES pages (id) ON DELETE CASCADE,
                FOREIGN KEY (legal_id) REFERENCES legals (id) ON DELETE CASCADE
            );
            CREATE UNIQUE INDEX page_legal_map_page_id_legal_id_unique ON page_legal_map (page_id, legal_id);
            INSERT INTO page_legal_map (page_id, legal_id)
            VALUES ('01JTESTPAGE000000000000000', '01JTESTLEGAL00000000000000');
            PRAGMA foreign_keys = ON;
            SQL);
    }

    private function createLegacyTarget(): void
    {
        $target = $this->connection($this->target);
        $target->exec("CREATE TABLE previous_target (value text); INSERT INTO previous_target VALUES ('previous');");
    }

    private function connection(string $path): PDO
    {
        $connection = new PDO('sqlite:'.$path);
        EmailAddress::configureSqlite($connection);
        $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $connection;
    }

    /**
     * @return list<string>
     */
    private function applicationTables(PDO $connection): array
    {
        return $connection
            ->query(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name != 'migrations' AND name NOT LIKE 'sqlite_%' ORDER BY name",
            )
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    private function tableExists(PDO $connection, string $table): bool
    {
        $statement = $connection->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?");
        $statement->execute([$table]);

        return $statement->fetchColumn() !== false;
    }

    private function countRows(PDO $connection, string $table): int
    {
        return (int) $connection->query('SELECT COUNT(*) FROM "'.$table.'"')->fetchColumn();
    }

    /**
     * @return list<string>
     */
    private function columnsFor(PDO $connection, string $table): array
    {
        return $connection->query('PRAGMA table_info("'.$table.'")')
            ->fetchAll(PDO::FETCH_COLUMN, 1);
    }
}
