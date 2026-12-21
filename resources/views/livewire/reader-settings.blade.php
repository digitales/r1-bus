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
        <p class="muted">Save these two lines as <strong>howsmycommute.txt</strong> in the app's folder on the reader. Keep them private.</p>
        <code class="lines">{{ $readerFile }}</code>
        <button type="button" class="plain" wire:click="regenerateToken"
            wire:confirm="The reader will stop updating until you copy the new lines to it. Continue?">Regenerate</button>
    </section>
</div>
