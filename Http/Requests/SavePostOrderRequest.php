<?php

namespace Modules\Blog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The lists that changed on the page where posts are ordered by dragging: a category (null = without one)
 * and its posts, top to bottom
 */
class SavePostOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'lists' => 'required|array',
            'lists.*.category' => 'present|nullable|integer|exists:blog__categories,id',
            'lists.*.posts' => 'present|array',
            'lists.*.posts.*' => 'integer|distinct|exists:blog__posts,id',
        ];
    }

    public function authorize(): bool
    {
        return true;
    }
}
