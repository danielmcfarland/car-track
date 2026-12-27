<?php

namespace App\Http\Controllers;

use App\Exceptions\DvlaException;
use App\Models\Vehicle;
use App\Services\DvlaClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VehicleController extends Controller
{
    public function index(Request $request): View
    {
        // Oldest first, with cars the DVLA gave no date for at the end.
        $vehicles = $request->user()->vehicles()->with('latestMileage')
            ->orderByRaw('first_registered_on is null')
            ->orderBy('first_registered_on')
            ->orderBy('registration')
            ->get();

        return view('vehicles.index', [
            'vehicles' => $vehicles,
            'fuelCounts' => $vehicles->countBy(fn (Vehicle $vehicle) => $vehicle->fuelGroup())->sortDesc(),
            // Engine size => fuel => number of cars, smallest engine first and unrecorded sizes last.
            'engineCounts' => $vehicles
                ->sortBy(fn (Vehicle $vehicle) => $vehicle->engine_capacity ?: PHP_INT_MAX)
                ->groupBy(fn (Vehicle $vehicle) => $vehicle->engineSize())
                ->map(fn ($group) => $group->countBy(fn (Vehicle $vehicle) => $vehicle->fuelGroup())),
        ]);
    }

    public function store(Request $request, DvlaClient $dvla): RedirectResponse
    {
        $request->merge([
            'registration' => Vehicle::normaliseRegistration($request->string('registration')->toString()),
        ]);
        $data = $request->validate([
            'registration' => ['required', 'regex:/^[A-Z0-9]{2,7}$/'],
            'model' => ['nullable', 'string', 'max:100'],
        ], ['registration.regex' => 'Enter a valid UK registration, such as AB12 CDE.']);

        $vehicles = $request->user()->vehicles();

        if ($existing = (clone $vehicles)->firstWhere('registration', $data['registration'])) {
            return redirect()->route('vehicles.show', $existing)->with('status', 'You already have this car.');
        }

        try {
            $details = $dvla->lookup($data['registration']);
        } catch (DvlaException $e) {
            throw ValidationException::withMessages(['registration' => $e->getMessage()]);
        }

        // createOrFirst: a double-submitted form must not hit the unique index.
        $vehicle = $vehicles->createOrFirst(
            ['registration' => $data['registration']],
            [...$details, 'model' => $data['model'] ?? null],
        );

        return redirect()->route('vehicles.show', $vehicle)->with('status', 'Car added.');
    }

    public function show(Vehicle $vehicle): View
    {
        return view('vehicles.show', [
            'vehicle' => $vehicle,
            'records' => $vehicle->mileageRecords()->orderByDesc('recorded_on')->orderByDesc('id')->get(),
        ]);
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $vehicle->update($request->validate(['model' => ['nullable', 'string', 'max:100']]));

        return redirect()->route('vehicles.show', $vehicle)->with('status', 'Model saved.');
    }

    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        $vehicle->delete();

        return redirect()->route('vehicles.index')->with('status', 'Car deleted.');
    }
}
