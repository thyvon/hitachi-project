<?php

namespace App\Providers;

use App\Models\ApprovalFlow;
use App\Models\ApprovalRequest;
use App\Models\ApprovalSetting;
use App\Models\User;
use App\Policies\ApprovalFlowPolicy;
use App\Policies\ApprovalPolicy;
use App\Policies\ApprovalSettingPolicy;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use App\Repositories\ApprovalRequestRepository;
use App\Repositories\ApprovalRequestRepositoryInterface;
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
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UserRepositoryInterface::class, fn () => new UserRepository(new User));
        $this->app->bind(ApprovalRequestRepositoryInterface::class, ApprovalRequestRepository::class);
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
        Gate::policy(ApprovalRequest::class, ApprovalPolicy::class);
        Gate::policy(ApprovalSetting::class, ApprovalSettingPolicy::class);
        Gate::policy(ApprovalFlow::class, ApprovalFlowPolicy::class);
        // Spatie's Role lives outside App\Models, so policy auto-discovery
        // never finds it — register explicitly.
        Gate::policy(Role::class, RolePolicy::class);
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
