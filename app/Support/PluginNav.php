<?php

namespace App\Support;

/**
 * Registry for navigation links contributed by plugins.
 *
 * Plugins call PluginNav::add() from their service provider's boot();
 * the items are shared with the frontend via Inertia (see
 * HandleInertiaRequests) and rendered at the bottom of the sidebar.
 */
class PluginNav
{
    /** @var array<int, array{label: string, href: string, emoji: string}> */
    private static array $items = [];

    public static function add(string $label, string $href, string $emoji = '🧩'): void
    {
        self::$items[] = ['label' => $label, 'href' => $href, 'emoji' => $emoji];
    }

    /** @return array<int, array{label: string, href: string, emoji: string}> */
    public static function all(): array
    {
        return self::$items;
    }
}
