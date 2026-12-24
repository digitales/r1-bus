@if (! empty($email['from']) || ! empty($email['envelope_from']))
    <dl class="mt-1 text-base/6 wrap-break-word text-neutral-600 sm:text-sm/6">
        <div><dt class="inline">From</dt> <dd class="inline font-medium text-neutral-950">{{ $email['from'] ?: 'nobody named' }}</dd></div>
        @if (! empty($email['envelope_from']) && strcasecmp($email['envelope_from'], $email['from']) !== 0)
            <div><dt class="inline">Sent through</dt> <dd class="inline font-medium text-neutral-950">{{ $email['envelope_from'] }}</dd></div>
        @endif
    </dl>
    @if (($email['sender_check'] ?? null) === 'confirmed')
        <p class="mt-1 text-base/6 text-green-700 sm:text-sm/6">The sender was confirmed.</p>
    @elseif (($email['sender_check'] ?? null) === 'unknown')
        <p class="mt-1 text-base/6 text-pretty text-red-700 sm:text-sm/6">Not an allowed sender, so check this really is from the school.</p>
    @else
        <p class="mt-1 text-base/6 text-pretty text-red-700 sm:text-sm/6">The sender was not confirmed, and an address can be faked, so check this really is from the school.</p>
    @endif
@endif
