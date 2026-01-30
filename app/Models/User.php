<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'signature_html',
        'boss_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function servicesAssigned()
    {
        return $this->hasMany(Service::class, 'technician_id');
    }

    public function operationAccess()
    {
        return $this->hasOne(OperationAccess::class);
    }

    public function boss()
    {
        return $this->belongsTo(User::class, 'boss_id');
    }

    public function subordinates()
    {
        return $this->hasMany(User::class, 'boss_id');
    }

    public function hasSubordinates(): bool
    {
        return $this->subordinates()->exists();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Para el panel 'admin'
        if ($panel->getId() === 'admin') {
            $access = $this->operationAccess;
            // Si no existe OperationAccess, permitir acceso por defecto
            if (!$access) {
                return true;
            }
            // Si existe, verificar can_access_admin
            return $access->can_access_admin ?? true;
        }

        // Para el panel 'operation'
        if ($panel->getId() === 'operation') {
            $access = $this->operationAccess;
            // Si no existe OperationAccess, denegar por defecto
            if (!$access) {
                return false;
            }
            return $access->can_access_operation ?? false;
        }

        // Por defecto, permitir acceso
        return true;
    }
}
