<?php

namespace App\Http\Requests\Student;

use Illuminate\Foundation\Http\FormRequest;

/** The photo a student puts on their own login account. */
class ProfilePhotoRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=200,min_height=200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photo.dimensions' => __('This photo is too small. Choose one that is at least 200 pixels wide and high.'),
        ];
    }
}
