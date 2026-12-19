<?php

namespace App\Actions\Reference;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

class SetReferenceHidden
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(User $by, string $type, Model $item, bool $hidden): Model
    {
        if ($item->is_hidden === $hidden) {
            return $item;
        }

        $item->is_hidden = $hidden;
        $item->save();

        $this->log->log($by, $hidden ? 'reference_hidden' : 'reference_shown', $item, ['type' => $type]);

        return $item;
    }
}
