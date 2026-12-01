<?php

namespace App\Livewire\Kiosk;

use App\Models\Setting;
use App\Services\HomeyService;
use App\Services\TrashService;
use App\Services\WeatherService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.kiosk')]
#[Title('Start | Heimdall Kiosk')]
class StartScreen extends Component
{
    public bool $isConfigured = true;

    public bool $isSleepModeActive = false;

    /** @var array{enabled: bool, start: string, end: string, timezone: string} */
    public array $sleepMode = [
        'enabled' => true,
        'start' => '23:00',
        'end' => '06:00',
        'timezone' => 'Europe/Amsterdam',
    ];

    public ?int $lastDashboardRefreshAt = null;

    /** @var array{tempLabel: string, feelsLikeLabel: string|null, icon: string|null, conditionLabel: string|null}|null */
    public ?array $outdoorWeather = null;

    /** @var array<int, array<string, mixed>> */
    public array $dashboardItems = [];

    public function mount(): void
    {
        if (request()->query('alarm') === 'true') {
            $this->redirect('/entry?alarm=true');

            return;
        }

        $this->isConfigured = app(HomeyService::class)->isConfigured();
        $this->syncSleepModeState();
    }

    protected function syncSleepModeState(): void
    {
        $this->sleepMode = [
            ...Setting::sleepModeSettings(),
            'timezone' => (string) config('app.timezone', 'Europe/Amsterdam'),
        ];
        $this->isSleepModeActive = $this->isConfigured && Setting::isSleepModeActive();
    }

    public function pollDashboard(): void
    {
        $this->isConfigured = app(HomeyService::class)->isConfigured();
        $this->syncSleepModeState();

        if (! $this->isConfigured || $this->isSleepModeActive) {
            $this->outdoorWeather = null;
            $this->dashboardItems = [];
            $this->lastDashboardRefreshAt = null;

            return;
        }

        if ($this->lastDashboardRefreshAt === null || (now()->timestamp - $this->lastDashboardRefreshAt) >= 300) {
            $this->refreshDashboard();
        }
    }

    public function refreshDashboard(): void
    {
        $homey = app(HomeyService::class);
        $weather = app(WeatherService::class);
        $trash = app(TrashService::class);

        $this->isConfigured = $homey->isConfigured();
        $this->syncSleepModeState();

        if (! $this->isConfigured || $this->isSleepModeActive) {
            $this->outdoorWeather = null;
            $this->dashboardItems = [];
            $this->lastDashboardRefreshAt = null;

            return;
        }

        $now = now();
        $forecast = $weather->fetchForecast($now);
        $collections = $homey->getTrashCollections();

        $this->outdoorWeather = $weather->getOutdoorTempSummary($forecast['frost']);

        $items = [];
        $frostAlert = $weather->getActiveFrostAlert($forecast['frost'], $now);
        if ($frostAlert !== null) {
            $items[] = $frostAlert;
        }

        $rainAlert = $weather->getActiveRainAlert($forecast['points'], $now, [
            'windowMinutes' => $forecast['windowMinutes'],
        ]);
        if ($rainAlert !== null) {
            $items[] = $rainAlert;
        }

        $trashItems = array_slice($trash->getActiveTrashContainers($collections, $now), 0, 2);
        array_push($items, ...$trashItems);

        $this->dashboardItems = $items;
        $this->lastDashboardRefreshAt = $now->timestamp;
    }

    public function openHub(): void
    {
        $this->redirect('/hub', navigate: true);
    }

    public function render()
    {
        $this->syncSleepModeState();

        return view('livewire.kiosk.start-screen');
    }
}
