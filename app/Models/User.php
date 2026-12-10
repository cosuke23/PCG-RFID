<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable;

    const ROLES = [
        'admin' => 'Admin',
        'id_officer' => 'ID Officer',
        'verifier' => 'Verifier',
        'viewer' => 'Viewer',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function canVerify(): bool
    {
        return in_array($this->role, ['admin', 'id_officer', 'verifier'], true);
    }

    /** Route name of the page this user starts on after logging in. */
    public function homeRoute(): string
    {
        return match (true) {
            $this->canEditPersonnel() => 'dashboard',
            $this->role === 'verifier' => 'verify',
            default => 'personnel.index',
        };
    }

    public function canEditPersonnel(): bool
    {
        return in_array($this->role, ['admin', 'id_officer'], true);
    }
}
