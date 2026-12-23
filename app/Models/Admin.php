<?php

namespace App\Models;

use App\Notifications\Admin\ResetPassword;
use App\Notifications\Admin\VerifyEmail;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\Traits\CausesActivity;

/**
 * @method bool is(string|array $role) Check if the admin has the specified role(s)
 */
class Admin extends Authenticatable implements FilamentUser
{
    use CausesActivity;
    use HasFactory;
    use Notifiable;

    const ADMIN = 0;

    const MANAGER = 1;

    const SALESMAN = 2;

    const UPLOADER = 3;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name', 'email', 'password', 'role_id', 'is_active', 'last_order_received_at',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token',
    ];

    /**
     * Assign an admin for an order, prioritizing active salesmen, then managers, then admins.
     *
     * @param  array<int, int|string|null>  $preferredAdminIds
     */
    public static function assignForOrder(array $preferredAdminIds = []): ?self
    {
        $isRoundRobin = (bool) config('app.round_robin_order_receiving');
        $preferredAdminIds = array_values(array_filter(
            $preferredAdminIds,
            fn ($id): bool => ! is_null($id)
        ));

        $rolePriority = [
            self::SALESMAN,
            self::MANAGER,
            self::ADMIN,
        ];

        foreach ($rolePriority as $roleId) {
            $baseQuery = static::query()
                ->where('role_id', $roleId)
                ->where('is_active', true);

            if ($isRoundRobin) {
                $baseQuery->orderBy('last_order_received_at', 'asc');
            } else {
                $baseQuery->inRandomOrder();
            }

            if (count($preferredAdminIds) > 0) {
                $previousAdmin = (clone $baseQuery)
                    ->whereIn('id', $preferredAdminIds)
                    ->first();

                if ($previousAdmin) {
                    return $previousAdmin;
                }
            }

            $admin = (clone $baseQuery)->first();
            if ($admin) {
                return $admin;
            }
        }

        return static::query()
            ->where('role_id', self::ADMIN)
            ->orderBy('id', 'asc')
            ->first()
            ?? static::query()->orderBy('id', 'asc')->first();
    }

    /**
     * Send the email verification notification.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmail);
    }

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPassword($token));
    }

    #[\Override]
    public function is($role)
    {
        if (is_array($role)) {
            foreach ($role as $r) {
                if ($this->is($r)) {
                    return true;
                }
            }

            return false;
        }

        if (! is_string($role)) {
            return parent::is($role);
        }

        return $this->role_id == static::ADMIN && $role === 'admin'
            || $this->role_id == static::MANAGER && $role === 'manager'
            || $this->role_id == static::SALESMAN && $role === 'salesman'
            || $this->role_id == static::UPLOADER && $role === 'uploader';
    }

    /**
     * The attributes that should be cast to native types.
     */
    protected function casts(): array
    {
        return [
            'role_id' => 'integer',
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! Filament::auth()->check()) {
            return false;
        }

        return Filament::auth()->user()->is('admin');
    }
}
