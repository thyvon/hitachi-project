<?php

namespace Modules\Hrm\Providers;

use App\Services\UserTitleRegistry;
use Illuminate\Support\Facades\Gate;
use Modules\Hrm\Models\EmployeeProfile;
use Modules\Hrm\Policies\EmployeeProfilePolicy;
use Modules\Hrm\Repositories\EmployeeProfileRepository;
use Modules\Hrm\Repositories\EmployeeProfileRepositoryInterface;
use Nwidart\Modules\Support\ModuleServiceProvider;

class HrmServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Hrm';

    protected string $nameLower = 'hrm';

    /**
     * @var array<int, class-string>
     */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->registerBindings();
        $this->registerTitleProvider();
        $this->registerPolicies();
    }

    private function registerBindings(): void
    {
        $this->app->bind(
            EmployeeProfileRepositoryInterface::class,
            fn () => new EmployeeProfileRepository(new EmployeeProfile),
        );
    }

    /**
     * Registration inversion: core never imports a module (deptrac
     * `App: []`), so HRM hands the approval engine its titles lookup —
     * the same pattern as ApprovalSubjectRegistry.
     */
    private function registerTitleProvider(): void
    {
        UserTitleRegistry::register(
            fn (array $userIds): array => $this->app
                ->make(EmployeeProfileRepositoryInterface::class)
                ->currentTitles($userIds),
        );
    }

    private function registerPolicies(): void
    {
        Gate::policy(EmployeeProfile::class, EmployeeProfilePolicy::class);
    }
}
