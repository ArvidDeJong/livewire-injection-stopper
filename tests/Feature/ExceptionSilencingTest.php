<?php

declare(strict_types=1);

use Darvis\LivewireInjectionStopper\Events\RequestBlocked;
use Darvis\LivewireInjectionStopper\Exceptions\SilentExceptionHandler;
use Darvis\LivewireInjectionStopper\Middleware\BlockInjectionAttempts;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\MissingFileUploadsTraitException;
use Livewire\Features\SupportLifecycleHooks\DirectlyCallingLifecycleHooksNotAllowedException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

class ArrayAssigningComponent extends Component
{
    public string $title = '';

    public function assignArray(): void
    {
        // What Livewire's hydration does with a manipulated payload: an array into a typed property.
        $this->title = ['not', 'a', 'string'];
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

/**
 * A reportable callback registered after the package's own; it collects what still gets reported.
 *
 * @param  array<int, Throwable>  $seen
 */
function spyOnReporting(ExceptionHandler $handler, array &$seen): void
{
    $handler->reportable(function (Throwable $e) use (&$seen): void {
        $seen[] = $e;
    });
}

/**
 * Exceptions that reach a reportable callback registered after the package's own.
 *
 * @return array<int, Throwable>
 */
function reportedExceptions(Throwable ...$exceptions): array
{
    $seen = [];
    spyOnReporting(app(ExceptionHandler::class), $seen);

    foreach ($exceptions as $exception) {
        app(ExceptionHandler::class)->report($exception);
    }

    return $seen;
}

it('answers a locked property exception with the block response, whoever rendered it', function (bool $debug) {
    config(['app.debug' => $debug]);
    Event::fake([RequestBlocked::class]);
    Route::middleware(BlockInjectionAttempts::class)->get('/locked', fn () => throw new CannotUpdateLockedPropertyException('isAdmin'));

    $this->get('/locked')->assertForbidden()->assertSee('Access Denied');

    Event::assertDispatched(RequestBlocked::class, fn (RequestBlocked $event) => $event->reason === RequestBlocked::LOCKED_PROPERTY
        && $event->exception instanceof CannotUpdateLockedPropertyException);
})->with(['debug on' => true, 'debug off' => false]);

it('keeps the locked property exception out of the reporting pipeline', function () {
    $locked = new CannotUpdateLockedPropertyException('isAdmin');
    $other = new RuntimeException('Something else');

    expect(reportedExceptions($locked, $other))->toBe([$other]);
});

it('keeps the silenced exceptions out of the default error log', function (Throwable $exception) {
    // Issue #1: up to 1.2.x only a renderable() hook existed, so the block response was sent
    // while Laravel still reported the exception: a production.ERROR line, and Sentry.
    // Debug mode, because Livewire 4.4.8+ stops reporting the locked property itself without it.
    config(['app.debug' => true]);
    Log::spy();

    app(ExceptionHandler::class)->report($exception);

    Log::shouldNotHaveReceived('error');
})->with([
    'locked property' => fn () => new CannotUpdateLockedPropertyException('count'),
    'forged upload' => fn () => new MissingFileUploadsTraitException(new ArrayAssigningComponent),
]);

it('silences a TypeError raised while Livewire assigns an array to a typed property', function () {
    // Livewire 3's test harness rebinds the exception handler to an anonymous class, so keep the real one.
    $handler = app(ExceptionHandler::class);
    $seen = [];
    spyOnReporting($handler, $seen);

    try {
        Livewire::test(ArrayAssigningComponent::class)->call('assignArray');
    } catch (TypeError $e) {
        expect($e->getMessage())->toContain('Cannot assign array to property');
        expect(SilentExceptionHandler::shouldSilence($e))->toBeTrue();

        $handler->report($e);
        expect($seen)->toBe([]);

        return;
    }

    $this->fail('Expected a TypeError from the array assignment.');
});

it('still reports a TypeError that has nothing to do with Livewire', function () {
    $outside = new TypeError('Cannot assign array to property App\Models\User::$name of type string');

    expect(SilentExceptionHandler::shouldSilence($outside))->toBeFalse();
    expect(SilentExceptionHandler::shouldSilence(new RuntimeException('Cannot assign array to property')))->toBeFalse();
    expect(reportedExceptions($outside))->toBe([$outside]);

    Route::middleware(BlockInjectionAttempts::class)->get('/boom', fn () => throw new TypeError('Something else'));

    $this->get('/boom')->assertStatus(500);
});

it('lists the silenced exceptions for dontReport', function () {
    expect(SilentExceptionHandler::getDontReport())->toBe([
        CannotUpdateLockedPropertyException::class,
        MissingFileUploadsTraitException::class,
        DirectlyCallingLifecycleHooksNotAllowedException::class,
    ]);
});

/**
 * Exceptions that only a forged Livewire call produces.
 *
 * @return array<string, array{0: Closure(): Throwable}>
 */
dataset('forged calls', [
    'an upload on a component without a file field' => [fn () => new MissingFileUploadsTraitException(new ArrayAssigningComponent)],
    'a lifecycle hook called as an action' => [fn () => new DirectlyCallingLifecycleHooksNotAllowedException('mount', 'contact-form')],
]);

it('answers a forged call with the block response and its own reason', function (Closure $makeException) {
    Event::fake([RequestBlocked::class]);
    $exception = $makeException();
    Route::middleware(BlockInjectionAttempts::class)->post('/forged', fn () => throw $exception);

    $this->post('/forged')->assertForbidden()->assertSee('Access Denied');

    Event::assertDispatched(RequestBlocked::class, fn (RequestBlocked $event) => $event->reason === RequestBlocked::FORGED_CALL
        && $event->exception === $exception);
})->with('forged calls');

it('keeps a forged call out of the reporting pipeline', function (Closure $makeException) {
    $forged = $makeException();
    $other = new RuntimeException('Something else');

    expect(reportedExceptions($forged, $other))->toBe([$other]);
})->with('forged calls');

it('logs a forged call with its own message', function () {
    Log::spy();
    Route::middleware(BlockInjectionAttempts::class)->post('/forged', fn () => throw new DirectlyCallingLifecycleHooksNotAllowedException('mount', 'contact-form'));

    $this->post('/forged')->assertForbidden();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'Blocked forged Livewire call'));
});

it('keeps the locked property reason for the property manipulation cases', function () {
    expect(SilentExceptionHandler::reason(new CannotUpdateLockedPropertyException('isAdmin')))->toBe(RequestBlocked::LOCKED_PROPERTY);
});
