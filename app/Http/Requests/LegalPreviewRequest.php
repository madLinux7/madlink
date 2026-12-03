<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Legal;
use App\Models\Page;
use Illuminate\Foundation\Http\FormRequest;

class LegalPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! ($this->user()?->can('viewAny', Legal::class) ?? false)) {
            return false;
        }
        if ($this->filled('page_slug')) {
            $page = Page::query()->where('slug', $this->input('page_slug'))->first();

            return $page !== null && $this->user()->can('view', $page);
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'privacy_config' => ['required', 'array:company,address,email,dsb_status,dsb_contact,additional_processing'],
            'privacy_config.company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'privacy_config.address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'privacy_config.email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'privacy_config.dsb_status' => ['sometimes', 'in:appointed,not_appointed'],
            'privacy_config.dsb_contact' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'privacy_config.additional_processing' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'page_slug' => ['sometimes', 'nullable', 'string', 'max:255'],
            'lang' => ['sometimes', 'string', 'in:de,en'],
        ];
    }
}
