{{-- Outside any Livewire component, so 2,600 stations are not sent again with every update. --}}
<datalist id="stations">
    @foreach (app(\App\Trains\Stations::class)->all() as $station)
        <option value="{{ $station->label() }}"></option>
    @endforeach
</datalist>
