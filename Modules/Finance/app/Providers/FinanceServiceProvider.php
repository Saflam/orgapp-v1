<?php

namespace Modules\Finance\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\Finance\Listeners\HandleMembershipPaymentReceived;
use Modules\Member\Events\MembershipPaymentReceived;
use Modules\Core\Services\ModuleDependencyRegistry;
use Modules\Core\Services\PermissionRegistry;
use Modules\Core\Services\RoleRegistry;
use Nwidart\Modules\Support\ModuleServiceProvider;
use Modules\Finance\Providers\FinancePermissionProvider;
use Modules\Finance\Providers\FinanceRoleProvider;

class FinanceServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Finance';

    protected string $nameLower = 'finance';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->afterResolving(
            PermissionRegistry::class,
            function (PermissionRegistry $registry): void {
                $registry->registerProvider(new FinancePermissionProvider());
            }
        );

        $this->app->afterResolving(
            RoleRegistry::class,
            function (RoleRegistry $registry): void {
                $registry->registerProvider(new FinanceRoleProvider());
            }
        );

        $this->app->afterResolving(
            ModuleDependencyRegistry::class,
            function (ModuleDependencyRegistry $registry): void {
                $registry->register('Finance', ['Core']);
            }
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceScopeService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceAccountProvisioningService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceChartOfAccountsService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinancePeriodService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceJournalService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceSettlementService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceReceiptService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\MemberPaymentFinanceService::class
        );

        Event::listen(
            MembershipPaymentReceived::class,
            HandleMembershipPaymentReceived::class,
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceItemService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceCustomerService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceTaxConfigurationService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceSupplierService::class
        );

        $this->app->singleton(
            \Modules\Finance\Services\FinanceReceivablesPayablesService::class
        );

        $this->app->afterResolving(
            \Modules\Core\Services\NavigationRegistry::class,
            function (
                \Modules\Core\Services\NavigationRegistry $registry
            ): void {
                $registry->register('Finance', [

                    // Finance
                    [
                        'label' => 'Chart of Accounts',
                        'route' => 'finance.accounts',
                        'permissions' => [
                            'finance.account.view',
                            'finance.account.manage',
                        ],
                        'group' => 'Finance',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '▤',
                    ],

                    [
                        'label' => 'Financial Periods',
                        'route' => 'finance.periods',
                        'permissions' => [
                            'finance.period.view',
                            'finance.period.manage',
                        ],
                        'group' => 'Finance',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '▦',
                    ],

                    [
                        'label' => 'Tax Configuration',
                        'route' => 'finance.taxes',
                        'permissions' => [
                            'finance.tax.view',
                            'finance.tax.manage',
                        ],
                        'group' => 'Finance',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '％',
                    ],

                    [
                        'label' => 'Receivables & Payables',
                        'route' => 'finance.receivables-payables',
                        'permissions' => [
                            'finance.sales_invoice.view',
                            'finance.sales_invoice.manage',
                            'finance.purchase_bill.view',
                            'finance.purchase_bill.manage',
                            'finance.payment.view',
                            'finance.payment.manage',
                            'finance.aging.view',
                        ],
                        'group' => 'Finance',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '⇄',
                    ],

                    [
                        'label' => 'Customers & Suppliers',
                        'route' => 'finance.parties',
                        'permissions' => [
                            'finance.customer.view',
                            'finance.customer.manage',
                            'finance.supplier.view',
                            'finance.supplier.manage',
                        ],
                        'group' => 'Finance',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '♙',
                    ],

                    [
                        'label' => 'Journal Entries',
                        'route' => 'finance.journals',
                        'permissions' => [
                            'finance.journal.view',
                            'finance.journal.post',
                        ],
                        'group' => 'Finance',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '▤',
                    ],

                    [
                        'label' => 'Central / Unit Settlements',
                        'route' => 'finance.settlements',
                        'permissions' => [
                            'finance.settlement.view',
                            'finance.settlement.manage',
                            'finance.settlement.confirm',
                        ],
                        'group' => 'Finance',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '⇄',
                        'unit_scoped' => true,
                    ],

                    // Reports subgroup
                    [
                        'label' => 'Trial Balance',
                        'route' => 'finance.reports.trial-balance',
                        'permissions' => [
                            'finance.report.view',
                        ],
                        'group' => 'Finance',
                        'subgroup' => 'Reports',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '▦',
                    ],

                    [
                        'label' => 'Income Statement',
                        'route' => 'finance.reports.income-statement',
                        'permissions' => [
                            'finance.report.view',
                        ],
                        'group' => 'Finance',
                        'subgroup' => 'Reports',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '▤',
                    ],

                    [
                        'label' => 'Balance Sheet',
                        'route' => 'finance.reports.balance-sheet',
                        'permissions' => [
                            'finance.report.view',
                        ],
                        'group' => 'Finance',
                        'subgroup' => 'Reports',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '▦',
                    ],

                    [
                        'label' => 'Cash Flow Statement',
                        'route' => 'finance.reports.cash-flow-statement',
                        'permissions' => [
                            'finance.report.view',
                        ],
                        'group' => 'Finance',
                        'subgroup' => 'Reports',
                        'group_order' => 40,
                        'unit_scoped' => true,
                        'icon' => '⇄',
                    ],
                ]);
            }
        );
    }
}
