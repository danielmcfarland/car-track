<?php

namespace App\Http\Controllers;

use App\Models\MileageRecord;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MileageRecordController extends Controller
{
    public function store(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $vehicle->mileageRecords()->create($request->validate([
            'recorded_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'mileage' => ['required', 'integer', 'min:0', 'max:9999999'],
        ], [], ['recorded_on' => 'date']));

        return redirect()->route('vehicles.show', $vehicle)->with('status', 'Mileage saved.');
    }

    public function destroy(Vehicle $vehicle, MileageRecord $mileageRecord): RedirectResponse
    {
        $mileageRecord->delete();

        return redirect()->route('vehicles.show', $vehicle)->with('status', 'Mileage record deleted.');
    }
}
