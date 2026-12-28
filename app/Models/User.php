<?php

namespace App\Models;

use App\Enums\StaffDesignation;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'employee_number',
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'contact_number',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'designation' => StaffDesignation::class,
            'status' => UserStatus::class,
            'must_change_password' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::ADMIN;
    }

    public function isStaff(): bool
    {
        return $this->role === UserRole::STAFF;
    }

    public function isCollector(): bool
    {
        return $this->isStaff()
            && $this->designation === StaffDesignation::COLLECTOR;
    }

    public function isTreasurer(): bool
    {
        return $this->isStaff()
            && $this->designation === StaffDesignation::TREASURER;
    }

    public function isMeterReader(): bool
    {
        return $this->isStaff()
            && $this->designation === StaffDesignation::METER_READER;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::ACTIVE;
    }

    public function requiresPasswordChange(): bool
    {
        return $this->must_change_password === true;
    }

    public function getFullNameAttribute(): string
    {
        return implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ])) ?: $this->name;
    }

    public function getRoleLabelAttribute(): string
    {
        if ($this->isAdmin()) {
            return 'Administrator';
        }

        return $this->designation?->label() ?? 'Staff';
    }

    public function registeredServiceConnections(): HasMany
    {
        return $this->hasMany(ServiceConnection::class, 'registered_by');
    }

    /**
     * Meter readings recorded by this employee.
     */
    public function recordedMeterReadings(): HasMany
    {
        return $this->hasMany(
            MeterReading::class,
            'recorded_by'
        );
    }

    /**
     * Meter readings verified by this employee.
     */
    public function verifiedMeterReadings(): HasMany
    {
        return $this->hasMany(
            MeterReading::class,
            'verified_by'
        );
    }
}
