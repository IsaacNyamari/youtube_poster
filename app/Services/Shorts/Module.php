<?php

namespace App\Services\Shorts;

use Illuminate\Support\Facades\Auth;

/**
 * The module the user picked after logging in. Shared pages show only that module's videos.
 */
class Module
{
    public const MATHS = 'maths';

    public const BIBLE = 'bible';

    public static function current(): string
    {
        $allowed = Auth::user()?->allowedModules() ?? [self::MATHS, self::BIBLE];
        $selected = session('module');

        return in_array($selected, $allowed, true) ? $selected : ($allowed[0] ?? self::MATHS);
    }

    public static function select(string $module): void
    {
        session(['module' => $module]);
    }

    /**
     * @return list<string>
     */
    public static function topics(string $module): array
    {
        return $module === self::BIBLE ? array_keys(PuzzleTopics::BIBLE) : PuzzleTopics::keys();
    }

    public static function name(string $module): string
    {
        return $module === self::BIBLE ? __('Bible') : __('Maths');
    }
}
