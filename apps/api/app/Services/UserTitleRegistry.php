<?php

namespace App\Services;

use Closure;

/**
 * Supplies the professional titles (position + department) the approval
 * engine freezes onto signers at submit time and carries on the candidate
 * list at preview time.
 *
 * Inversion: core never imports a module (`deptrac` `App: []`), so the HRM
 * module registers a lookup callable from its service provider — the same
 * pattern as ApprovalSubjectRegistry. With no registered provider (module
 * disabled) lookups return no titles and the engine stays silent rather
 * than failing.
 */
class UserTitleRegistry
{
    /**
     * @var null|Closure(list<int>): array<int, array{position: string|null, department: string|null}>
     */
    private static ?Closure $provider = null;

    /**
     * @param  callable(list<int>): array<int, array{position: string|null, department: string|null}>  $provider
     */
    public static function register(callable $provider): void
    {
        self::$provider = Closure::fromCallable($provider);
    }

    /**
     * Titles for the given user ids in a single lookup. Unknown users are
     * omitted — callers fall back to null per field.
     *
     * @param  list<int>  $userIds
     * @return array<int, array{position: string|null, department: string|null}>
     */
    public function forUsers(array $userIds): array
    {
        $ids = array_values(array_unique($userIds));

        if (self::$provider === null || $ids === []) {
            return [];
        }

        return (self::$provider)($ids) ?: [];
    }
}
