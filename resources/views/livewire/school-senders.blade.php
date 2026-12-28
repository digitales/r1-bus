<x-section id="senders" title="Who can send school emails" hint="One address or domain per line. The addresses your household signs in with are always allowed. Emails from anyone else are kept for you to look at, but the AI does not read them.">
    <form wire:submit="save" class="max-w-xl">
        <textarea name="senders" wire:model="senders" rows="4" spellcheck="false" placeholder="school.example" aria-label="Allowed senders" class="control"></textarea>
        <x-error for="senders" />
        <div class="mt-3 flex items-center gap-4">
            <x-button type="submit" wire:loading.attr="disabled" wire:target="save">Save senders</x-button>
            <p role="status" class="text-base/6 text-green-700 sm:text-sm/6" wire:dirty.remove wire:target="senders">{{ $notice }}</p>
        </div>
    </form>
</x-section>
