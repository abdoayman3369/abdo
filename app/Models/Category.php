<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use BelongsToStore, SoftDeletes;

    protected $fillable = ['store_id', 'parent_id', 'name', 'slug'];
}
