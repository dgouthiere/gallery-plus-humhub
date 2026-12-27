<?php

namespace humhub\modules\gallery_plus\components;

use humhub\modules\space\models\Space;
use Yii;
use yii\helpers\Json;

/**
 * Remembers applied filters per screen for the current browser session.
 *
 * Contexts:
 *  - galleries
 *  - all-photos
 *  - gallery:<galleryId>
 */
class GalleryFilterState
{
    private const SESSION_KEY = 'galleryPlusFilterState';

    /**
     * Restore or store the filter state for a screen.
     *
     * Returns query parameters when the caller must redirect, or null when
     * the current request can proceed.
     *
     * @param array<string, mixed> $baseParams
     * @return array<string, mixed>|null
     */
    public static function restoreOrStore(Space $space, string $context, string $formName, array $baseParams = []): ?array
    {
        if (!Yii::$app->request->isGet) {
            return null;
        }

        $query = Yii::$app->request->get();

        if ((string)($query['gpResetFilters'] ?? '') === '1') {
            self::clear($space, $context);
            $params = self::nonFilterParams($query, $formName);
            unset($params['gpResetFilters']);

            return array_merge($params, $baseParams);
        }

        $raw = $query[$formName] ?? null;

        if (is_array($raw)) {
            $clean = self::pruneParams($raw);
            self::save($space, $context, $clean);

            return null;
        }

        $stored = self::load($space, $context);

        if (!empty($stored)) {
            $params = self::nonFilterParams($query, $formName);
            $params = array_merge($params, $baseParams);
            $params[$formName] = $stored;

            return $params;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private static function nonFilterParams(array $params, string $formName): array
    {
        // Strip framework/PJAX internal parameters; keeping them in a redirect
        // target duplicates them and leaks query noise into the visible URL.
        unset($params[$formName], $params['_pjax'], $params['_']);

        return $params;
    }

    /**
     * @return array<string, mixed>
     */
    public static function load(Space $space, string $context): array
    {
        $all = Yii::$app->session->get(self::SESSION_KEY, []);

        if (!is_array($all)) {
            return [];
        }

        $value = $all[self::key($space, $context)] ?? [];

        return is_array($value) ? $value : [];
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function save(Space $space, string $context, array $params): void
    {
        $all = Yii::$app->session->get(self::SESSION_KEY, []);

        if (!is_array($all)) {
            $all = [];
        }

        $key = self::key($space, $context);

        if (empty($params)) {
            unset($all[$key]);
        } else {
            $all[$key] = $params;
        }

        Yii::$app->session->set(self::SESSION_KEY, $all);
    }

    public static function clear(Space $space, string $context): void
    {
        self::save($space, $context, []);
    }

    private static function key(Space $space, string $context): string
    {
        $userKey = Yii::$app->user->isGuest ? 'guest' : (string)(int)Yii::$app->user->id;

        return 'space:' . (int)$space->id . '|user:' . $userKey . '|' . $context;
    }

    /**
     * Keep only meaningful, non-default filter values so stored URLs stay
     * compact and the default page matches an empty state.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function pruneParams(array $params): array
    {
        $allowed = [
            'keyword',
            'dateFrom',
            'dateTo',
            'statuses',
            'memberIds',
            'galleryOwnerIds',
            'genreTagIds',
            'keywordTagIds',
            'projectIds',
            'projectId',
            'colorMode',
            'formats',
            'mine',
            'hasLikes',
            'hasComments',
            'source',
            'photoType',
            'sort',
            'group',
            'filters',
        ];

        $defaults = [
            'colorMode' => 'all',
            'source' => 'all',
            'photoType' => 'all',
            'sort' => 'created_desc',
            'group' => 'none',
            'mine' => '0',
            'hasLikes' => '0',
            'hasComments' => '0',
            'projectId' => '0',
        ];

        $clean = [];

        foreach ($params as $name => $value) {
            if (!in_array((string)$name, $allowed, true)) {
                continue;
            }

            if ($name === 'filters') {
                if (!is_array($value)) {
                    continue;
                }

                $filters = [];

                foreach ($value as $filterId => $filterValue) {
                    if (is_array($filterValue)) {
                        continue;
                    }

                    $filterValue = trim((string)$filterValue);

                    if ($filterValue === '' || $filterValue === 'all') {
                        continue;
                    }

                    $filters[(string)$filterId] = $filterValue;
                }

                if (!empty($filters)) {
                    $clean['filters'] = $filters;
                }

                continue;
            }

            if (is_array($value)) {
                $items = [];

                foreach ($value as $item) {
                    if (is_array($item) || self::isBlank($item)) {
                        continue;
                    }

                    $items[] = is_string($item) ? trim($item) : $item;
                }

                if (!empty($items)) {
                    $clean[$name] = array_values(array_unique($items, SORT_REGULAR));
                }

                continue;
            }

            if (self::isBlank($value)) {
                continue;
            }

            $value = is_string($value) ? trim($value) : (string)$value;

            if ($value === '') {
                continue;
            }

            if (isset($defaults[$name]) && $value === $defaults[$name]) {
                continue;
            }

            $clean[$name] = $value;
        }

        return $clean;
    }

    private static function isBlank($value): bool
    {
        return $value === null
            || $value === false
            || (is_string($value) && trim($value) === '');
    }

    /**
     * Stable cache hash for the actual search model state (including legacy
     * parameter normalization performed by the controllers).
     */
    public static function hashSearch($search): string
    {
        if (!is_object($search)) {
            return '';
        }

        $fields = [
            'keyword',
            'dateFrom',
            'dateTo',
            'statuses',
            'memberIds',
            'galleryOwnerIds',
            'genreTagIds',
            'keywordTagIds',
            'projectIds',
            'projectId',
            'colorMode',
            'formats',
            'mine',
            'hasLikes',
            'hasComments',
            'source',
            'photoType',
            'sort',
            'group',
            'filters',
        ];

        $data = [];

        foreach ($fields as $field) {
            if (!property_exists($search, $field)) {
                continue;
            }

            $value = $search->$field;

            if (is_string($value)) {
                $value = trim($value);
            }

            $data[$field] = self::normalizeCacheValue($value);
        }

        return sha1(get_class($search) . '|' . Json::encode($data));
    }

    private static function normalizeCacheValue($value)
    {
        if (!is_array($value)) {
            return $value;
        }

        $isList = array_keys($value) === range(0, count($value) - 1);

        if ($isList) {
            $normalized = [];

            foreach ($value as $item) {
                $normalized[] = self::normalizeCacheValue($item);
            }

            sort($normalized, SORT_REGULAR);

            return $normalized;
        }

        ksort($value);

        foreach ($value as $key => $item) {
            $value[$key] = self::normalizeCacheValue($item);
        }

        return $value;
    }
}
