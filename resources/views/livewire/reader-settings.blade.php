<div>
    <section class="card">
        <h2>Reader settings</h2>
        <p class="muted">Term dates, days off, stops and bus times. The README explains each field.</p>
        <form wire:submit="save">
            <textarea wire:model="json" rows="18" class="mono" spellcheck="false" aria-label="Reader settings"></textarea>
            @foreach ($problems as $problem)
                <p class="error" role="alert">{{ $problem }}</p>
            @endforeach
            @if ($notice)
                <p class="notice" role="status">{{ $notice }}</p>
            @endif
            <p class="actions"><button type="submit">Save</button></p>
        </form>
    </section>

    <section class="card">
        <h2>Connect the reader</h2>
        <p class="muted">The app file has this site's address and your private token inside, so don't share it.</p>
        <ol>
            <li>Copy <strong>howsmycommute.xtapp</strong> to the top folder of the reader's SD card.</li>
            <li>On the reader, open it from All Files to install it.</li>
            <li>In Settings, Display, set Off wallpaper to Default.</li>
            <li>Open the app and tap "Use as lock screen".</li>
        </ol>
        <p class="actions">
            <a class="button" href="{{ route('reader.app') }}">Download the app</a>
            <button type="button" class="plain" wire:click="regenerateToken"
                wire:confirm="The reader will stop updating until you download and install the app again. Continue?">Replace the token</button>
        </p>
    </section>
</div>
