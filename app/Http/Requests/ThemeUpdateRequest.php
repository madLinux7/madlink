<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ThemeUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_active === true && $this->user()?->administersInstance();
    }

    public function rules(): array
    {
        if ($this->isMethod('GET') || $this->is('api/v1/themes/updates/search')) {
            return [];
        }
        $target = ['theme_version' => ['required', 'integer', 'min:1'], 'catalog_revision' => ['required', 'regex:/\A[a-f0-9]{40}\z/'], 'fingerprint' => ['required', 'string', 'max:128']];
        if ($this->route('slug') !== null) {
            return [...$target, 'overwrite_local_changes' => ['sometimes', 'boolean'], 'targets' => ['prohibited']];
        }
        $rules = ['targets' => ['required', 'array', 'min:1'], 'overwrite_local_changes' => ['prohibited'], 'targets.*.slug' => ['required', 'string', 'max:64', 'regex:/\A[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/'], 'targets.*.overwrite_local_changes' => ['prohibited']];
        foreach ($target as $key => $rule) {
            $rules['targets.*.'.$key] = $rule;
        }

        return $rules;
    }
}
