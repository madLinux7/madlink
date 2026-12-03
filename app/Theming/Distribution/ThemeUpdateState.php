<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

use App\Theming\ThemeValidator;

final readonly class ThemeUpdateState
{
    public function __construct(private ThemeStorage $storage) {}

    public function read(): array
    {
        $state = $this->storage->readJson('updates');
        $empty = ['schema' => 1, 'last_attempt_at' => null, 'last_success_at' => null, 'run_id' => null, 'trigger' => null, 'status' => 'idle', 'catalog_revision' => null, 'results' => []];
        if (! is_array($state) || ($state['schema'] ?? null) !== 1 || ! is_array($state['results'] ?? null) || ! array_is_list($state['results']) || ! in_array($state['status'] ?? null, ['idle', 'running', 'completed', 'failed'], true)) {
            return $empty;
        }
        foreach (['last_attempt_at', 'last_success_at'] as $field) {
            if (! array_key_exists($field, $state) || $state[$field] !== null && (! is_string($state[$field]) || strtotime($state[$field]) === false)) {
                return $empty;
            }
        }
        foreach (['run_id', 'trigger', 'catalog_revision'] as $field) {
            if (! array_key_exists($field, $state) || $state[$field] !== null && ! is_string($state[$field])) {
                return $empty;
            }
        }
        $results = [];
        foreach ($state['results'] as $result) {
            if (! is_array($result) || ! array_key_exists('slug', $result) || $result['slug'] !== null && (! is_string($result['slug']) || strlen($result['slug']) > 64 || preg_match(ThemeValidator::SLUG_PATTERN, $result['slug']) !== 1) || ! in_array($result['status'] ?? null, ['updated', 'skipped', 'failed'], true) || ! in_array($result['code'] ?? null, ['incompatible', 'metadata_unavailable', 'catalog_unavailable', 'local_changes', 'integrity_unknown', 'snapshot_changed', 'target_changed', 'already_current', 'updated', 'update_failed', 'search_failed', 'interrupted'], true)) {
                return $empty;
            }
            $results[] = ['slug' => $result['slug'], 'status' => $result['status'], 'code' => $result['code']];
        }
        $state = array_intersect_key($state, $empty);
        $state['results'] = $results;
        if (($state['status'] ?? null) === 'running' && ! $this->storage->busy('update-run')) {
            $state['status'] = 'interrupted';
        }

        return $state;
    }

    public function begin(string $run, string $trigger): void
    {
        $this->storage->writeJson('updates', [...$this->read(), 'last_attempt_at' => now()->toIso8601String(), 'run_id' => $run, 'trigger' => $trigger, 'status' => 'running', 'results' => []]);
    }

    public function progress(array $results): void
    {
        $this->storage->writeJson('updates', [...$this->read(), 'status' => 'running', 'results' => $results]);
    }

    public function finish(string $run, bool $success, ?string $revision, array $results): void
    {
        $old = $this->read();
        $this->storage->writeJson('updates', [...$old, 'run_id' => $run, 'last_success_at' => $success ? now()->toIso8601String() : $old['last_success_at'], 'catalog_revision' => $revision, 'status' => $success ? 'completed' : 'failed', 'results' => $results]);
    }
}
