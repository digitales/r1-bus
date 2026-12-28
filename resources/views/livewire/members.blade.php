<div class="space-y-12">
    @if ($notice)
        <x-banner>{{ $notice }}</x-banner>
    @endif

    @if ($invitation)
        <div class="rounded-lg bg-green-50 p-4 text-base/6 text-green-950 sm:text-sm/6" role="status">
            <p class="font-medium wrap-break-word">Send this link to {{ $invited }}</p>
            <p class="mt-1 text-pretty">They pick their own password with it. It works once, for {{ App\Accounts\People::INVITE_DAYS }} days, and lets in whoever opens it first, so send it to them alone. It is not shown again.</p>
            <div class="mt-3 flex items-center gap-2">
                <code id="invitation" class="min-w-0 flex-1 rounded-md bg-white px-3 py-2 break-all ring-1 ring-neutral-950/10">{{ $invitation }}</code>
                <x-button data-copy="#invitation"><span data-label>Copy</span></x-button>
            </div>
        </div>
    @endif

    <x-section title="Your household" hint="Everyone here sees the same dashboard and can change everything on these pages. Each person has their own password and their own link." class="border-t-0! pt-0!">
        <ul role="list" class="divide-y divide-neutral-950/5 text-base/6 sm:text-sm/6">
            @foreach ($people as $person)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5" wire:key="person-{{ $person['id'] }}">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium wrap-break-word">{{ $person['email'] }}{{ $person['id'] === $user->person ? ' (you)' : '' }}</p>
                        <p class="text-neutral-600">{{ $person['organiser'] ? 'Organiser' : 'Member' }}{{ $person['password'] === null ? ', has not joined yet' : '' }}</p>
                    </div>
                    @if ($user->organiser && $person['id'] !== $user->person)
                        <x-button wire:click="inviteAgain('{{ $person['id'] }}')" aria-label="New sign-in link for {{ $person['email'] }}">New sign-in link</x-button>
                        <x-remove label="Remove {{ $person['email'] }}" wire:click="remove('{{ $person['id'] }}')" wire:confirm="Remove {{ $person['email'] }}? They will be signed out and can no longer see anything here." />
                    @endif
                </li>
            @endforeach
        </ul>

        @if ($user->organiser)
            <form wire:submit="invite" class="mt-6 flex max-w-xl items-end gap-2">
                <x-field class="flex-1" label="Invite someone by email" model="email" type="email" autocomplete="off" placeholder="grandma@example.com" />
                <x-button type="submit" variant="primary" size="md">Make a link</x-button>
            </form>
            <p class="mt-2 max-w-[62ch] text-base/6 text-pretty text-neutral-600 sm:text-sm/6">Someone who forgot their password needs a new sign-in link too.{{ app(App\Services\Devices::class)->all() === [] ? '' : ' Removing someone does not change the links your devices use, so replace those too if they had them.' }}</p>
        @else
            <p class="mt-4 text-base/6 text-neutral-600 sm:text-sm/6">Only the organiser can invite or remove people.</p>
        @endif
    </x-section>

    @if ($user->owner)
        <x-section title="Other households" hint="Each has its own stops, school details, reminders and emails. You cannot see theirs here and they cannot see yours.">
            <ul role="list" class="divide-y divide-neutral-950/5 text-base/6 sm:text-sm/6">
                @foreach ($others as $id => $members)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5" wire:key="household-{{ $id }}">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium wrap-break-word">{{ $members[0]['email'] }}</p>
                            <p class="text-neutral-600">{{ count($members) }} {{ Str::plural('person', count($members)) }}{{ $members[0]['password'] === null ? ', has not joined yet' : '' }}</p>
                        </div>
                        <x-button wire:click="inviteAgain('{{ $members[0]['id'] }}')" aria-label="New sign-in link for {{ $members[0]['email'] }}">New sign-in link</x-button>
                        <x-remove label="Delete the household of {{ $members[0]['email'] }}" wire:click="deleteHousehold('{{ $id }}')" wire:confirm="Delete the household of {{ $members[0]['email'] }}? This deletes everyone's login and everything it has saved, and cannot be undone." />
                    </li>
                @endforeach
            </ul>
            <form wire:submit="startHousehold" @class(['flex max-w-xl items-end gap-2', 'mt-6' => $others])>
                <x-field class="flex-1" label="Start a household, by its organiser's email" model="newHousehold" type="email" autocomplete="off" />
                <x-button type="submit" size="md">Make a link</x-button>
            </form>
        </x-section>
    @endif
</div>
