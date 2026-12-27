@php
    $fuels = array_intersect_key(App\Models\Vehicle::FUEL_GROUPS, $fuelCounts->all());
    // One scale for both charts, so bar lengths can be compared between them.
    $max = max($fuelCounts->max(), $engineCounts->max(fn ($counts) => $counts->sum()));
    $name = fn (string $fuel) => ucfirst(strtolower($fuel));
@endphp
<section class="card">
    <div class="charts">
        <div>
            <h2>Cars by fuel type</h2>
            @foreach ($fuelCounts as $fuel => $count)
                <div class="chart-row">
                    <span>{{ $name($fuel) }}</span>
                    <div class="bar">
                        <span class="segment fuel-{{ $fuels[$fuel] }}" style="--share: {{ $count / $max }}" role="img" tabindex="0" aria-label="{{ $name($fuel) }}: {{ $count }} {{ Str::plural('car', $count) }}"></span>
                        <span class="total">{{ $count }}</span>
                    </div>
                </div>
            @endforeach
        </div>
        <div>
            <h2>Cars by engine size</h2>
            @foreach ($engineCounts as $size => $counts)
                <div class="chart-row">
                    <span>{{ $size }}</span>
                    <div class="bar">
                        @foreach ($fuels as $fuel => $class)
                            @if ($count = $counts[$fuel] ?? 0)
                                <span class="segment fuel-{{ $class }}" style="--share: {{ $count / $max }}" role="img" tabindex="0" aria-label="{{ $size }}, {{ $name($fuel) }}: {{ $count }} {{ Str::plural('car', $count) }}"></span>
                            @endif
                        @endforeach
                        <span class="total">{{ $counts->sum() }}</span>
                    </div>
                </div>
            @endforeach
            @if (count($fuels) > 1)
                <ul class="legend" aria-label="Fuel type colours">
                    @foreach ($fuels as $fuel => $class)
                        <li class="fuel-{{ $class }}">{{ $name($fuel) }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
    <details class="chart-table">
        <summary>Show as a table</summary>
        <table>
            <thead>
                <tr>
                    <th>Engine size</th>
                    @foreach ($fuels as $fuel => $class)
                        <th class="number">{{ $name($fuel) }}</th>
                    @endforeach
                    <th class="number">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($engineCounts as $size => $counts)
                    <tr>
                        <td>{{ $size }}</td>
                        @foreach ($fuels as $fuel => $class)
                            <td class="number">{{ $counts[$fuel] ?? 0 }}</td>
                        @endforeach
                        <td class="number">{{ $counts->sum() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </details>
</section>
