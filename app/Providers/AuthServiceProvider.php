<?php

namespace App\Providers;

use App\Enums\PermissionKey;
use App\Models\User;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        //
    ];

    public function boot()
    {
        $this->registerPolicies();

        foreach (PermissionKey::values() as $permissionKey) {
            Gate::define($permissionKey, function (User $user) use ($permissionKey) {
                return $user->hasPermission($permissionKey);
            });
        }
    }
}
