<?php

namespace App\Actions\Reference;

use App\Models\BeneficiarySector;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ReferenceTypes;
use Illuminate\Database\Eloquent\Model;

class AddReferenceItem
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $data  the validated fields of the form
     */
    public function handle(User $by, string $type, array $data): Model
    {
        $model = ReferenceTypes::model($type);

        if ($model === BeneficiarySector::class) {
            $data += ['is_custom' => true, 'position' => (int) BeneficiarySector::max('position') + 1];
        }

        $item = $model::create($data);

        $this->log->log($by, 'reference_added', $item, ['type' => $type] + $data);

        return $item;
    }
}
