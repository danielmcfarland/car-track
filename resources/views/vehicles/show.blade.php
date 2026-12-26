@extends('layout')
@section('title', $vehicle->registration)
@section('content')
    <p><a href="{{ route('vehicles.index') }}">← Your cars</a></p>
    <h1><span class="plate">{{ $vehicle->registration }}</span> {{ $vehicle->make }} {{ $vehicle->model }}</h1>

    <section class="card">
        <h2>Details</h2>
        <dl>
            <div><dt>Make</dt><dd>{{ $vehicle->make ?? 'Unknown' }}</dd></div>
            <div><dt>Fuel type</dt><dd>{{ $vehicle->fuel_type ?? 'Unknown' }}</dd></div>
            <div><dt>Engine size</dt><dd>{{ $vehicle->engine_capacity ? number_format($vehicle->engine_capacity).' cc' : 'Not recorded' }}</dd></div>
            <div><dt>First registered</dt><dd>{{ $vehicle->first_registered_on?->format('F Y') ?? 'Unknown' }}</dd></div>
        </dl>
        <form class="row" method="post" action="{{ route('vehicles.update', $vehicle) }}">
            @csrf
            @method('patch')
            <label>Model
                <input name="model" value="{{ old('model', $vehicle->model) }}" maxlength="100">
            </label>
            <button class="secondary">Save model</button>
        </form>
    </section>

    <section class="card">
        <h2>Mileage</h2>
        <form class="row" method="post" action="{{ route('mileage.store', $vehicle) }}">
            @csrf
            <label>Date
                <input type="date" name="recorded_on" value="{{ old('recorded_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
            </label>
            <label>Miles
                <input type="number" name="mileage" value="{{ old('mileage') }}" min="0" max="9999999" inputmode="numeric" required>
            </label>
            <button>Add mileage</button>
        </form>
        @if ($records->isNotEmpty())
            <table>
                <thead><tr><th>Date</th><th class="number">Miles</th><th></th></tr></thead>
                <tbody>
                    @foreach ($records as $record)
                        <tr>
                            <td>{{ $record->recorded_on->format('j M Y') }}</td>
                            <td class="number">{{ number_format($record->mileage) }}</td>
                            <td class="number">
                                <form method="post" action="{{ route('mileage.destroy', [$vehicle, $record]) }}" onsubmit="return confirm('Delete this mileage record?')">
                                    @csrf
                                    @method('delete')
                                    <button class="link" aria-label="Delete record for {{ $record->recorded_on->format('j M Y') }}">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="muted">No mileage recorded yet.</p>
        @endif
    </section>

    <form method="post" action="{{ route('vehicles.destroy', $vehicle) }}" onsubmit="return confirm('Delete this car and all its mileage records?')">
        @csrf
        @method('delete')
        <button class="link danger">Delete this car</button>
    </form>
@endsection
