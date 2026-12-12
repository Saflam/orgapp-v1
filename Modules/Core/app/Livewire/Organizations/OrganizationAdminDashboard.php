<?php

namespace Modules\Core\Livewire\Organizations;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Modules\Core\Models\Organization;
use Modules\Core\Services\OrganizationNavigationService;

class OrganizationAdminDashboard extends Component
{
    public Organization $organization;

    public function mount(
        CurrentOrganization $currentOrganization,
        OrganizationNavigationService $navigation,
    ): void {
        $this->organization = $currentOrganization->get();
        abort_unless($navigation->canAccessDashboard(auth()->user(), $this->organization), 403);
    }

    public function render(OrganizationNavigationService $navigation): View
    {
        $items = $navigation->itemsFor(auth()->user(), $this->organization);
        abort_unless($items !== [], 403);

        return view('core::livewire.organizations.admin-dashboard', [
            'navigationItems' => $items,
        ])->layout('core::layouts.organization-admin', [
            'pageTitle' => 'Organization dashboard',
            'layoutOrganization' => $this->organization,
        ]);
    }
}
