<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

final class ArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|Unique>> */
    public function rules(): array
    {
        $presence = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];
        $unique = Rule::unique('articles', 'slug');
        $id = $this->route('articleId');
        if (is_string($id) && ctype_digit($id)) {
            $unique->ignore($id);
        }

        return [
            'heading' => [...$presence, 'string', 'max:255'],
            'slug' => [...$presence, 'string', 'max:255', 'alpha_dash', $unique],
            'content' => ['nullable', 'string'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['integer', 'between:0,6'],
        ];
    }

    /** @return array<string, scalar|null> */
    public function attributesForWrite(): array
    {
        return $this->validated();
    }
}
