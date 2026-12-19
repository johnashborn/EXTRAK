<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FinishScanRequest extends FormRequest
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
            'page_ids' => ['nullable', 'array'],
            'page_ids.*' => ['uuid', 'distinct'],
        ];
    }
}
