<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VehicleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.dvla.key' => 'test-key']);
        Http::preventStrayRequests();
    }

    private function vehicleFor(User $user): Vehicle
    {
        return $user->vehicles()->create(['registration' => 'AB12CDE', 'make' => 'FORD']);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/vehicles')->assertRedirect('/login');
        $this->get('/login')->assertOk();
    }

    public function test_a_car_is_looked_up_and_stored(): void
    {
        Http::fake(['*' => Http::response([
            'registrationNumber' => 'AB12CDE',
            'make' => 'FORD',
            'fuelType' => 'PETROL',
            'engineCapacity' => 1596,
            'monthOfFirstRegistration' => '2012-05',
        ])]);
        $user = User::factory()->create();

        $this->actingAs($user)->post('/vehicles', ['registration' => 'ab12 cde', 'model' => 'Focus'])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://driver-vehicle-licensing.api.gov.uk/vehicle-enquiry/v1/vehicles'
            && $request->hasHeader('x-api-key', 'test-key')
            && $request->data() === ['registrationNumber' => 'AB12CDE']);

        $vehicle = $user->vehicles()->sole();
        $this->get("/vehicles/$vehicle->id")
            ->assertSeeInOrder(['AB12CDE', 'FORD', 'Focus', 'PETROL', '1,596 cc', 'May 2012']);

        // Adding it again neither duplicates it nor spends another lookup.
        $this->post('/vehicles', ['registration' => 'AB12CDE'])->assertRedirect("/vehicles/$vehicle->id");
        $this->assertSame(1, $user->vehicles()->count());
        Http::assertSentCount(1);
    }

    public function test_the_dashboard_shows_details_and_sorts_by_first_registration(): void
    {
        $user = User::factory()->create();
        $user->vehicles()->createMany([
            ['registration' => 'AA1NONE', 'make' => 'TESLA'],
            ['registration' => 'BB20NEW', 'fuel_type' => 'DIESEL', 'engine_capacity' => 1968, 'first_registered_on' => '2020-03-01'],
            ['registration' => 'CC12OLD', 'fuel_type' => 'PETROL', 'engine_capacity' => 1596, 'first_registered_on' => '2012-05-01'],
        ]);

        $this->actingAs($user)->get('/vehicles')->assertSeeInOrder([
            'CC12OLD', 'May 2012', '1,596 cc', 'PETROL',
            'BB20NEW', 'March 2020', '1,968 cc', 'DIESEL',
            'AA1NONE', 'Unknown', 'Not recorded', 'Unknown',
        ]);
    }

    public function test_the_dashboard_charts_count_cars_by_fuel_and_engine_size(): void
    {
        $user = User::factory()->create();
        $user->vehicles()->create(['registration' => 'A1', 'fuel_type' => 'ELECTRICITY']);
        $this->actingAs($user)->get('/vehicles')->assertDontSee('Cars by fuel type');

        $user->vehicles()->createMany([
            ['registration' => 'A2', 'fuel_type' => 'DIESEL', 'engine_capacity' => 1968],
            ['registration' => 'A3', 'fuel_type' => 'PETROL', 'engine_capacity' => 1998],
            ['registration' => 'A4', 'fuel_type' => 'PETROL', 'engine_capacity' => 1596],
            ['registration' => 'A5', 'fuel_type' => 'PETROL', 'engine_capacity' => 1598],
            ['registration' => 'A6', 'fuel_type' => 'STEAM', 'engine_capacity' => 999],
        ]);

        $response = $this->get('/vehicles')->assertSee('Cars by fuel type');
        $this->assertEquals(
            ['PETROL' => 3, 'DIESEL' => 1, 'ELECTRICITY' => 1, 'OTHER' => 1],
            $response->viewData('fuelCounts')->all(),
        );
        $this->assertSame('PETROL', $response->viewData('fuelCounts')->keys()->first());
        $engines = $response->viewData('engineCounts');
        $this->assertSame(['1.0 L', '1.6 L', '2.0 L', 'Not recorded'], $engines->keys()->all());
        $this->assertSame(['PETROL' => 2], $engines['1.6 L']->all());
        $this->assertEquals(['PETROL' => 1, 'DIESEL' => 1], $engines['2.0 L']->all());
        $response->assertSee('2.0 L, Diesel: 1 car')->assertSee('1.6 L, Petrol: 2 cars');
    }

    #[DataProvider('failures')]
    public function test_dvla_failures_are_reported_and_store_nothing(int $status, string $message): void
    {
        Http::fake(['*' => Http::response(['errors' => [['status' => (string) $status]]], $status)]);

        $this->actingAs(User::factory()->create())->post('/vehicles', ['registration' => 'AB12CDE'])
            ->assertSessionHasErrors(['registration' => $message]);
        $this->assertDatabaseEmpty('vehicles');
    }

    public static function failures(): array
    {
        return [
            [404, 'The DVLA has no vehicle with that registration.'],
            [403, 'The DVLA rejected the API key. Check DVLA_API_KEY.'],
            [429, 'Too many DVLA lookups. Please wait a moment and try again.'],
            [503, 'The DVLA service is unavailable. Please try again later.'],
        ];
    }

    public function test_an_invalid_registration_is_not_sent_to_the_dvla(): void
    {
        $this->actingAs(User::factory()->create())->post('/vehicles', ['registration' => 'not a plate!'])
            ->assertSessionHasErrors('registration');
        Http::assertNothingSent();
    }

    public function test_model_can_be_edited(): void
    {
        $user = User::factory()->create();
        $vehicle = $this->vehicleFor($user);

        $this->actingAs($user)->patch("/vehicles/$vehicle->id", ['model' => 'Fiesta']);

        $this->assertSame('Fiesta', $vehicle->fresh()->model);
    }

    public function test_mileage_can_be_recorded_and_deleted(): void
    {
        $user = User::factory()->create();
        $vehicle = $this->vehicleFor($user);
        $url = "/vehicles/$vehicle->id/mileage";

        $this->actingAs($user);
        $this->post($url, ['recorded_on' => '2024-06-01', 'mileage' => 20000])->assertSessionHasNoErrors();
        $this->post($url, ['recorded_on' => '2023-06-01', 'mileage' => 12345])->assertSessionHasNoErrors();
        $this->post($url, ['recorded_on' => now()->addDays(2)->toDateString(), 'mileage' => 1])->assertSessionHasErrors('recorded_on');
        $this->post($url, ['recorded_on' => '2024-06-01', 'mileage' => -1])->assertSessionHasErrors('mileage');

        $this->get("/vehicles/$vehicle->id")->assertSeeInOrder(['20,000', '12,345']);
        $this->get('/vehicles')->assertSee('20,000 miles, 1 Jun 2024');

        $this->delete("$url/{$vehicle->latestMileage->id}");
        $this->assertSame([12345], $vehicle->mileageRecords()->pluck('mileage')->all());

        $this->delete("/vehicles/$vehicle->id");
        $this->assertDatabaseEmpty('vehicles');
        $this->assertDatabaseEmpty('mileage_records');
    }

    public function test_users_cannot_touch_each_others_cars(): void
    {
        $vehicle = $this->vehicleFor(User::factory()->create());
        $record = $vehicle->mileageRecords()->create(['recorded_on' => '2024-01-01', 'mileage' => 1]);
        $other = User::factory()->create();
        $own = $this->vehicleFor($other);

        $this->actingAs($other);
        $this->get("/vehicles/$vehicle->id")->assertNotFound();
        $this->patch("/vehicles/$vehicle->id", ['model' => 'x'])->assertNotFound();
        $this->delete("/vehicles/$vehicle->id")->assertNotFound();
        $this->post("/vehicles/$vehicle->id/mileage", ['recorded_on' => '2024-01-01', 'mileage' => 1])->assertNotFound();
        $this->delete("/vehicles/$own->id/mileage/$record->id")->assertNotFound();
        $this->assertModelExists($record);
    }
}
