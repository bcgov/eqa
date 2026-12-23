<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/**
 * Who is making a change (stamped as created_by / updated_by and on the application history) and,
 * optionally, which action they took. Web requests use the signed-in user (and the ministry user
 * logged in as them, if any); anything else is the system (scheduled jobs, payment callbacks).
 */
class AuditActor
{
    private static ?string $consoleAction = null;

    /** Set while a scheduled job runs (see during()): the job is the actor whoever else is signed in. */
    private static ?string $actorOverride = null;

    public static function label(): string
    {
        if (self::$actorOverride !== null) {
            return self::$actorOverride;
        }
        // Outside a web request (scheduled jobs, queue workers, console) the change is the system's.
        if (! self::inRequest()) {
            return 'System (scheduled job)';
        }
        try {
            $user = Auth::user();
        } catch (Throwable) {
            $user = null;
        }

        if ($user === null) {
            return 'System';
        }

        $label = self::describe($user);
        try {
            $impersonatorId = request()->hasSession() ? request()->session()->get('impersonator_id') : null;
            $impersonator = $impersonatorId !== null ? User::find($impersonatorId) : null;
        } catch (Throwable) {
            $impersonator = null;
        }
        if ($impersonator !== null) {
            $label = self::describe($impersonator).' as '.$label;
        }

        return Str::limit($label, 250, '');
    }

    /** The action being taken (e.g. "Confirmed application fee payment"), recorded on the application history. */
    public static function setAction(?string $action): void
    {
        if (self::inRequest()) {
            request()->attributes->set('audit_action', $action);
        } else {
            self::$consoleAction = $action;
        }
    }

    public static function action(): ?string
    {
        return self::inRequest() ? request()->attributes->get('audit_action') : self::$consoleAction;
    }

    /** Run $callback as a named action, optionally by a named actor (e.g. a scheduled job). */
    public static function during(string $action, callable $callback, ?string $actor = null): mixed
    {
        $previous = [self::action(), self::$actorOverride];
        self::setAction($action);
        self::$actorOverride = $actor ?? self::$actorOverride;
        try {
            return $callback();
        } finally {
            self::setAction($previous[0]);
            self::$actorOverride = $previous[1];
        }
    }

    private static function describe(object $user): string
    {
        $name = trim((string) ($user->name ?? '')) ?: (string) ($user->email ?? 'Unknown user');
        $type = ! empty($user->idir_user_guid) ? 'IDIR' : (! empty($user->bceid_user_guid) || ! empty($user->bceid_username) ? 'BCeID' : null);

        return $type !== null ? "{$name} ({$type})" : $name;
    }

    private static function inRequest(): bool
    {
        try {
            return app()->bound('request') && request()->route() !== null;
        } catch (Throwable) {
            return false;
        }
    }
}
