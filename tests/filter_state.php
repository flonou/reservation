<?php

define('GLPI_ROOT', dirname(__DIR__));
require_once dirname(__DIR__) . '/inc/filter.class.php';

$enabled = ['groups_id' => true, 'states_id' => false];
$defaults = ['groups_id' => [3, 5], 'states_id' => [7]];

$initial = PluginReservationFilter::resolveSelections($enabled, null, $defaults);
if ($initial !== ['groups_id' => [3, 5], 'states_id' => []]) {
    throw new RuntimeException('Initial selections must use defaults only for enabled filters.');
}

$cleared = PluginReservationFilter::resolveSelections($enabled, ['groups_id' => []], $defaults);
if ($cleared !== ['groups_id' => [], 'states_id' => []]) {
    throw new RuntimeException('Explicitly cleared selections must not restore defaults.');
}

$submitted = PluginReservationFilter::resolveSelections(
    ['groups_id' => true, 'states_id' => true],
    ['groups_id' => ['5', 5, 'bad', 0, -1], 'states_id' => ['7', '9']],
    $defaults
);
if ($submitted !== ['groups_id' => [5], 'states_id' => [7, 9]]) {
    throw new RuntimeException('Selections must contain unique positive integer IDs.');
}

$item = new class {
    public function isField($field): bool
    {
        return in_array($field, ['groups_id', 'states_id'], true);
    }
};
$criteria = ['WHERE' => [['active' => 1]]];
if (!PluginReservationFilter::applyCriteria($criteria, $item, 'glpi_computers', $submitted)) {
    throw new RuntimeException('Supported item types must be included.');
}
if ($criteria['WHERE'] !== [
    ['active' => 1],
    ['glpi_computers.groups_id' => [5]],
    ['glpi_computers.states_id' => [7, 9]],
]) {
    throw new RuntimeException('Selected groups and statuses must be combined with existing criteria.');
}

$unsupported = new class {
    public function isField($field): bool
    {
        return false;
    }
};
if (PluginReservationFilter::applyCriteria($criteria, $unsupported, 'glpi_other', $submitted)) {
    throw new RuntimeException('An item type missing a selected field must not match.');
}

$unfiltered = ['WHERE' => [['active' => 1]]];
if (!PluginReservationFilter::applyCriteria($unfiltered, $unsupported, 'glpi_other', [])) {
    throw new RuntimeException('Unsupported item types must remain visible when filters are empty.');
}
if ($unfiltered !== ['WHERE' => [['active' => 1]]]) {
    throw new RuntimeException('Empty filters must not alter existing criteria.');
}

echo "Filter state checks passed.\n";