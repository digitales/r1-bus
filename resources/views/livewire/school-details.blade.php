<form wire:submit="save" class="space-y-12">
    <x-section title="School" class="border-t-0! pt-0!">
        <div class="grid max-w-xl items-start gap-6 sm:grid-cols-2">
            <x-field label="Class" model="form.class" hint="Shown above the week on the X4 Pro." />
            <x-field label="Normal finish time" model="form.normal_finish" type="time" />
        </div>
    </x-section>

    <x-section title="Term dates" hint="Out of term the X4 Pro only says when school is back. Give a half term by adding the two halves separately. Leave past terms in, so School weeks knows which days had school.">
        <x-slot:actions><x-button icon="plus" wire:click="addRow('terms')">Add term</x-button></x-slot:actions>
        <livewire:term-lookup key="term-lookup" />
        <div class="max-w-xl space-y-4">
            @forelse ($form['terms'] as $index => $term)
                <div wire:key="term-{{ $index }}" class="flex items-start gap-3">
                    <x-field class="flex-1" label="First day" model="form.terms.{{ $index }}.start" type="date" />
                    <x-field class="flex-1" label="Last day" model="form.terms.{{ $index }}.end" type="date" />
                    <x-remove label="Remove this term" wire:click="removeRow('terms', {{ $index }})" class="mt-7" />
                </div>
            @empty
                <p class="text-base/6 text-neutral-600 sm:text-sm/6">No terms yet. The X4 Pro stays blank until you add one.</p>
            @endforelse
        </div>

        <div class="mt-8 flex max-w-xl items-center justify-between gap-4">
            <h3 class="text-base/6 font-medium sm:text-sm/6">Days off in term time</h3>
            <x-button icon="plus" wire:click="addRow('closed')">Add day off</x-button>
        </div>
        <div class="mt-3 grid max-w-xl gap-x-6 gap-y-3 sm:grid-cols-2">
            @forelse ($form['closed'] as $index => $day)
                <div wire:key="closed-{{ $index }}">
                    <div class="flex items-center gap-1">
                        <input type="date" name="closed-{{ $index }}" wire:model="form.closed.{{ $index }}.date" aria-label="Day off" @error("form.closed.{$index}.date") aria-invalid="true" @enderror class="control">
                        <x-remove label="Remove this day off" wire:click="removeRow('closed', {{ $index }})" />
                    </div>
                    <x-error for="form.closed.{{ $index }}.date" />
                </div>
            @empty
                <p class="text-base/6 text-neutral-600 sm:text-sm/6">None added.</p>
            @endforelse
        </div>
    </x-section>

    <x-save-bar :notice="$notice" :unsaved="$unsaved" />
</form>
