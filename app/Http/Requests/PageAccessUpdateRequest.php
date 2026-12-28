<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PageAccessUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->administersInstance() ?? false;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $account = $this->route('account');
            $page = $this->route('page');
            if (! $account->canReceivePageAccess($page)) {
                $validator->errors()->add(
                    'page_id',
                    'Page access may only be granted to an employee of the page owner.',
                );
            }
        }];
    }

    public function rules(): array
    {
        return [
            'profile' => ['required', 'in:none,read,write'],
            'design' => ['required', 'in:none,read,write'],
            'links' => ['required', 'in:none,read,write'],
            'support' => ['required', 'in:none,read,write'],
            'media' => ['sometimes', 'in:none,read,write'],
            'analytics' => ['required', 'in:none,read'],
            'can_change_slug' => ['required', 'boolean'],
        ];
    }
}
