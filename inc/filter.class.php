<?php

use Glpi\DBAL\QuerySubQuery;
use Glpi\Features\AssignableItemInterface;
use Glpi\Search\SearchOption;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access directly to this file");
}

class PluginReservationFilter
{
    private const OPERATORS = [
        'text' => ['equals', 'contains'],
        'boolean' => ['equals'],
        'number' => ['equals', 'gt', 'gte', 'lt', 'lte'],
        'date' => ['equals', 'gt', 'gte', 'lt', 'lte'],
        'datetime' => ['equals', 'gt', 'gte', 'lt', 'lte'],
        'dropdown' => ['equals'],
    ];

    public static function migrateLegacyFilters(): void
    {
        global $DB, $CFG_GLPI;

        $settings = [];
        foreach ($DB->request(['FROM' => 'glpi_plugin_reservation_configs']) as $row) {
            $settings[$row['name']] = $row['value'];
        }
        if (($settings['filter_legacy_migrated'] ?? '0') === '1') {
            return;
        }

        $definitions = [];
        foreach (['groups_id' => 'groups', 'states_id' => 'states'] as $field => $key) {
            $defaults = self::getDefaultIds($field);
            $enabled = (int) ($settings["filter_{$key}_enabled"] ?? 0) === 1;
            $missing = ($settings["filter_{$key}_missing"] ?? 'exclude') === 'include' ? 'include' : 'exclude';
            $unset = ($settings["filter_{$key}_unset"] ?? 'exclude') === 'include' ? 'include' : 'exclude';
            $mode = $field === 'groups_id' ? ($settings['filter_groups_default'] ?? 'none') : 'fixed';
            if (!in_array($mode, ['none', 'fixed', 'user_groups'], true)) {
                $mode = 'none';
            }
            if (!$enabled && $defaults === [] && $missing === 'exclude' && $unset === 'exclude' && ($field !== 'groups_id' || $mode === 'none')) {
                continue;
            }
            $mappings = [];
            $domain = $field === 'groups_id' ? 'glpi_groups' : 'glpi_states';
            foreach ($CFG_GLPI['reservation_types'] as $itemtype) {
                $mappings[$itemtype] = null;
                $item = getItemForItemtype($itemtype);
                if (!$item) {
                    continue;
                }
                foreach (self::getSearchOptions($itemtype) as $optionId => $option) {
                    if (
                        is_numeric($optionId) && is_array($option)
                        && ($option['table'] ?? null) === $domain
                        && ($option['linkfield'] ?? null) === $field
                        && self::directOptionType($item, $option) === 'dropdown'
                    ) {
                        $mappings[$itemtype] = [
                            'option_id' => (int) $optionId,
                            'table' => $option['table'],
                            'field' => $option['field'],
                            'datatype' => $option['datatype'],
                            'linkfield' => $option['linkfield'],
                        ];
                        break;
                    }
                }
            }
            $mappings['_legacy_defaults'] = true;
            $definitions[] = [
                'name' => $field === 'groups_id' ? __('Group') : __('Status'),
                'filter_type' => 'dropdown',
                'operator' => 'equals',
                'default_value' => json_encode($defaults, JSON_THROW_ON_ERROR),
                'default_mode' => $mode,
                'missing_policy' => $missing,
                'unset_policy' => $unset,
                'is_active' => $enabled ? 1 : 0,
                'position' => count($definitions),
                'mappings' => json_encode($mappings, JSON_THROW_ON_ERROR),
            ];
        }

        $DB->beginTransaction();
        try {
            foreach ($definitions as $definition) {
                if ($DB->insert('glpi_plugin_reservation_genericfilters', $definition) === false) {
                    throw new RuntimeException('Could not migrate reservation filters.');
                }
            }
            $marker = ['name' => 'filter_legacy_migrated', 'value' => '1'];
            $success = isset($settings['filter_legacy_migrated'])
                ? $DB->update('glpi_plugin_reservation_configs', ['value' => '1'], ['name' => $marker['name']])
                : $DB->insert('glpi_plugin_reservation_configs', $marker);
            if ($success === false) {
                throw new RuntimeException('Could not mark reservation filters as migrated.');
            }
            $DB->commit();
        } catch (Throwable $error) {
            $DB->rollBack();
            throw $error;
        }
    }

    public static function getGenericDefinitions(bool $activeOnly = false): array
    {
        global $DB;

        $criteria = [
            'FROM' => 'glpi_plugin_reservation_genericfilters',
            'ORDERBY' => ['position', 'id'],
        ];
        if ($activeOnly) {
            $criteria['WHERE'] = ['is_active' => 1];
        }
        $definitions = [];
        foreach ($DB->request($criteria) as $row) {
            $row['mappings'] = json_decode($row['mappings'], true);
            if (!is_array($row['mappings'])) {
                $row['mappings'] = [];
                $row['invalid_mappings'] = true;
            }
            if ($row['filter_type'] === 'dropdown') {
                $row['dropdown_type'] = '';
                $domain = null;
                foreach ($row['mappings'] as $mapping) {
                    if (is_array($mapping) && is_string($mapping['table'] ?? null)) {
                        if ($domain !== null && $domain !== $mapping['table']) {
                            $row['invalid_mappings'] = true;
                            break;
                        }
                        $domain = $mapping['table'];
                        $dropdownType = getItemTypeForTable($mapping['table']);
                        if (is_string($dropdownType) && is_subclass_of($dropdownType, CommonDropdown::class)) {
                            $row['dropdown_type'] = $dropdownType;
                        } else {
                            $row['invalid_mappings'] = true;
                        }
                    }
                }
                $row['default_value'] = json_decode($row['default_value'] ?? '[]', true);
                if (!is_array($row['default_value'])) {
                    $row['default_value'] = [];
                    $row['invalid_mappings'] = true;
                }
            }
            $definitions[(int) $row['id']] = $row;
        }
        return $definitions;
    }

    public static function getSearchOptions(string $itemtype): array
    {
        if (!getItemForItemtype($itemtype)) {
            return [];
        }
        return SearchOption::getOptionsForItemtype($itemtype);
    }

    public static function validateDropdownSelections(?string $table, $values, bool $ignoreUnavailable = false): ?array
    {
        global $DB;

        if (!is_array($values)) {
            return null;
        }
        if ($values === []) {
            return [];
        }
        foreach ($values as $value) {
            if (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                if (!$ignoreUnavailable) {
                    return null;
                }
            }
        }
        $ids = self::normalizeIds($values);
        if ($ids === []) {
            return [];
        }
        $itemtype = $table === null ? null : getItemTypeForTable($table);
        if (!is_string($itemtype) || !is_subclass_of($itemtype, CommonDropdown::class)) {
            return null;
        }
        $item = getItemForItemtype($itemtype);
        if (!$item || $item->getTable() !== $table) {
            return null;
        }
        $where = ['id' => $ids];
        if ($item->isEntityAssign()) {
            $where += getEntitiesRestrictCriteria($table, '', $_SESSION['glpiactiveentities'], $item->maybeRecursive());
        }
        $allowed = [];
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => $table, 'WHERE' => $where]) as $row) {
            $allowed[] = (int) $row['id'];
        }
        if ($ignoreUnavailable) {
            return array_values(array_intersect($ids, $allowed));
        }
        return array_diff($ids, $allowed) === [] ? $ids : null;
    }

    public static function matchesSavedOption($item, ?array $option, array $mapping, string $type): bool
    {
        return $option !== null
            && self::directOptionType($item, $option) === $type
            && ($option['table'] ?? null) === ($mapping['table'] ?? null)
            && ($option['field'] ?? null) === ($mapping['field'] ?? null)
            && ($option['datatype'] ?? null) === ($mapping['datatype'] ?? null)
            && ($type !== 'dropdown' || ($option['linkfield'] ?? null) === ($mapping['linkfield'] ?? null));
    }

    public static function saveGenericDefinitions($inputs): array
    {
        global $DB, $CFG_GLPI;

        if (!is_array($inputs)) {
            return ['Invalid filter configuration.'];
        }
        $existing = self::getGenericDefinitions();
        $errors = [];
        $changes = [];
        foreach ($inputs as $key => $input) {
            if (!is_array($input)) {
                continue;
            }
            $id = filter_var($key, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false && !isset($existing[$id])) {
                continue;
            }
            if ($id !== false && !empty($input['delete'])) {
                $changes[] = ['delete', $id, []];
                continue;
            }

            $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
            if ($id === false && $name === '') {
                continue;
            }
            $type = $input['filter_type'] ?? '';
            $operator = $input['operator'] ?? '';
            if (
                $name === '' || strlen($name) > 255 || !is_string($type)
                || !isset(self::OPERATORS[$type]) || !in_array($operator, self::OPERATORS[$type], true)
                || !in_array($input['missing_policy'] ?? '', ['include', 'exclude'], true)
                || !in_array($input['unset_policy'] ?? '', ['include', 'exclude'], true)
                || !is_array($input['mappings'] ?? null)
            ) {
                $errors[] = $name !== '' ? $name : 'Invalid filter';
                continue;
            }

            $mappings = [];
            $example = null;
            $domain = null;
            foreach ($CFG_GLPI['reservation_types'] as $itemtype) {
                $selected = $input['mappings'][$itemtype] ?? '';
                if ($selected === '') {
                    $previous = $id !== false ? ($existing[$id]['mappings'][$itemtype] ?? null) : null;
                    if (is_array($previous)) {
                        $item = getItemForItemtype($itemtype);
                        $options = self::getSearchOptions($itemtype);
                        $oldOption = $options[$previous['option_id'] ?? 0] ?? null;
                        if (!$item || !is_array($oldOption) || !self::matchesSavedOption($item, $oldOption, $previous, $existing[$id]['filter_type'])) {
                            $errors[] = $name;
                            continue 2;
                        }
                    }
                    $mappings[$itemtype] = null;
                    continue;
                }
                $optionId = filter_var($selected, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $item = getItemForItemtype($itemtype);
                $options = self::getSearchOptions($itemtype);
                $option = $optionId !== false ? ($options[$optionId] ?? null) : null;
                if (!$item || !is_array($option) || self::directOptionType($item, $option) !== $type) {
                    $errors[] = $name;
                    continue 2;
                }
                if ($type === 'dropdown' && $domain !== null && $domain !== $option['table']) {
                    $errors[] = $name . ': ' . __('Dropdown mappings must use the same value domain', 'reservation');
                    continue 2;
                }
                if ($type === 'dropdown') {
                    $domain = $option['table'];
                }
                $mappings[$itemtype] = [
                    'option_id' => $optionId,
                    'table' => $option['table'],
                    'field' => $option['field'],
                    'datatype' => $option['datatype'],
                ];
                if ($type === 'dropdown') {
                    $mappings[$itemtype]['linkfield'] = $option['linkfield'];
                }
                $example = [$item, $option];
            }
            $default = $input['default_value'] ?? '';
            if ($id !== false && !empty($existing[$id]['mappings']['_legacy_defaults'])) {
                foreach ($existing[$id]['mappings'] as $previousMapping) {
                    if (is_array($previousMapping) && ($previousMapping['table'] ?? null) === $domain) {
                        $mappings['_legacy_defaults'] = true;
                        break;
                    }
                }
            }
            if ($type === 'datetime' && is_string($default) && str_contains($default, 'T')) {
                $default = str_replace('T', ' ', $default);
                if (strlen($default) === 16) {
                    $default .= ':00';
                }
            }
            if ($type === 'dropdown') {
                $default = $default === '' ? [] : $default;
                if (!is_array($default)) {
                    $errors[] = $name;
                    continue;
                }
                $default = self::validateDropdownSelections($domain, $default);
                if ($default === null) {
                    $errors[] = $name;
                    continue;
                }
            }
            $defaultMode = $type === 'dropdown' && $domain === 'glpi_groups' ? ($input['default_mode'] ?? 'fixed') : 'fixed';
            if (!in_array($defaultMode, ['none', 'fixed', 'user_groups'], true)) {
                $errors[] = $name;
                continue;
            }
            $probe = ['WHERE' => []];
            if (
                $example === null || ($type !== 'dropdown' && !is_string($default))
                || !self::applyDirectCriteria($probe, $example[0], $example[1], ['operator' => $operator], $default)
            ) {
                $errors[] = $name;
                continue;
            }
            $record = [
                'name' => $name,
                'filter_type' => $type,
                'operator' => $operator,
                'default_value' => $type === 'dropdown' ? json_encode($default, JSON_THROW_ON_ERROR) : $default,
                'default_mode' => $defaultMode,
                'missing_policy' => $input['missing_policy'],
                'unset_policy' => $input['unset_policy'],
                'is_active' => ($input['is_active'] ?? '') === '1' ? 1 : 0,
                'position' => max(0, (int) ($input['position'] ?? 0)),
                'mappings' => json_encode($mappings, JSON_THROW_ON_ERROR),
            ];
            if ($id === false) {
                $changes[] = ['insert', null, $record];
            } else {
                $changes[] = ['update', $id, $record];
            }
        }
        if ($errors !== [] || $changes === []) {
            return $errors;
        }
        $DB->beginTransaction();
        try {
            foreach ($changes as [$action, $id, $record]) {
                $success = match ($action) {
                    'delete' => $DB->delete('glpi_plugin_reservation_genericfilters', ['id' => $id]),
                    'insert' => $DB->insert('glpi_plugin_reservation_genericfilters', $record),
                    'update' => $DB->update('glpi_plugin_reservation_genericfilters', $record, ['id' => $id]),
                };
                if ($success === false) {
                    throw new RuntimeException('Could not save filter configuration.');
                }
            }
            $DB->commit();
        } catch (Throwable $error) {
            $DB->rollBack();
            throw $error;
        }
        return $errors;
    }

    public static function directOptionType($item, array $option): ?string
    {
        $field = $option['field'] ?? null;
        if (($option['datatype'] ?? null) === 'dropdown' && is_string($field)) {
            if (
                ($option['table'] ?? null) === 'glpi_groups'
                && ($option['linkfield'] ?? null) === 'groups_id'
                && $item instanceof AssignableItemInterface
                && ($option['joinparams']['beforejoin']['table'] ?? null) === 'glpi_groups_items'
                && ($option['joinparams']['beforejoin']['joinparams']['jointype'] ?? null) === 'itemtype_item'
                && ($option['joinparams']['beforejoin']['joinparams']['condition']['NEWTABLE.type'] ?? null) === Group_Item::GROUP_TYPE_NORMAL
                && empty($option['computation']) && empty($option['nosearch'])
            ) {
                return 'dropdown';
            }
            if (
                ($option['table'] ?? null) === 'glpi_groups'
                && ($option['linkfield'] ?? null) === 'groups_id'
                && !$item instanceof AssignableItemInterface && $item->isField('groups_id')
                && empty($option['joinparams']) && empty($option['computation'])
                && empty($option['forcegroupby']) && empty($option['nosearch'])
            ) {
                return 'dropdown';
            }
            if (
                ($option['table'] ?? null) === 'glpi_states'
                && ($option['linkfield'] ?? null) === 'states_id'
                && $item->isField('states_id')
                && empty($option['joinparams']) && empty($option['computation'])
                && empty($option['forcegroupby']) && empty($option['nosearch'])
            ) {
                return 'dropdown';
            }
        }
        if (
            !is_string($field)
            || !empty($option['joinparams'])
            || !empty($option['computation'])
            || !empty($option['condition'])
            || !empty($option['forcegroupby'])
            || !empty($option['nosearch'])
        ) {
            return null;
        }

        if (($option['datatype'] ?? null) === 'dropdown') {
            $table = $option['table'] ?? null;
            $linkfield = $option['linkfield'] ?? null;
            if (
                !is_string($table) || !is_string($linkfield) || !$item->isField($linkfield)
                || in_array($linkfield, ['groups_id', 'states_id', 'locations_id', 'entities_id'], true)
            ) {
                return null;
            }
            $itemtype = getItemTypeForTable($table);
            return is_string($itemtype) && is_subclass_of($itemtype, CommonDropdown::class) ? 'dropdown' : null;
        }

        if (($option['table'] ?? null) !== $item->getTable() || !$item->isField($field)) {
            return null;
        }

        return match ($option['datatype'] ?? null) {
            'string', 'text', 'itemlink' => 'text',
            'number', 'decimal' => 'number',
            'bool' => 'boolean',
            'date' => 'date',
            'datetime' => 'datetime',
            default => null,
        };
    }

    public static function applyDirectCriteria(array &$criteria, $item, ?array $option, array $filter, $value): bool
    {
        if ($value === null || $value === '' || $value === []) {
            return true;
        }
        if ($option === null) {
            return ($filter['missing'] ?? 'include') === 'include';
        }
        $type = self::directOptionType($item, $option);
        if ($type === null || ($type !== 'dropdown' && !is_scalar($value))) {
            return false;
        }

        $operator = $filter['operator'] ?? 'equals';
        if (!in_array($operator, self::OPERATORS[$type], true)) {
            return false;
        }
        if ($type === 'dropdown') {
            $value = self::normalizeIds($value);
            if ($value === []) {
                return false;
            }
        } else {
            $value = (string) $value;
        }
        if ($type === 'boolean') {
            if (!in_array($value, ['0', '1'], true)) {
                return false;
            }
            $value = (int) $value;
        } elseif ($type === 'number') {
            if (!is_numeric($value)) {
                return false;
            }
        } elseif ($type === 'date' || $type === 'datetime') {
            $format = $type === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s';
            $date = DateTime::createFromFormat('!' . $format, $value);
            if ($date === false || $date->format($format) !== $value) {
                return false;
            }
        } elseif ($type === 'text' && strlen($value) > 2048) {
            return false;
        }

        if ($type === 'dropdown' && ($option['table'] ?? null) === 'glpi_groups' && $item instanceof AssignableItemInterface) {
            return self::applyGroupCriteria($criteria, $item, $value, $filter['unset'] ?? 'exclude');
        }

        $field = $item->getTable() . '.' . ($type === 'dropdown' ? $option['linkfield'] : $option['field']);
        $comparison = match ($operator) {
            'contains' => ['LIKE', '%' . addcslashes($value, '%_\\') . '%'],
            'gt' => ['>', $value],
            'gte' => ['>=', $value],
            'lt' => ['<', $value],
            'lte' => ['<=', $value],
            default => is_string($value) && strtolower($value) === 'null' ? ['=', $value] : $value,
        };
        $condition = [$field => $comparison];
        if (($filter['unset'] ?? 'exclude') === 'include') {
            $choices = [[$field => null], $condition];
            if ($type === 'text') {
                $choices[] = [$field => ''];
            } elseif ($type === 'dropdown') {
                $choices[] = [$field => 0];
            }
            $condition = ['OR' => $choices];
        }
        $criteria['WHERE'][] = $condition;
        return true;
    }

    public static function getDefaultIds(string $field): array
    {
        global $DB;

        if (!in_array($field, ['groups_id', 'states_id'], true)) {
            return [];
        }

        $ids = [];
        foreach ($DB->request([
            'SELECT' => 'items_id',
            'FROM' => 'glpi_plugin_reservation_filterdefaults',
            'WHERE' => ['filter_name' => $field],
            'ORDERBY' => 'items_id',
        ]) as $row) {
            $ids[] = (int) $row['items_id'];
        }
        return $ids;
    }

    public static function resolveGenericSelections(array $definitions, ?array $submitted): array
    {
        $selections = [];
        foreach ($definitions as $id => $definition) {
            if (empty($definition['is_active'])) {
                continue;
            }
            $value = $submitted === null
                ? ($definition['default_value'] ?? '')
                : ($submitted[$id] ?? (($definition['filter_type'] ?? '') === 'dropdown' ? [] : ''));
            if (($definition['filter_type'] ?? '') === 'dropdown') {
                if ($submitted === null && ($definition['default_mode'] ?? 'fixed') === 'none') {
                    $value = [];
                } elseif ($submitted === null && ($definition['default_mode'] ?? 'fixed') === 'user_groups') {
                    Session::loadGroups();
                    $value = $_SESSION['glpigroups'] ?? [];
                }
                if ($value === '' || $value === null) {
                    $value = [];
                }
                $domain = null;
                foreach ($definition['mappings'] ?? [] as $mapping) {
                    if (is_array($mapping) && is_string($mapping['table'] ?? null)) {
                        $domain = $mapping['table'];
                        break;
                    }
                }
                $value = self::validateDropdownSelections(
                    $domain,
                    $value,
                    !empty($definition['mappings']['_legacy_defaults'])
                ) ?? ['__invalid__'];
            }
            $selections[$id] = $value;
        }
        return $selections;
    }

    public static function applyGenericCriteria(array &$criteria, $item, array $definitions, array $selections, array $options): bool
    {
        foreach ($definitions as $id => $definition) {
            if (empty($definition['is_active'])) {
                continue;
            }
            $value = $selections[$id] ?? '';
            if ($value === '' || $value === []) {
                continue;
            }
            if ((!is_scalar($value) && (($definition['filter_type'] ?? '') !== 'dropdown' || !is_array($value))) || !empty($definition['invalid_mappings'])) {
                return false;
            }
            if (($definition['filter_type'] ?? '') === 'dropdown' && self::normalizeIds($value) === []) {
                return false;
            }
            $itemtype = $item::class;
            $mappings = $definition['mappings'] ?? [];
            if (!is_array($mappings) || !array_key_exists($itemtype, $mappings)) {
                return false;
            }
            $mapping = $mappings[$itemtype];
            $option = null;
            if ($mapping !== null) {
                if (!is_array($mapping)) {
                    return false;
                }
                $option = $options[$mapping['option_id'] ?? 0] ?? null;
                if (!is_array($option) || !self::matchesSavedOption($item, $option, $mapping, $definition['filter_type'])) {
                    return false;
                }
            }
            if (!self::applyDirectCriteria($criteria, $item, $option, [
                'operator' => $definition['operator'],
                'missing' => $definition['missing_policy'],
                'unset' => $definition['unset_policy'],
            ], $value)) {
                return false;
            }
        }
        return true;
    }

    private static function applyGroupCriteria(array &$criteria, $item, array $ids, string $unsetPolicy): bool
    {
        $table = $item->getTable();
        $matching = new QuerySubQuery([
            'SELECT' => 'items_id',
            'FROM' => Group_Item::getTable(),
            'WHERE' => [
                'itemtype' => $item::class,
                'type' => Group_Item::GROUP_TYPE_NORMAL,
                'groups_id' => $ids,
            ],
        ]);
        if ($unsetPolicy === 'include') {
            $assigned = new QuerySubQuery([
                'SELECT' => 'items_id',
                'FROM' => Group_Item::getTable(),
                'WHERE' => [
                    'itemtype' => $item::class,
                    'type' => Group_Item::GROUP_TYPE_NORMAL,
                ],
            ]);
            $criteria['WHERE'][] = ['OR' => [
                ["$table.id" => $matching],
                ["$table.id" => ['NOT IN', $assigned]],
            ]];
        } else {
            $criteria['WHERE'][] = ["$table.id" => $matching];
        }
        return true;
    }

    public static function applyCriteria(array &$criteria, $item, string $table, array $selections): bool
    {
        $generic = $selections['generic'] ?? [];
        if (!empty($generic['definitions']) && !empty($generic['values'])) {
            return self::applyGenericCriteria(
                $criteria,
                $item,
                $generic['definitions'],
                $generic['values'],
                self::getSearchOptions($item::class)
            );
        }
        return true;
    }

    public static function normalizeIds($values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $ids = [];
        foreach ($values as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }
}