<?php

use App\Filament\Pages\ManageSettings;
use App\Livewire\Kiosk\StartScreen;
use App\Livewire\Kiosk\WallPanelScreen;
use App\Models\Setting;
use App\Models\User;
use App\Models\WallPanel;
use App\Services\DoorbellService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    Cache::flush();
    Setting::setMany([
        'homey_base_url' => 'http://192.168.1.50',
        'homey_api_key' => 'test-token',
        'weather_lat' => '52.3676',
        'weather_lon' => '4.9041',
    ]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('Setting sleepMode defaults to 23:00-06:00 and evaluates overnight, same-day, and disabled windows accurately', function (): void {
    expect(Setting::sleepModeSettings())->toBe([
        'enabled' => true,
        'start' => '23:00',
        'end' => '06:00',
    ]);

    // Default overnight window: 23:00 -> 06:00
    expect(Setting::isSleepModeActive(Carbon::create(2026, 11, 8, 22, 59, 0, 'Europe/Amsterdam')))->toBeFalse()
        ->and(Setting::isSleepModeActive(Carbon::create(2026, 11, 8, 23, 0, 0, 'Europe/Amsterdam')))->toBeTrue()
        ->and(Setting::isSleepModeActive(Carbon::create(2026, 11, 9, 0, 0, 0, 'Europe/Amsterdam')))->toBeTrue()
        ->and(Setting::isSleepModeActive(Carbon::create(2026, 11, 9, 5, 59, 0, 'Europe/Amsterdam')))->toBeTrue()
        ->and(Setting::isSleepModeActive(Carbon::create(2026, 11, 9, 6, 0, 0, 'Europe/Amsterdam')))->toBeFalse()
        ->and(Setting::isSleepModeActive(Carbon::create(2026, 11, 9, 14, 0, 0, 'Europe/Amsterdam')))->toBeFalse();

    // Same-day window: 01:00 -> 05:30 (with single-digit hour normalization)
    Setting::setMany([
        'sleep_mode_start' => '1:00',
        'sleep_mode_end' => '05:30:00',
    ]);

    expect(Setting::sleepModeSettings())->toBe([
        'enabled' => true,
        'start' => '01:00',
        'end' => '05:30',
    ]);

    expect(Setting::isSleepModeActive(Carbon::create(2026, 11, 9, 0, 59, 0, 'Europe/Amsterdam')))->toBeFalse()
        ->and(Setting::isSleepModeActive(Carbon::create(2026, 11, 9, 1, 0, 0, 'Europe/Amsterdam')))->toBeTrue()
        ->and(Setting::isSleepModeActive(Carbon::create(2026, 11, 9, 5, 29, 0, 'Europe/Amsterdam')))->toBeTrue()
        ->and(Setting::isSleepModeActive(Carbon::create(2026, 11, 9, 5, 30, 0, 'Europe/Amsterdam')))->toBeFalse();

    // Equal start and end time never blacks out screen
    Setting::setMany([
        'sleep_mode_start' => '23:00',
        'sleep_mode_end' => '23:00',
    ]);
    expect(Setting::isSleepModeActive(Carbon::create(2026, 11, 8, 23, 0, 0, 'Europe/Amsterdam')))->toBeFalse();

    // Disabled toggle turns sleep mode off regardless of time
    Setting::setMany([
        'sleep_mode_enabled' => '0',
        'sleep_mode_start' => '23:00',
        'sleep_mode_end' => '06:00',
    ]);
    expect(Setting::sleepModeSettings()['enabled'])->toBeFalse()
        ->and(Setting::isSleepModeActive(Carbon::create(2026, 11, 9, 2, 0, 0, 'Europe/Amsterdam')))->toBeFalse();
});

test('ManageSettings configures Slaapstand schedule, validates distinct times, and persists toggle state', function (): void {
    $admin = User::factory()->create([
        'email' => 'admin@heimdall.local',
        'is_active' => true,
        'is_admin' => true,
    ]);

    $this->actingAs($admin);

    // Loads default Slaapstand values (enabled, 23:00 - 06:00)
    Livewire::test(ManageSettings::class)
        ->assertSchemaStateSet([
            'sleep_mode_enabled' => true,
            'sleep_mode_start' => '23:00',
            'sleep_mode_end' => '06:00',
        ])
        ->fillForm([
            'homey_base_url' => 'http://192.168.1.50',
            'homey_api_key' => 'test-token',
            'rain_window_minutes' => 75,
            'sleep_mode_enabled' => true,
            'sleep_mode_start' => '22:30',
            'sleep_mode_end' => '22:30',
        ])
        ->call('save')
        ->assertHasFormErrors(['sleep_mode_end']);

    // Saves valid custom schedule
    Livewire::test(ManageSettings::class)
        ->fillForm([
            'homey_base_url' => 'http://192.168.1.50',
            'homey_api_key' => 'test-token',
            'rain_window_minutes' => 75,
            'sleep_mode_enabled' => true,
            'sleep_mode_start' => '22:30',
            'sleep_mode_end' => '07:15',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Instellingen opgeslagen');

    expect(Setting::sleepModeSettings())->toBe([
        'enabled' => true,
        'start' => '22:30',
        'end' => '07:15',
    ]);

    // Disabling toggle persists enabled=false while keeping saved start/end times
    Livewire::test(ManageSettings::class)
        ->fillForm([
            'homey_base_url' => 'http://192.168.1.50',
            'homey_api_key' => 'test-token',
            'rain_window_minutes' => 75,
            'sleep_mode_enabled' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Setting::sleepModeSettings())->toBe([
        'enabled' => false,
        'start' => '22:30',
        'end' => '07:15',
    ]);
});

test('StartScreen renders completely black without weather, icons, or prompts during sleep mode and resumes after', function (): void {
    Http::fake([
        'https://gpsgadget.buienradar.nl/*' => Http::response("000|06:00\n109|06:30\n", 200),
        'https://api.open-meteo.com/*' => Http::response([
            'current' => [
                'temperature_2m' => 4.2,
                'apparent_temperature' => 1.5,
                'weather_code' => 3,
                'is_day' => 1,
            ],
            'hourly' => [
                'time' => ['2026-11-09T04:00'],
                'temperature_2m' => [-1.0],
            ],
        ], 200),
        'http://192.168.1.50/api/app/com.trashchecker/trashcollectiondays' => Http::response([
            ['type' => 'REST', 'localText' => 'Restafval', 'dates' => ['2026-11-09T00:00:00.000Z']],
        ], 200),
    ]);

    // At 23:30 (inside default 23:00-06:00 sleep mode): completely black, no weather/icons/text, zero HTTP calls
    Carbon::setTestNow(Carbon::create(2026, 11, 8, 23, 30, 0, 'Europe/Amsterdam'));

    $component = Livewire::test(StartScreen::class)
        ->assertSet('isSleepModeActive', true)
        ->assertSeeHtml('data-sleep-mode="active"')
        ->assertDontSee('Tik voor bediening')
        ->assertDontSeeHtml('<svg');

    $component->call('refreshDashboard')
        ->assertSet('isSleepModeActive', true)
        ->assertSet('outdoorWeather', null)
        ->assertSet('dashboardItems', [])
        ->assertDontSee('4,2°C')
        ->assertDontSee('Krabben')
        ->assertDontSee('Paraplu')
        ->assertDontSee('Rest')
        ->assertDontSee('Tik voor bediening')
        ->assertDontSeeHtml('<svg');

    Http::assertNothingSent();

    // Tapping the pitch-black screen still opens /hub, and alarm query param still redirects to /entry
    $component->call('openHub')->assertRedirect('/hub');
    $this->get('/?alarm=true')->assertRedirect('/entry?alarm=true');

    // At 06:00 (sleep mode ends): pollDashboard wakes up and renders weather & alerts
    Carbon::setTestNow(Carbon::create(2026, 11, 9, 6, 0, 0, 'Europe/Amsterdam'));

    $component->call('pollDashboard')
        ->assertSet('isSleepModeActive', false)
        ->assertDontSeeHtml('data-sleep-mode="active"')
        ->assertSee('4,2°C')
        ->assertSee('Krabben');

    // At 23:00 next evening: pollDashboard transitions back into pitch-black sleep mode
    Carbon::setTestNow(Carbon::create(2026, 11, 9, 23, 0, 0, 'Europe/Amsterdam'));

    $component->call('pollDashboard')
        ->assertSet('isSleepModeActive', true)
        ->assertSet('outdoorWeather', null)
        ->assertSet('dashboardItems', [])
        ->assertSeeHtml('data-sleep-mode="active"')
        ->assertDontSee('4,2°C')
        ->assertDontSee('Tik voor bediening')
        ->assertDontSeeHtml('<svg');
});

test('WallPanelScreen standby is completely black during sleep mode while tap-to-wake and doorbell popup still work', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 11, 9, 1, 30, 0, 'Europe/Amsterdam'));

    Http::fake([
        'https://gpsgadget.buienradar.nl/*' => Http::response("000|01:30\n109|02:00\n", 200),
        'https://api.open-meteo.com/*' => Http::response([
            'current' => [
                'temperature_2m' => 2.4,
                'apparent_temperature' => -1.1,
                'weather_code' => 3,
                'is_day' => 0,
            ],
            'hourly' => [
                'time' => ['2026-11-09T04:00'],
                'temperature_2m' => [-2.0],
            ],
        ], 200),
        'http://192.168.1.50/api/app/com.trashchecker/trashcollectiondays' => Http::response([
            ['type' => 'REST', 'localText' => 'Restafval', 'dates' => ['2026-11-09T00:00:00.000Z']],
        ], 200),
        'http://192.168.1.50/*' => Http::response([], 200),
    ]);

    $panels = WallPanel::ensureDefaultsExist();
    /** @var WallPanel $firstFloor */
    $firstFloor = $panels->firstWhere('slug', 'eerste-verdieping');

    $screen = Livewire::test(WallPanelScreen::class, ['wallPanel' => $firstFloor])
        ->assertSet('isAsleep', true)
        ->assertSet('isSleepModeActive', true)
        ->call('refreshSidebar')
        ->assertSeeHtml('data-sleep-mode="active"')
        ->assertDontSee('2,4°C')
        ->assertDontSee('Krabben')
        ->assertDontSee('Paraplu')
        ->assertDontSee('Rest')
        ->assertDontSee('Tik voor bediening')
        ->assertDontSeeHtml('<svg');

    // Tapping wakes up the full 8-block menu (with sidebar weather still available)
    $screen->call('wakeUp')
        ->assertSet('isAsleep', false)
        ->assertSee('Eerste Verdieping')
        ->assertSee('2,4°C');

    // Returning to standby goes back to completely black
    $screen->call('enterSleepMode')
        ->assertSet('isAsleep', true)
        ->assertSeeHtml('data-sleep-mode="active"')
        ->assertDontSee('2,4°C')
        ->assertDontSeeHtml('<svg');

    // Doorbell ring still wakes the screen during sleep mode
    app(DoorbellService::class)->ring(source: 'homey-webhook');

    $screen->call('checkDoorbell')
        ->assertSet('doorbellActive', true)
        ->assertSee('ER WORDT AANGEBELD');
});

test('WallPanelScreen transitions smoothly into and out of sleep mode via unified keep-alive polling without colliding poll directives', function (): void {
    Http::fake([
        'https://gpsgadget.buienradar.nl/*' => Http::response("000|22:55\n000|23:00\n", 200),
        'https://api.open-meteo.com/*' => Http::response([
            'current' => [
                'temperature_2m' => 5.1,
                'apparent_temperature' => 3.0,
                'weather_code' => 3,
                'is_day' => 0,
            ],
            'hourly' => [
                'time' => ['2026-11-09T04:00'],
                'temperature_2m' => [4.0],
            ],
        ], 200),
        'http://192.168.1.50/*' => Http::response([], 200),
    ]);

    $panels = WallPanel::ensureDefaultsExist();
    /** @var WallPanel $firstFloor */
    $firstFloor = $panels->firstWhere('slug', 'eerste-verdieping');

    // 22:59 -> Awake standby showing outdoor weather, single unified keep-alive poll
    Carbon::setTestNow(Carbon::create(2026, 11, 8, 22, 59, 0, 'Europe/Amsterdam'));

    $screen = Livewire::test(WallPanelScreen::class, ['wallPanel' => $firstFloor])
        ->assertSeeHtml('wire:poll.keep-alive.2s="pollWallPanel"')
        ->assertDontSeeHtml('wire:poll.60s')
        ->call('refreshSidebar')
        ->assertSet('isSleepModeActive', false)
        ->assertSee('5,1°C');

    // 23:00 -> Even the 2s pollWallPanel immediately transitions standby to pitch-black sleep mode
    Carbon::setTestNow(Carbon::create(2026, 11, 8, 23, 0, 0, 'Europe/Amsterdam'));

    $screen->call('pollWallPanel')
        ->assertSet('isSleepModeActive', true)
        ->assertSeeHtml('data-sleep-mode="active"')
        ->assertDontSee('5,1°C')
        ->assertDontSeeHtml('<svg');

    // 06:00 -> pollWallPanel wakes standby back up and displays weather again
    Carbon::setTestNow(Carbon::create(2026, 11, 9, 6, 0, 0, 'Europe/Amsterdam'));

    $screen->call('pollWallPanel')
        ->assertSet('isSleepModeActive', false)
        ->assertDontSeeHtml('data-sleep-mode="active"')
        ->assertSee('5,1°C');
});
