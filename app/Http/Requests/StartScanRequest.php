<?php

namespace App\Http\Requests;

use App\Enums\DocumentKind;
use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartScanRequest extends FormRequest
{
    /** Scanning for an existing record needs the right to edit it; a new record needs the right to create one. */
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        if ($this->filled('service_id')) {
            $service = $this->service();

            return $service !== null && $user->can('update', $service);
        }

        return $user->can('create', Service::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'service_id' => ['nullable', 'integer'],
            'kind' => ['nullable', Rule::enum(DocumentKind::class)->except([DocumentKind::Photo])],
        ];
    }

    /** What is being scanned, for the phone to show; null means the accomplishment report. */
    public function kind(): ?DocumentKind
    {
        return DocumentKind::tryFrom((string) $this->validated('kind'));
    }

    /** The record being edited, or null for a new one (another campus's draft is hidden by the draft scope, so it is null too). */
    public function service(): ?Service
    {
        return $this->filled('service_id') ? Service::find($this->integer('service_id')) : null;
    }
}
