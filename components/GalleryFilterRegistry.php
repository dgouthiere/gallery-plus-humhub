<?php

namespace humhub\modules\gallery_plus\components;

use yii\base\Event;

/**
 * Generic registry of optional GalleryPlus filters contributed by modules.
 *
 * Each definition must provide:
 *  - id: unique key in the search filters array
 *  - scope: gallery|image
 *  - block_label, label: texts
 *  - options: value => label map
 *  - default: default value
 *  - apply: callable($query, $value, $search)
 * Optional:
 *  - gallery_only: bool (for image scope, when active excludes non-gallery photos)
 */
class GalleryFilterRegistry
{
    public const EVENT_COLLECT = 'collect';

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(string $scope): array
    {
        $event = new GalleryFilterEvent(['scope' => $scope]);
        Event::trigger(self::class, self::EVENT_COLLECT, $event);

        $definitions = [];
        foreach ((array)$event->definitions as $definition) {
            if (!is_array($definition)) {
                continue;
            }
            $id = trim((string)($definition['id'] ?? ''));
            if ($id === '' || (string)($definition['scope'] ?? $scope) !== $scope) {
                continue;
            }
            $definition['id'] = $id;
            $definition['scope'] = $scope;
            $definition['options'] = is_array($definition['options'] ?? null) ? $definition['options'] : [];
            $definition['default'] = (string)($definition['default'] ?? 'all');
            if (!array_key_exists($definition['default'], $definition['options']) && !empty($definition['options'])) {
                $definition['default'] = (string)array_key_first($definition['options']);
            }
            $definitions[$id] = $definition;
        }

        return array_values($definitions);
    }

    public static function normalizeValue(array $definition, $value): string
    {
        $value = is_scalar($value) ? (string)$value : '';
        $options = (array)($definition['options'] ?? []);
        $default = (string)($definition['default'] ?? 'all');

        return array_key_exists($value, $options) ? $value : $default;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array{definition: array<string, mixed>, value: string}>
     */
    public static function active(string $scope, array $filters): array
    {
        $active = [];
        foreach (self::definitions($scope) as $definition) {
            $value = self::normalizeValue($definition, $filters[$definition['id']] ?? null);
            if ($value !== (string)$definition['default']) {
                $active[] = ['definition' => $definition, 'value' => $value];
            }
        }

        return $active;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public static function countActive(string $scope, array $filters): int
    {
        return count(self::active($scope, $filters));
    }

    /**
     * @param array<string, mixed> $filters
     */
    public static function apply(string $scope, array $filters, $query, $search): void
    {
        foreach (self::active($scope, $filters) as $entry) {
            $apply = $entry['definition']['apply'] ?? null;
            if (is_callable($apply)) {
                call_user_func($apply, $query, $entry['value'], $search);
            }
        }
    }

    /**
     * @param array<string, mixed> $filters
     */
    public static function hasActive(string $scope, array $filters): bool
    {
        return !empty(self::active($scope, $filters));
    }

    /**
     * @param array<string, mixed> $filters
     */
    public static function shouldExcludeNonGalleryPhotos(array $filters): bool
    {
        foreach (self::active('image', $filters) as $entry) {
            if (!empty($entry['definition']['gallery_only'])) {
                return true;
            }
        }

        return false;
    }
}
