<?php

use GlpiPlugin\Buyinfo\Menu;
use GlpiPlugin\Buyinfo\Profile as BuyinfoProfile;
use GlpiPlugin\Buyinfo\Purchase;
use GlpiPlugin\Buyinfo\Rights;

define('PLUGIN_BUYINFO_VERSION', '1.0.0');
define('PLUGIN_BUYINFO_MIN_GLPI_VERSION', '10.0.0');
define('PLUGIN_BUYINFO_MAX_GLPI_VERSION', '12.0.0');

function plugin_init_buyinfo(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['buyinfo'] = true;
    $PLUGIN_HOOKS['change_profile']['buyinfo'] = [BuyinfoProfile::class, 'initProfile'];

    Plugin::registerClass(BuyinfoProfile::class, [
        'addtabon' => Profile::class,
    ]);

    Plugin::registerClass(Purchase::class, [
        'addtabon' => Ticket::class,
    ]);

    if (Rights::canConfig()) {
        $PLUGIN_HOOKS['config_page']['buyinfo'] = 'front/config.php';
    }

    $usesHub = Plugin::isPluginActive('unimedhub');
    if ($usesHub) {
        $PLUGIN_HOOKS['unimedhub_modules']['buyinfo'] = [
            'class' => Menu::class,
            'order' => 31,
        ];
    }

    if (Rights::canView()) {
        $menuSection = $usesHub ? 'unimedapps' : 'tools';
        $PLUGIN_HOOKS['menu_toadd']['buyinfo'] = [
            $menuSection => Menu::class,
        ];
    }
}

function plugin_version_buyinfo(): array
{
    return [
        'name'         => 'Gestão de Compras',
        'version'      => PLUGIN_BUYINFO_VERSION,
        'author'       => 'Douglas Amaral',
        'license'      => 'GPLv3+',
        'homepage'     => 'https://github.com/Douglasha/buy-info',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_BUYINFO_MIN_GLPI_VERSION,
                'max' => PLUGIN_BUYINFO_MAX_GLPI_VERSION,
            ],
            'php' => [
                'min' => '8.2.0',
            ],
        ],
    ];
}

function plugin_buyinfo_check_prerequisites(): bool
{
    if (version_compare(PHP_VERSION, '8.2.0', '<')) {
        echo 'O plugin Gestão de Compras requer PHP 8.2 ou superior.';
        return false;
    }

    return true;
}

function plugin_buyinfo_check_config(bool $verbose = false): bool
{
    return true;
}
