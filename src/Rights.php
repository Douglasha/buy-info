<?php

namespace GlpiPlugin\Buyinfo;

use Session;

final class Rights
{
    public const RIGHT_PURCHASE = 'plugin_buyinfo_purchase';
    public const RIGHT_CONFIG = 'plugin_buyinfo_config';

    public static function canView(): bool
    {
        return self::isSuperAdmin()
            || Session::haveRight(self::RIGHT_PURCHASE, READ)
            || Session::haveRight(self::RIGHT_PURCHASE, UPDATE);
    }

    public static function canEdit(): bool
    {
        return self::isSuperAdmin()
            || Session::haveRight(self::RIGHT_PURCHASE, UPDATE);
    }

    public static function canConfig(): bool
    {
        return self::isSuperAdmin()
            || Session::haveRight(self::RIGHT_CONFIG, UPDATE);
    }

    public static function isSuperAdmin(): bool
    {
        $profile = $_SESSION['glpiactiveprofile'] ?? [];
        $name = is_array($profile) ? (string) ($profile['name'] ?? '') : '';
        $normalized = preg_replace('/[^a-z]/', '', strtolower($name));
        $profileId = is_array($profile) ? (int) ($profile['id'] ?? 0) : 0;

        return $normalized === 'superadmin' || $profileId === 4;
    }
}
