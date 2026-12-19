<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddScanPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the phone is checked through its link and device cookie, in PhoneScanController
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'max:'.(int) config('extrack.scan.page_max_kb')],
            'page_id' => ['required', 'uuid'],
            'page_ids' => ['nullable', 'array'],
            'page_ids.*' => ['uuid', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.required' => 'That file is not a photo.',
            'photo.file' => 'That file is not a photo.',
            'photo.uploaded' => 'That photo is too large to send. Try again.',
            'photo.max' => 'That photo is larger than '.round((int) config('extrack.scan.page_max_kb') / 1024).' MB.',
        ];
    }
}
