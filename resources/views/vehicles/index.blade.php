@extends('layout')
@section('title', 'Your cars')
@section('content')
    <h1>Your cars</h1>

    <form class="card row" method="post" action="{{ route('vehicles.store') }}">
        @csrf
        <label>Registration
            <input class="plate" name="registration" value="{{ old('registration') }}" placeholder="AB12 CDE" maxlength="10" autocomplete="off" autocapitalize="characters" required>
        </label>
        <label>Model <span class="muted">(optional)</span>
            <input name="model" value="{{ old('model') }}" maxlength="100">
        </label>
        <button>Look up and add</button>
    </form>

    @forelse ($vehicles as $vehicle)
        <a class="card vehicle" href="{{ route('vehicles.show', $vehicle) }}">
            <span class="plate">{{ $vehicle->registration }}</span>
            <span>{{ $vehicle->make }} {{ $vehicle->model }}</span>
            <span class="muted">
                @if ($vehicle->latestMileage)
                    {{ number_format($vehicle->latestMileage->mileage) }} miles, {{ $vehicle->latestMileage->recorded_on->format('j M Y') }}
                @else
                    No mileage yet
                @endif
            </span>
        </a>
    @empty
        <p class="muted">No cars yet. Enter a registration above to add one.</p>
    @endforelse
@endsection
