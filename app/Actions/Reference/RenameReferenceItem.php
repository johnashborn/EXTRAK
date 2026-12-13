<?php

namespace App\Actions\Reference;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

class RenameReferenceItem
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $data  the validated fields of the form (name, and code for a department)
     */
    public function handle(User $by, string $type, Model $item, array $data): Model
    {
        $data = array_intersect_key($data, array_flip(['name', 'code']));
        $before = array_intersect_key($item->getAttributes(), $data);

        $item->fill($data)->save();

        if ($item->wasChanged()) {
            $this->log->log($by, 'reference_renamed', $item, ['type' => $type, 'from' => $before, 'to' => $data]);
        }

        return $item;
    }
}
