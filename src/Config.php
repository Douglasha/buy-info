<?php

namespace GlpiPlugin\Buyinfo;

use Config as GlpiConfig;

final class Config
{
    public const CONTEXT = 'plugin:buyinfo';
    public const DEFAULT_CATEGORY_ID = 37;

    public static function installDefaults(): void
    {
        $current = GlpiConfig::getConfigurationValues(self::CONTEXT);
        $defaults = [
            'category_ids'           => (string) self::DEFAULT_CATEGORY_ID,
            'include_subcategories'  => '1',
            'last_migration_at'      => '',
            'last_migration_summary' => '',
            'schema_sync_version'    => '',
        ];

        $toSet = [];
        foreach ($defaults as $key => $value) {
            if (!array_key_exists($key, $current)) {
                $toSet[$key] = $value;
            }
        }

        if ($toSet !== []) {
            GlpiConfig::setConfigurationValues(self::CONTEXT, $toSet);
        }
    }

    public static function uninstall(): void
    {
        GlpiConfig::deleteConfigurationValues(self::CONTEXT, [
            'category_ids',
            'include_subcategories',
            'last_migration_at',
            'last_migration_summary',
            'schema_sync_version',
        ]);
    }

    /**
     * @return array{
     *   category_ids: list<int>,
     *   include_subcategories: bool,
     *   last_migration_at: string,
     *   last_migration_summary: string
     * }
     */
    public static function getAll(): array
    {
        $values = GlpiConfig::getConfigurationValues(self::CONTEXT);

        return [
            'category_ids'           => self::parseCategoryIds((string) ($values['category_ids'] ?? self::DEFAULT_CATEGORY_ID)),
            'include_subcategories'  => (string) ($values['include_subcategories'] ?? '1') === '1',
            'last_migration_at'      => (string) ($values['last_migration_at'] ?? ''),
            'last_migration_summary' => (string) ($values['last_migration_summary'] ?? ''),
        ];
    }

    /**
     * @return list<int>
     */
    public static function getConfiguredCategoryIds(): array
    {
        return self::getAll()['category_ids'];
    }

    /**
     * Retorna os IDs de categoria configurados expandidos com suas subcategorias quando habilitado.
     *
     * @return list<int>
     */
    public static function getEffectiveCategoryIds(): array
    {
        $cfg = self::getAll();
        $ids = $cfg['category_ids'];
        if ($ids === []) {
            return [self::DEFAULT_CATEGORY_ID];
        }

        if (!$cfg['include_subcategories'] || !function_exists('getSonsOf')) {
            return $ids;
        }

        $expanded = [];
        foreach ($ids as $catId) {
            $expanded[$catId] = $catId;
            try {
                foreach (getSonsOf('glpi_itilcategories', $catId) as $sonId) {
                    $sonInt = (int) $sonId;
                    if ($sonInt > 0) {
                        $expanded[$sonInt] = $sonInt;
                    }
                }
            } catch (\Throwable) {
                // Mantém apenas o ID raiz caso a árvore de categorias não esteja acessível.
            }
        }

        return array_values($expanded);
    }

    /**
     * @param list<int>|string $categoryIds
     */
    public static function saveGeneral(array|string $categoryIds, bool $includeSubcategories): void
    {
        $parsed = is_array($categoryIds)
            ? array_values(array_unique(array_filter(array_map('intval', $categoryIds), static fn(int $id): bool => $id > 0)))
            : self::parseCategoryIds($categoryIds);

        if ($parsed === []) {
            $parsed = [self::DEFAULT_CATEGORY_ID];
        }

        GlpiConfig::setConfigurationValues(self::CONTEXT, [
            'category_ids'          => implode(',', $parsed),
            'include_subcategories' => $includeSubcategories ? '1' : '0',
        ]);
    }

    public static function saveMigrationLog(string $summary): void
    {
        GlpiConfig::setConfigurationValues(self::CONTEXT, [
            'last_migration_at'      => date('Y-m-d H:i:s'),
            'last_migration_summary' => $summary,
        ]);
    }

    public static function getSchemaSyncVersion(): string
    {
        $values = GlpiConfig::getConfigurationValues(self::CONTEXT);
        return (string) ($values['schema_sync_version'] ?? '');
    }

    public static function setSchemaSyncVersion(string $version): void
    {
        GlpiConfig::setConfigurationValues(self::CONTEXT, [
            'schema_sync_version' => $version,
        ]);
    }

    /**
     * @return list<int>
     */
    public static function parseCategoryIds(string $raw): array
    {
        $parts = preg_split('/[\s,;]+/', trim($raw)) ?: [];
        $ids = [];
        foreach ($parts as $part) {
            if ($part !== '' && ctype_digit($part)) {
                $intVal = (int) $part;
                if ($intVal > 0) {
                    $ids[$intVal] = $intVal;
                }
            }
        }

        return $ids === [] ? [self::DEFAULT_CATEGORY_ID] : array_values($ids);
    }
}
