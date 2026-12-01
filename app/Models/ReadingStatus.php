<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'book_id', 'title', 'cover', 'status', 'updated_at'])]
class ReadingStatus extends Model
{
    protected $table = 'reading_status';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'book_id' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
