<?php

use Illuminate\Foundation\Exceptions\RegisterErrorViewPaths;
use Illuminate\Support\Facades\Route;

test('500 error page renders black screen with dutch message and 60-second refresh', function (): void {
    config()->set('app.debug', false);

    Route::get('/_test/error-500', function (): never {
        throw new RuntimeException('Simulated NAS Docker error');
    });

    $this->get('/_test/error-500')
        ->assertStatus(500)
        ->assertSee('Er is een tijdelijk probleem')
        ->assertSee('background-color: #000000;', false)
        ->assertSee('<meta http-equiv="refresh" content="60">', false)
        ->assertSee('60000', false);
});

test('503 error page renders black screen with dutch update message and 60-second refresh', function (): void {
    config()->set('app.debug', false);

    Route::get('/_test/error-503', function (): never {
        abort(503);
    });

    $this->get('/_test/error-503')
        ->assertStatus(503)
        ->assertSee('We zijn even aan het updaten')
        ->assertSee('background-color: #000000;', false)
        ->assertSee('<meta http-equiv="refresh" content="60">', false)
        ->assertSee('60000', false);
});

test('maintenance prerender view errors::503 renders standalone custom 503 page', function (): void {
    (new RegisterErrorViewPaths)();

    $html = view('errors::503', ['retryAfter' => 60])->render();

    expect($html)
        ->toContain('We zijn even aan het updaten')
        ->toContain('background-color: #000000;')
        ->toContain('<meta http-equiv="refresh" content="60">')
        ->toContain('60000');
});

test('static nginx fallback error pages match the 500 and 503 requirements', function (): void {
    $html500 = file_get_contents(public_path('errors/500.html'));
    $html503 = file_get_contents(public_path('errors/503.html'));

    expect($html500)
        ->toBeString()
        ->toContain('Er is een tijdelijk probleem')
        ->toContain('background-color: #000000;')
        ->toContain('<meta http-equiv="refresh" content="60">')
        ->toContain('60000');

    expect($html503)
        ->toBeString()
        ->toContain('We zijn even aan het updaten')
        ->toContain('background-color: #000000;')
        ->toContain('<meta http-equiv="refresh" content="60">')
        ->toContain('60000');
});

test('api routes still return json on 500 errors', function (): void {
    config()->set('app.debug', false);

    Route::get('/api/_test/error-500', function (): never {
        throw new RuntimeException('Simulated API failure');
    });

    $this->get('/api/_test/error-500')
        ->assertStatus(500)
        ->assertJsonStructure(['message']);
});
