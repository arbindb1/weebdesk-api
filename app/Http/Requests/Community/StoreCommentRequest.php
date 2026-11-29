<?php

namespace App\Http\Requests\Community;

use App\Models\Comment;
use App\Models\TierList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer', 'exists:comments,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $parentId = (int) $this->input('parent_id');

            if (! $parentId) {
                return;
            }

            /** @var TierList $tierList */
            $tierList = $this->route('tierList');
            $parent = Comment::find($parentId);

            if (! $parent || $parent->tier_list_id !== $tierList->id) {
                $validator->errors()->add('parent_id', 'The parent comment must belong to this tier list.');
            } elseif ($parent->parent_id !== null) {
                $validator->errors()->add('parent_id', 'Replies can only be one level deep.');
            }
        });
    }
}
