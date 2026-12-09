<?php

namespace App\Providers;

use App\Models\User;
use App\Security\Permissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->defineFrontOfficePermissions();
    }

    /**
     * One gate per permission, from the role map in App\Security\Permissions.
     */
    private function defineFrontOfficePermissions(): void
    {
        foreach (Permissions::map() as $ability => $roles) {
            Gate::define($ability, fn (User $user) => $user->hasRole(...$roles));
        }
    }
}
