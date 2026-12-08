<?php

namespace Modules\DataMigration\Providers;

use Illuminate\Support\Facades\Event;
use Modules\Core\Events\UnitChanged;
use Modules\DataMigration\Console\Commands\CheckLegacyConnection;
use Modules\DataMigration\Console\Commands\ImportLegacyMembers;
use Modules\DataMigration\Console\Commands\ImportLegacyMemberMedia;
use Modules\DataMigration\Console\Commands\ImportLegacyDependantsAndRelationships;
use Modules\DataMigration\Console\Commands\ImportLegacyUnits;
use Modules\DataMigration\Console\Commands\ProcessUnitSyncOutbox;
use Modules\DataMigration\Console\Commands\ProcessProfileSyncOutbox;
use Modules\DataMigration\Listeners\RecordUnitChangeInOutbox;
use Nwidart\Modules\Support\ModuleServiceProvider;
use Modules\DataMigration\Console\Commands\RestoreMissingMemberAvatars;
use Modules\DataMigration\Console\Commands\ReconcileLegacyUsers;
use Modules\DataMigration\Console\Commands\ReconcileLegacyMemberProfiles;

class DataMigrationServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'DataMigration';
    protected string $nameLower = 'data-migration';

    protected array $commands = [
        CheckLegacyConnection::class,
        ImportLegacyUnits::class,
        ImportLegacyMembers::class,
        ImportLegacyMemberMedia::class,
        ImportLegacyDependantsAndRelationships::class,
        ProcessUnitSyncOutbox::class,
        ProcessProfileSyncOutbox::class,
        RestoreMissingMemberAvatars::class,
        ReconcileLegacyUsers::class,
        ReconcileLegacyMemberProfiles::class,
    ];

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->mergeConfigFrom(
            module_path($this->name, 'config/config.php'),
            'datamigration'
        );
    }

    public function boot(): void
    {
        parent::boot();

        Event::listen(
            UnitChanged::class,
            RecordUnitChangeInOutbox::class,
        );
    }
}
