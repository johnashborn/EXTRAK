<?php

namespace App\Actions\Services;

use App\Enums\ServiceState;
use App\Models\Service;
use App\Models\User;
use App\Notifications\RecordPublished;
use App\Services\ActivityLogger;
use App\Services\ServiceCodeAssigner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Makes a complete draft visible to everyone and gives it its code (year of its start date).
 */
class PublishService
{
    public function __construct(
        private readonly ActivityLogger $log,
        private readonly ServiceCodeAssigner $codes,
    ) {}

    public function handle(User $by, Service $s): Service
    {
        // One transaction: the campus lock comes before any plain read and lasts until the save commits.
        DB::transaction(function () use ($by, $s) {
            $this->codes->lockCampus((int) $s->campus_id);
            $service = Service::withoutGlobalScopes()->lockForUpdate()->findOrFail($s->getKey());

            if ($service->state !== ServiceState::Draft) {
                throw ValidationException::withMessages(['state' => 'This record is already published.']);
            }

            $this->assertComplete($service);

            $service->state = ServiceState::Published;
            $service->published_by = $by->id;
            $service->published_at = now();

            if ($service->code === null) {
                $this->codes->assign($service, $service->start_date?->year ?? (int) now()->year);
            } else {
                $service->save();
            }

            $this->log->log($by, 'published', $service, ['code' => $service->code]);
        });

        $s->refresh();
        try {
            Notification::send(RecordPublished::recipients($s), new RecordPublished($s));
        } catch (Throwable $e) {
            report($e); // the record is published; a missing notification must not look like a failed save
        }

        return $s;
    }

    /**
     * Checks the saved record against config('extrack.publish.required').
     *
     * @throws ValidationException
     */
    private function assertComplete(Service $service): void
    {
        $data = [
            'report_file' => $service->reportDocument()->exists() ? true : null,
            'start_date' => $service->start_date?->toDateString(),
            'end_date' => $service->end_date?->toDateString(),
        ];
        foreach (ServiceFields::COLUMNS as $column) {
            $data[$column] ??= $service->{$column};
        }
        foreach (ServiceFields::LISTS as $field => $relation) {
            $related = $service->{$relation}();
            $data[$field] = $related->pluck($related->getRelated()->getQualifiedKeyName())->all();
        }

        $rules = [];
        foreach ((array) config('extrack.publish.required') as $field) {
            $rules[$field] = array_key_exists($field, ServiceFields::LISTS) ? ['required', 'array', 'min:1'] : ['required'];
        }
        if ($data['start_date'] !== null && $data['end_date'] !== null) {
            $rules['end_date'][] = 'after_or_equal:start_date';
        }
        if ($data['start_date'] !== null) {
            $rules['start_date'][] = 'after_or_equal:'.config('extrack.earliest_date'); // its year becomes part of the code
        }
        if ($data['end_date'] !== null) {
            $rules['end_date'][] = 'before_or_equal:today';
        }

        Validator::make($data, $rules, [
            'report_file.required' => 'Upload the accomplishment report before publishing.',
            'start_date.after_or_equal' => 'Check the year of the start date.',
            'end_date.before_or_equal' => 'The service must have ended already.',
        ], ['category_id' => 'category', 'department_id' => 'department', 'municipality_id' => 'municipality',
            'barangay_ids' => 'barangays', 'sector_ids' => 'sectors', 'beneficiaries' => 'people reached'])->validate();
    }
}
