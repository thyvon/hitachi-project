<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\UserPolicy;
use App\Repositories\UserRepository;
use App\Repositories\UserRepositoryInterface;
use App\Services\AuthService;
use App\Support\Health\StorageProbeCheck;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Facades\Health;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UserRepositoryInterface::class, fn () => new UserRepository(new User));
        $this->app->singleton(AuthService::class);
    }

    public function boot(): void
    {
        $this->validateConfig();
        $this->registerModelRules();
        $this->registerPolicies();
        $this->registerHealthChecks();
    }

    private function registerPolicies(): void
    {
        Gate::policy(User::class, UserPolicy::class);
    }

    private function validateConfig(): void
    {
        $rules = [
            'app.key' => 'required|string|min:1',
            'database.connections.pgsql.host' => 'required|string',
            'database.connections.pgsql.database' => 'required|string',
        ];

        $validator = Validator::make(config()->all(), $rules);

        if ($validator->fails()) {
            throw new \RuntimeException('Invalid configuration: '.$validator->errors()->first());
        }
    }

    private function registerModelRules(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
    }

    private function registerHealthChecks(): void
    {
        Health::checks([
            DatabaseCheck::new(),
            StorageProbeCheck::new(),
            ...($this->cacheStoreIsRedis() ? [RedisCheck::new()] : []),
        ]);
    }

    private function cacheStoreIsRedis(): bool
    {
        return str_contains((string) config('cache.default'), 'redis');
    }
}
