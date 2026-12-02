<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'sort_order'])]
class ClassLevel extends Model
{
    use HasFactory;

    public function textbooks(): HasMany
    {
        return $this->hasMany(Textbook::class);
    }

    public function booklists(): HasMany
    {
        return $this->hasMany(Booklist::class);
    }
}
