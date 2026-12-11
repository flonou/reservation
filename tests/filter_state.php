<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

define('GLPI_ROOT', dirname(__DIR__));
require_once dirname(__DIR__) . '/inc/filter.class.php';

class CommonDropdown {}
class TestFilterDropdown extends CommonDropdown {}
class Session
{
    public static int $groupLoads = 0;

    public static function loadGroups(): void
    {
        self::$groupLoads++;
        $_SESSION['glpigroups'] = [];
    }
}

function getItemTypeForTable($table)
{
    return $table === 'glpi_manufacturers' ? TestFilterDropdown::class : '';
}

if (PluginReservationFilter::normalizeIds(['5', 5, 'bad', 0, -1]) !== [5]) {
    throw new RuntimeException('Selections must contain unique positive integer IDs.');
}

$metadataItem = new class {
    public function getTable(): string
    {
        return 'glpi_computers';
    }

    public function isField($field): bool
    {
        return in_array($field, ['name', 'serial', 'is_recursive', 'manufacturers_id'], true);
    }
};
$direct = ['table' => 'glpi_computers', 'field' => 'serial', 'datatype' => 'string'];
if (PluginReservationFilter::directOptionType($metadataItem, $direct) !== 'text') {
    throw new RuntimeException('Direct searchable string fields must be available as text filters.');
}
if (PluginReservationFilter::directOptionType($metadataItem, $direct + ['joinparams' => ['jointype' => 'itemtype_item']]) !== null) {
    throw new RuntimeException('Fields with unverified joins must not be treated as direct columns.');
}
if (PluginReservationFilter::directOptionType($metadataItem, ['table' => 'glpi_other', 'field' => 'serial', 'datatype' => 'string']) !== null) {
    throw new RuntimeException('A field on another table must not be treated as a direct column.');
}
$dropdownOption = ['table' => 'glpi_manufacturers', 'field' => 'name', 'linkfield' => 'manufacturers_id', 'datatype' => 'dropdown'];
if (PluginReservationFilter::directOptionType($metadataItem, $dropdownOption) !== 'dropdown') {
    throw new RuntimeException('A verified dropdown foreign key must be available as a dropdown filter.');
}
$dropdownCriteria = ['WHERE' => []];
if (!PluginReservationFilter::applyDirectCriteria($dropdownCriteria, $metadataItem, $dropdownOption, ['operator' => 'equals', 'unset' => 'include'], ['3', '5'])) {
    throw new RuntimeException('A dropdown filter must accept multiple selected values.');
}
if ($dropdownCriteria['WHERE'][0] !== ['OR' => [
    ['glpi_computers.manufacturers_id' => null],
    ['glpi_computers.manufacturers_id' => [3, 5]],
    ['glpi_computers.manufacturers_id' => 0],
]]) {
    throw new RuntimeException('Dropdown values must use the foreign key and include unset only when configured.');
}
if (PluginReservationFilter::matchesSavedOption($metadataItem, $dropdownOption, $dropdownOption, 'dropdown') !== true) {
    throw new RuntimeException('An unchanged dropdown mapping must remain valid.');
}
$changedDropdown = $dropdownOption;
$changedDropdown['linkfield'] = 'other_id';
if (PluginReservationFilter::matchesSavedOption($metadataItem, $dropdownOption, $changedDropdown, 'dropdown')) {
    throw new RuntimeException('A dropdown foreign-key change must invalidate the saved mapping.');
}
if (!PluginReservationFilter::matchesSavedOption($metadataItem, $direct, $direct, 'text')) {
    throw new RuntimeException('A saved mapping must match unchanged field metadata.');
}
if (PluginReservationFilter::matchesSavedOption($metadataItem, $direct, ['table' => 'glpi_computers', 'field' => 'name', 'datatype' => 'string'], 'text')) {
    throw new RuntimeException('A changed field mapping must not be silently accepted.');
}

$genericCriteria = ['WHERE' => [['active' => 1]]];
$booleanOption = ['table' => 'glpi_computers', 'field' => 'is_recursive', 'datatype' => 'bool'];
if (!PluginReservationFilter::applyDirectCriteria($genericCriteria, $metadataItem, $booleanOption, ['operator' => 'equals'], '0')) {
    throw new RuntimeException('False must be accepted as an active boolean filter value.');
}
if ($genericCriteria['WHERE'][1] !== ['glpi_computers.is_recursive' => 0]) {
    throw new RuntimeException('False must produce a matching criterion instead of being treated as empty.');
}

$missingCriteria = ['WHERE' => []];
if (!PluginReservationFilter::applyDirectCriteria($missingCriteria, $metadataItem, null, ['missing' => 'include'], 'abc')) {
    throw new RuntimeException('An explicitly missing field must follow its configured policy.');
}
if (PluginReservationFilter::applyDirectCriteria($missingCriteria, $metadataItem, $direct + ['joinparams' => ['jointype' => 'itemtype_item']], ['missing' => 'include'], 'abc')) {
    throw new RuntimeException('An unsupported mapping must not be treated as a missing field.');
}

$unsetCriteria = ['WHERE' => []];
if (!PluginReservationFilter::applyDirectCriteria($unsetCriteria, $metadataItem, $direct, ['operator' => 'contains', 'unset' => 'include'], 'abc')) {
    throw new RuntimeException('A supported text filter must accept the unset-value policy.');
}
if ($unsetCriteria['WHERE'][0] !== ['OR' => [
    ['glpi_computers.serial' => null],
    ['glpi_computers.serial' => ['LIKE', '%abc%']],
    ['glpi_computers.serial' => ''],
]]) {
    throw new RuntimeException('An unset text value must be included independently of normal matches.');
}

$literalNullCriteria = ['WHERE' => []];
PluginReservationFilter::applyDirectCriteria($literalNullCriteria, $metadataItem, $direct, ['operator' => 'equals'], 'null');
if ($literalNullCriteria['WHERE'][0] !== ['glpi_computers.serial' => ['=', 'null']]) {
    throw new RuntimeException('The literal text null must not be interpreted as SQL NULL.');
}

$genericDefinitions = [
    1 => ['is_active' => 1, 'default_value' => '0'],
    2 => ['is_active' => 0, 'default_value' => 'hidden'],
];
if (PluginReservationFilter::resolveGenericSelections($genericDefinitions, null) !== [1 => '0']) {
    throw new RuntimeException('Enabled generic defaults must preserve zero values.');
}
if (PluginReservationFilter::resolveGenericSelections($genericDefinitions, []) !== [1 => '']) {
    throw new RuntimeException('Explicitly cleared generic filters must not restore defaults.');
}
$dropdownDefinitions = [3 => ['is_active' => 1, 'filter_type' => 'dropdown', 'default_value' => [3], 'mappings' => []]];
if (PluginReservationFilter::resolveGenericSelections($dropdownDefinitions, [3 => '']) !== [3 => []]) {
    throw new RuntimeException('An empty dropdown submission must clear the filter.');
}
$userGroups = [4 => [
    'is_active' => 1,
    'filter_type' => 'dropdown',
    'default_mode' => 'user_groups',
    'default_value' => [],
    'mappings' => ['Computer' => ['table' => 'glpi_groups']],
]];
if (PluginReservationFilter::resolveGenericSelections($userGroups, null) !== [4 => []] || Session::$groupLoads !== 1) {
    throw new RuntimeException('Generic group defaults must resolve the current user\'s groups.');
}
if (PluginReservationFilter::resolveGenericSelections($userGroups, [4 => []]) !== [4 => []] || Session::$groupLoads !== 1) {
    throw new RuntimeException('Clearing a group filter must not reapply the current-user default.');
}
$userGroups[4]['default_mode'] = 'none';
$userGroups[4]['default_value'] = [3];
if (PluginReservationFilter::resolveGenericSelections($userGroups, null) !== [4 => []]) {
    throw new RuntimeException('The no-default mode must not apply stored group selections.');
}

$genericItemType = $metadataItem::class;
$definition = [
    'is_active' => 1,
    'filter_type' => 'text',
    'operator' => 'equals',
    'missing_policy' => 'include',
    'unset_policy' => 'exclude',
    'mappings' => [$genericItemType => ['option_id' => 5] + $direct],
];
$genericQuery = ['WHERE' => []];
if (!PluginReservationFilter::applyGenericCriteria($genericQuery, $metadataItem, [1 => $definition], [1 => 'abc'], [5 => $direct])) {
    throw new RuntimeException('A valid generic mapping must be applied.');
}
if ($genericQuery['WHERE'] !== [['glpi_computers.serial' => 'abc']]) {
    throw new RuntimeException('The mapped generic field must be used for filtering.');
}
if (PluginReservationFilter::applyGenericCriteria($genericQuery, $metadataItem, [1 => $definition], [1 => 'abc'], [])) {
    throw new RuntimeException('A stale mapping must not silently broaden results.');
}
$dropdownDefinition = $definition;
$dropdownDefinition['filter_type'] = 'dropdown';
$dropdownDefinition['mappings'][$genericItemType] = null;
if (PluginReservationFilter::applyGenericCriteria($genericQuery, $metadataItem, [1 => $dropdownDefinition], [1 => ['__invalid__']], [])) {
    throw new RuntimeException('Invalid dropdown values must not be accepted by the missing-field policy.');
}

echo "Filter state checks passed.\n";