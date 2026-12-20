<?php

namespace App\Livewire\System;

use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Phase 1 verification only. Safe to delete once real components exist. */
class FrameworkCheck extends Component
{
    public int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }

    public function render(): View
    {
        return view('livewire.system.framework-check');
    }
}
