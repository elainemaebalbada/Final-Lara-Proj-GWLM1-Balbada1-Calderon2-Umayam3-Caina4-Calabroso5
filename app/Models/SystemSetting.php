<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SystemSetting extends Model
{
    protected $fillable = [
        'setting_key',
        'setting_value',
        'description',
        'is_editable',
        'updated_by',
    ];

    protected $attributes = [
        'is_editable' => false,
    ];

    protected function casts(): array
    {
        return [
            'setting_value' => 'json',
            'is_editable' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (SystemSetting $setting): void {
            if ($setting->isDirty('setting_key')) {
                throw new LogicException(
                    'System setting keys cannot be modified.'
                );
            }

            if ($setting->isDirty('is_editable')) {
                throw new LogicException(
                    'System setting editability cannot be modified.'
                );
            }

            if (
                ! $setting->getOriginal('is_editable')
                && $setting->isDirty('setting_value')
            ) {
                throw new LogicException(
                    'This system setting is not editable.'
                );
            }
        });

        static::deleting(function (SystemSetting $setting): void {
            throw new LogicException(
                'System settings cannot be deleted.'
            );
        });
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'updated_by'
        );
    }

    public function scopeEditable(Builder $query): Builder
    {
        return $query->where('is_editable', true);
    }

    public function scopeReadOnly(Builder $query): Builder
    {
        return $query->where('is_editable', false);
    }

    public function isEditable(): bool
    {
        return $this->is_editable;
    }
}
