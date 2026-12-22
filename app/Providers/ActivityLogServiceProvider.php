<?php

namespace App\Providers;

use App\Models\Staff;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Support\ServiceProvider;
use Spatie\Activitylog\CauserResolver;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Records who did what in the activity log:
 *  - resolves the acting user from the staff / customer guards (not only the default "web" guard),
 *  - stamps every log entry with IP, user agent and URL,
 *  - logs create / update / delete of every App\Models\* record automatically,
 *  - logs staff logins, logouts and failed logins.
 * Settings: config/activity_tracking.php
 */
class ActivityLogServiceProvider extends ServiceProvider
{
    private const GUARDS = ['staff_web', 'customer_web', 'web', 'staff_api', 'customer_api', 'api'];

    public function boot(): void
    {
        if (! config('activity_tracking.enabled', true)) {
            return;
        }

        $this->resolveCauserFromAnyGuard();
        $this->stampRequestDetails();
        $this->logModelChanges();
        $this->logAuthentication();
    }

    /** The logged-in person, whichever panel/app they used. */
    public static function currentActor(): ?Model
    {
        foreach (self::GUARDS as $guard) {
            try {
                // API (JWT) guards only when a bearer token is present.
                if (str_ends_with($guard, '_api') || $guard === 'api') {
                    if (! request()->bearerToken()) {
                        continue;
                    }
                }
                if (($user = Auth::guard($guard)->user()) instanceof Model) {
                    return $user;
                }
            } catch (\Throwable) {
                // invalid/expired token etc.
            }
        }

        return null;
    }

    private function resolveCauserFromAnyGuard(): void
    {
        app(CauserResolver::class)->resolveUsing(function ($subject) {
            if ($subject instanceof Model) {
                return $subject;
            }
            if ($subject !== null) {
                return Staff::find($subject);
            }

            return self::currentActor();
        });
    }

    private function stampRequestDetails(): void
    {
        Activity::creating(function (Activity $activity) {
            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                $activity->properties = $activity->properties->put('source', 'system');

                return;
            }

            $request = request();
            $activity->properties = $activity->properties->merge([
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'url' => Str::limit($request->fullUrl(), 250, ''),
                'method' => $request->method(),
                'source' => $request->is('api/*') ? 'app' : 'web',
            ]);
        });
    }

    private function logModelChanges(): void
    {
        foreach (['created', 'updated', 'deleted'] as $event) {
            Event::listen("eloquent.{$event}: *", function (string $eventName, array $data) use ($event) {
                $model = $data[0] ?? null;
                if ($model instanceof Model && $this->shouldLog($model)) {
                    $this->record($model, $event);
                }
            });
        }
    }

    private function shouldLog(Model $model): bool
    {
        $class = get_class($model);

        if (! str_starts_with($class, 'App\\Models\\')
            || in_array($class, config('activity_tracking.exclude_models', []), true)
            || in_array(LogsActivity::class, class_uses_recursive($model), true)) {
            return false;
        }

        if (app()->runningInConsole() && ! app()->runningUnitTests() && ! config('activity_tracking.log_console')) {
            return false;
        }

        return true;
    }

    private function record(Model $model, string $event): void
    {
        $ignore = array_merge(config('activity_tracking.ignore_attributes', []), $model->getHidden());
        $mask = config('activity_tracking.mask_attributes', []);

        $clean = function (array $values) use ($ignore, $mask) {
            $out = [];
            foreach ($values as $key => $value) {
                if (in_array($key, $ignore, true)) {
                    continue;
                }
                if (in_array($key, $mask, true) || in_array($key, ['password'], true)) {
                    $out[$key] = $value === null ? null : '••••••';
                    continue;
                }
                if (is_array($value) || is_object($value)) {
                    $value = json_encode($value);
                }
                $out[$key] = is_string($value)
                    ? Str::limit($value, (int) config('activity_tracking.max_value_length', 300))
                    : $value;
            }

            return $out;
        };

        $properties = match ($event) {
            'created' => ['attributes' => $clean($model->getAttributes())],
            'deleted' => ['old' => $clean($model->getAttributes())],
            default => (function () use ($model, $clean) {
                $new = $clean($model->getChanges());
                $old = array_intersect_key($clean($model->getOriginal()), $new);

                return ['attributes' => $new, 'old' => $old];
            })(),
        };

        if ($event === 'updated' && empty($properties['attributes'])) {
            return; // only timestamps / hidden fields changed
        }

        $label = Str::headline(class_basename($model));

        try {
            activity(Str::snake(class_basename($model)))
                ->performedOn($model)
                ->event($event)
                ->withProperties($properties)
                ->log("{$label} #{$model->getKey()} {$event}");
        } catch (\Throwable $e) {
            // Never break the user's action because logging failed.
            report($e);
        }
    }

    private function logAuthentication(): void
    {
        $guards = config('activity_tracking.auth_guards', []);

        Event::listen(Login::class, function (Login $e) use ($guards) {
            if (in_array($e->guard, $guards, true) && $e->user instanceof Model) {
                activity('auth')->causedBy($e->user)->performedOn($e->user)->event('login')
                    ->withProperties(['guard' => $e->guard])->log('Logged in');
            }
        });

        Event::listen(Logout::class, function (Logout $e) use ($guards) {
            if (in_array($e->guard, $guards, true) && $e->user instanceof Model) {
                activity('auth')->causedBy($e->user)->performedOn($e->user)->event('logout')
                    ->withProperties(['guard' => $e->guard])->log('Logged out');
            }
        });

        Event::listen(Failed::class, function (Failed $e) use ($guards) {
            if (in_array($e->guard, $guards, true)) {
                activity('auth')->causedByAnonymous()->event('login_failed')
                    ->withProperties([
                        'guard' => $e->guard,
                        'login' => Str::limit((string) ($e->credentials['email'] ?? $e->credentials['phone'] ?? ''), 100),
                    ])->log('Failed login attempt');
            }
        });
    }
}
