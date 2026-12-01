<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['collection_id', 'book_id', 'title', 'cover', 'added_at'])]
class CollectionItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'book_id' => 'integer',
            'added_at' => 'datetime',
        ];
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(BookCollection::class, 'collection_id');
    }
}
