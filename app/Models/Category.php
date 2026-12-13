<?php

namespace App\Models;

use App\Models\Concerns\CanBeHidden;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'is_hidden'])]
class Category extends Model
{
    use CanBeHidden;
}
