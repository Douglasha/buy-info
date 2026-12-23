<?php

namespace GlpiPlugin\Buyinfo;

use CommonDBTM;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Plugin;
use Ticket;

final class Purchase extends CommonDBTM
{
    public static $rightname = Rights::RIGHT_PURCHASE;

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_buyinfo_purchases';
    }

    public static function getTypeName($nb = 0): string
    {
        return 'Informações da Compra';
    }

    public static function getIcon(): string
    {
        return 'ti ti-shopping-bag';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        if (!$item instanceof Ticket || $withtemplate) {
            return '';
        }

        if (!Rights::canView()) {
            return '';
        }

        $ticketId = (int) $item->getID();
        if ($ticketId <= 0) {
            return '';
        }

        if (!self::shouldDisplayForTicket($item)) {
            return '';
        }

        $hasRecord = self::existsForTicket($ticketId);
        return self::createTabEntry(
            self::getTypeName(),
            $hasRecord ? 1 : 0,
            self::class
        );
    }

    public static function displayTabContentForItem(
        CommonGLPI $item,
        $tabnum = 1,
        $withtemplate = 0
    ): bool {
        if (!$item instanceof Ticket || !Rights::canView()) {
            return false;
        }

        $ticketId = (int) $item->getID();
        if ($ticketId <= 0 || !$item->canViewItem()) {
            return false;
        }

        global $DB;
        $service = new PurchaseService($DB);
        $context = $service->getFormContext($ticketId);

        TemplateRenderer::getInstance()->display('@buyinfo/ticket_tab.html.twig', [
            'context'      => $context,
            'can_edit'     => Rights::canEdit(),
            'form_action'  => Plugin::getWebDir('buyinfo') . '/front/purchase.form.php',
            'dashboard_url' => Plugin::getWebDir('buyinfo') . '/front/dashboard.php',
            'css_url'      => Plugin::getWebDir('buyinfo') . '/public/css/buyinfo.css',
        ]);

        return true;
    }

    public static function shouldDisplayForTicket(Ticket $ticket): bool
    {
        $ticketId = (int) $ticket->getID();
        if ($ticketId <= 0) {
            return false;
        }

        $categoryId = (int) ($ticket->fields['itilcategories_id'] ?? 0);
        if (in_array($categoryId, Config::getEffectiveCategoryIds(), true)) {
            return true;
        }

        return self::existsForTicket($ticketId);
    }

    public static function existsForTicket(int $ticketId): bool
    {
        global $DB;

        if ($ticketId <= 0 || !$DB->tableExists(self::getTable())) {
            return false;
        }

        $row = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['tickets_id' => $ticketId],
            'LIMIT'  => 1,
        ])->current();

        return is_array($row);
    }
}
