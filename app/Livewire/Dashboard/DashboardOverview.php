<?php

namespace App\Livewire\Dashboard;

use App\Enums\ProvisioningStatus;
use App\Enums\SectionStatus;
use App\Models\User;
use App\Services\Dashboard\DashboardDataService;
use App\Services\Dashboard\DashboardPresenter;
use App\Services\Dashboard\DashboardSnapshot;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class DashboardOverview extends Component
{
    public function retryRefresh(): void
    {
        $user = $this->currentUser();

        if ($user === null || ! $user->isProvisioned()) {
            return;
        }

        app(DashboardDataService::class)->forget($user);
    }

    public function render(): View
    {
        $user = $this->currentUser();
        $snapshot = null;
        $presentation = null;

        if ($user !== null && $user->isProvisioned()) {
            $snapshot = app(DashboardDataService::class)->forUser($user);
            $presentation = app(DashboardPresenter::class)->present($snapshot, $user);
        }

        return view('livewire.dashboard.dashboard-overview', [
            'user' => $user,
            'snapshot' => $snapshot,
            'presentation' => $presentation,
            'polling' => $this->shouldPoll($user, $snapshot),
        ]);
    }

    private function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user->fresh() : null;
    }

    private function shouldPoll(?User $user, ?DashboardSnapshot $snapshot): bool
    {
        if ($user === null) {
            return false;
        }

        if (! $user->isProvisioned()) {
            return in_array($user->whmcs_provisioning_status, [
                ProvisioningStatus::Queued,
                ProvisioningStatus::Provisioning,
            ], true);
        }

        if ($snapshot === null) {
            return false;
        }

        foreach (DashboardSnapshot::SECTION_KEYS as $key) {
            $section = $snapshot->section($key);

            if ($section->status === SectionStatus::Loading) {
                return true;
            }

            if ($section->status === SectionStatus::Stale && $section->error === null) {
                return true;
            }
        }

        return false;
    }
}
