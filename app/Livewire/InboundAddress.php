<?php

namespace App\Livewire;

use App\Accounts\InboundAddresses;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Where this household forwards its emails.
 */
class InboundAddress extends Component
{
    public function replace(InboundAddresses $addresses): void
    {
        $addresses->replace();
    }

    public function render(InboundAddresses $addresses): View
    {
        return view('livewire.inbound-address', ['address' => $addresses->current()]);
    }
}
