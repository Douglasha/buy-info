<?php

namespace GlpiPlugin\Buyinfo;

use CommonGLPI;

final class Menu extends CommonGLPI
{
    public static $rightname = Rights::RIGHT_PURCHASE;

    public static function getTypeName($nb = 0): string
    {
        return 'Gestão de Compras';
    }

    public static function canView(): bool
    {
        return Rights::canView();
    }

    public static function getMenuContent(): array|false
    {
        if (!self::canView()) {
            return false;
        }

        $options = [
            'dashboard' => [
                'title' => 'Chamados de compras',
                'page'  => '/plugins/buyinfo/front/dashboard.php',
                'icon'  => 'ti ti-layout-dashboard',
            ],
        ];

        if (Rights::canConfig()) {
            $options['config'] = [
                'title' => 'Configurações e migração',
                'page'  => '/plugins/buyinfo/front/config.php',
                'icon'  => 'ti ti-settings',
            ];
        }

        return [
            'title'   => self::getTypeName(),
            'page'    => '/plugins/buyinfo/front/dashboard.php',
            'icon'    => 'ti ti-shopping-bag',
            'options' => $options,
        ];
    }
}
