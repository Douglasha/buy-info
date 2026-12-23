<?php

namespace GlpiPlugin\Buyinfo;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use ProfileRight;

final class Profile extends \Profile
{
    public static $rightname = 'profile';

    public static function getTypeName($nb = 0): string
    {
        return 'Gestão de Compras';
    }

    public static function getIcon(): string
    {
        return 'ti ti-shopping-bag';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        if (
            $item instanceof \Profile
            && (int) $item->getID() > 0
            && $item->getField('interface') === 'central'
        ) {
            return self::createTabEntry(self::getTypeName());
        }

        return '';
    }

    public static function displayTabContentForItem(
        CommonGLPI $item,
        $tabnum = 1,
        $withtemplate = 0
    ): bool {
        if (!$item instanceof \Profile || !self::canView()) {
            return false;
        }

        $profile = new \Profile();
        if (!$profile->getFromDB($item->getID())) {
            return false;
        }

        self::ensureRight((int) $item->getID(), Rights::RIGHT_PURCHASE, 0);
        self::ensureRight((int) $item->getID(), Rights::RIGHT_CONFIG, 0);

        TemplateRenderer::getInstance()->display('@buyinfo/profile.html.twig', [
            'id'      => $item->getID(),
            'profile' => $profile,
            'title'   => self::getTypeName(),
            'rights'  => self::getAllRights(),
        ]);

        return true;
    }

    /**
     * @return list<array{itemtype: class-string, label: string, field: string, rights: array<int, string>}>
     */
    public static function getAllRights(): array
    {
        return [
            [
                'itemtype' => Purchase::class,
                'label'    => 'Painel e dados de compras',
                'field'    => Rights::RIGHT_PURCHASE,
                'rights'   => [
                    READ   => 'Visualizar e exportar',
                    UPDATE => 'Preencher e editar',
                ],
            ],
            [
                'itemtype' => Menu::class,
                'label'    => 'Configurações, listas e migração do Fields',
                'field'    => Rights::RIGHT_CONFIG,
                'rights'   => [
                    UPDATE => 'Configurar',
                ],
            ],
        ];
    }

    public static function installRights(): void
    {
        global $DB;

        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_profiles']) as $profile) {
            $profileId = (int) $profile['id'];
            $ticketRights = self::ticketRights($profileId);

            $purchaseDefault = 0;
            if (($ticketRights & READ) === READ) {
                $purchaseDefault |= READ;
            }
            if (($ticketRights & UPDATE) === UPDATE) {
                $purchaseDefault |= UPDATE;
            }

            self::ensureRight($profileId, Rights::RIGHT_PURCHASE, $purchaseDefault);
            self::ensureRight($profileId, Rights::RIGHT_CONFIG, $profileId === 4 ? UPDATE : 0);
        }

        $activeProfileId = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        if ($activeProfileId > 0) {
            $DB->update(
                ProfileRight::getTable(),
                ['rights' => READ | UPDATE],
                ['profiles_id' => $activeProfileId, 'name' => Rights::RIGHT_PURCHASE]
            );
            $DB->update(
                ProfileRight::getTable(),
                ['rights' => UPDATE],
                ['profiles_id' => $activeProfileId, 'name' => Rights::RIGHT_CONFIG]
            );
            $_SESSION['glpiactiveprofile'][Rights::RIGHT_PURCHASE] = READ | UPDATE;
            $_SESSION['glpiactiveprofile'][Rights::RIGHT_CONFIG] = UPDATE;
        }
    }

    public static function uninstallRights(): void
    {
        ProfileRight::deleteProfileRights([
            Rights::RIGHT_PURCHASE,
            Rights::RIGHT_CONFIG,
        ]);
        unset(
            $_SESSION['glpiactiveprofile'][Rights::RIGHT_PURCHASE],
            $_SESSION['glpiactiveprofile'][Rights::RIGHT_CONFIG]
        );
    }

    public static function initProfile(): void
    {
        $profileId = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        if ($profileId <= 0) {
            return;
        }

        $rights = ProfileRight::getProfileRights($profileId, [
            Rights::RIGHT_PURCHASE,
            Rights::RIGHT_CONFIG,
        ]);

        $_SESSION['glpiactiveprofile'][Rights::RIGHT_PURCHASE]
            = (int) ($rights[Rights::RIGHT_PURCHASE] ?? 0);
        $_SESSION['glpiactiveprofile'][Rights::RIGHT_CONFIG]
            = (int) ($rights[Rights::RIGHT_CONFIG] ?? 0);
    }

    private static function ensureRight(int $profileId, string $rightName, int $default): void
    {
        if (countElementsInTable('glpi_profilerights', [
            'profiles_id' => $profileId,
            'name'        => $rightName,
        ]) > 0) {
            return;
        }

        (new ProfileRight())->add([
            'profiles_id' => $profileId,
            'name'        => $rightName,
            'rights'      => $default,
        ]);
    }

    private static function ticketRights(int $profileId): int
    {
        global $DB;

        $iterator = $DB->request([
            'SELECT' => ['rights'],
            'FROM'   => 'glpi_profilerights',
            'WHERE'  => ['profiles_id' => $profileId, 'name' => 'ticket'],
            'LIMIT'  => 1,
        ]);

        return count($iterator) > 0 ? (int) $iterator->current()['rights'] : 0;
    }
}
