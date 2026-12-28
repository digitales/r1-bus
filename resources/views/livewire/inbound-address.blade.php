<div>
    @if ($address)
        <x-section title="Your household's email address" hint="Forward school emails here, or have your mail provider do it for you. Everyone in your household can use it and sees what arrives. Keep it private.">
            <div class="flex flex-wrap items-center gap-2">
                <code id="inbound-address" class="min-w-0 flex-1 basis-64 rounded-md bg-neutral-100 px-3 py-2 font-mono text-base/6 break-all sm:text-sm/6">{{ $address }}</code>
                <x-button icon="clipboard-document" data-copy="#inbound-address"><span data-label>Copy</span></x-button>
                <x-button wire:click="replace" wire:confirm="Emails sent to the current address will be sent back, so anything that forwards to it has to be changed. Continue?">Replace address</x-button>
            </div>
        </x-section>
    @endif
</div>
