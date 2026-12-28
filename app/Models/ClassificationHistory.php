<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassificationHistory extends Model
{
    protected $table = 'classification_histories';

    protected $fillable = [
        'meter_number',
        'previous_classification_id',
        'new_classification_id',
        'effective_period',
        'reason',
        'authorized_by',
    ];

    protected function casts(): array
    {
        return [
            'effective_period' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function previousClassification(): BelongsTo
    {
        return $this->belongsTo(
            ConcessionaireClassification::class,
            'previous_classification_id'
        );
    }

    public function newClassification(): BelongsTo
    {
        return $this->belongsTo(
            ConcessionaireClassification::class,
            'new_classification_id'
        );
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }
}
