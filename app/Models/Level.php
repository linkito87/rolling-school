<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Level extends Model
{
    protected $fillable = ['name', 'position'];

    public static function ordered()
    {
        return static::orderBy('position')->orderBy('id')->get();
    }
}
