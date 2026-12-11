<?php

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access directly to this file");
}

include_once(__DIR__ . '/includes.php');

class PluginReservationConfig extends CommonDBTM
{
    public static function getConfigurationValue($name, $defaultValue = 0)
    {
        global $DB;
        $query = "SELECT * FROM glpi_plugin_reservation_configs WHERE `name`='" . $name . "'";
        $value = $defaultValue;
        if ($result = $DB->doQuery($query)) {
            if ($DB->numrows($result) > 0) {
                while ($row = $DB->fetchAssoc($result)) {
                    $value = $row['value'];
                }
            }
        }
        return $value;
    }

    public function setConfigurationValue($name, $value = '')
    {
        global $DB;

        if ($value != '') {
            $query = "INSERT INTO glpi_plugin_reservation_configs (name,value) VALUES('" . $name . "','" . $value . "') ON DUPLICATE KEY UPDATE value=Values(value)";
            $DB->doQuery($query) or die($DB->error());
        }
    }

    public function setMailAutomaticAction($value = 1)
    {
        global $DB;

        $query = "UPDATE `glpi_crontasks` SET state='" . $value . "' WHERE name = 'sendMailLateReservations'";
        $DB->doQuery($query) or die($DB->error());
    }

    public function showForm($ID, array $option = [])
    {
        echo "<form id=\"formPluginReservationConfigs\" method='post' action='" . $this->getFormURL() . "'>";
        if ($ID === 1) {
            $this->mainConfigView();
        }
        if ($ID === 2) {
            $this->categoryConfigView($option[0]);
        }
        Html::closeForm();
        return true;
    }

    private function categoryConfigView($category)
    {
        $all_reservation_items = PluginReservationCategory::getReservationItems('', '', false, ["filter_is_active" => false]);
        echo "<div class='center'>";
        echo "<script>$('#formPluginReservationConfigs').submit( function(eventObj) {
            var items = document.getElementById('select_selectedItems');
            for (let i = 0; i < items.options.length; i++) {
                var item = items.options[i];
                $('<input />').attr('type', 'hidden')
                    .attr('name', 'option_selectedItems_'+item.value)
                    .attr('value',item.value)
                    .appendTo('#formPluginReservationConfigs');
            }
            return true;
        });</script>";
        echo '<h1>' . $category . '</h1>';
        echo "<table class='tab_cadre_fixe'  cellpadding='2'>";
        echo '<input type="hidden" name="configCategoryItems" value="' . $category . '">';
        echo '<tr>';
        echo '<th style="text-align: right;">' . __('Available Items', "reservation") . '</th>';
        echo '<th></th>';
        echo '<th style="text-align: left;">' . __('Selected Items', "reservation") . '</th>';
        echo '</tr>';

        echo '<tr>';
        echo '<td style="text-align: right;">';
        $availableItems_array = array_filter(
            $all_reservation_items,
            function ($element) {
                return ($element['category_name'] === 'zzpluginnotcategorized' || is_null($element['category_name']));
            }
        );
        $selectedItems_array = array_filter(
            $all_reservation_items,
            function ($element) use ($category) {
                return ($element['category_name'] === $category);
            }
        );
        echo '<div id=div_availableItems>';
        echo '<select id="select_availableItems" size="' . (count($availableItems_array) + count($selectedItems_array)) . '">';
        foreach ($availableItems_array as $item) {
            echo '<option value="' . $item['id'] . '">' . $item['name'] . '</option>';
        }
        echo '</select>';
        echo '</div>';

        echo '</td>';
        echo '<td style="text-align: center;">';
        echo '<div style="text-align: center;">';
        echo '<div><button class="submit"  type="button" onclick="upItemInCategory()" >' . _sx('button', '↑') . '</button></div>';
        echo '<div>';
        echo '<button style="margin-right:10px;" type="button" onclick="removeItemFromCategory()"  >' . _sx('button', '←') . '</button>';
        echo '<button style="margin-left:10px;" type="button" onclick="addItemToCategory()" >' . _sx('button', '→') . '</button>';
        echo '</div>';
        echo '<div><button class="submit"  type="button" onclick="downItemInCategory()" >' . _sx('button', '↓') . '</button></div>';
        echo '</div>';
        echo '</td>';
        echo '<td style="text-align: left;">';

        echo '<div id=div_selectedItems>';
        echo '<select id="select_selectedItems" size="' . (count($availableItems_array) + count($selectedItems_array)) . '">';
        foreach ($selectedItems_array as $item) {
            echo '<option value="' . $item['id'] . '">' . $item['name'] . '</option>';
        }
        echo '</select>';
        echo '</div>';

        echo '</td>';
        echo '</tr>';
        echo '<tr>';
        echo '<td colspan="3">';
        echo '<input class="submit" type="submit" value="' . _sx('button', 'Save') . '">';
        echo '</td>';
        echo '</tr>';
        echo '</table>';
    }

    private function mainConfigView()
    {
        echo "<div class='center'>";
        echo "<table class='tab_cadre_fixe'  cellpadding='2'>";
        echo "<th>" . __('Configuration') . "</th>";

        // extension time
        $extension_time = $this->getConfigurationValue("extension_time", 'default');
        echo '<tr class="tab_bg_2">';
        echo "<td>";
        echo __('Duration added (in hour) to reservations expiring and not checkout', "reservation");
        echo "<br>";
        echo __('By defaut, use value of <b>step for the hours</b> defined in <I>General Setup > Assistance</I>', "reservation") . " : ";
        echo "<select name=\"extension_time\">";
        echo "<option value=\"default\" " . ($extension_time == 'default' ? 'selected="selected"' : '') . ">" . __('Default', "reservation") . "</option>";
        for ($h = 1; $h <= 24; $h++) {
            echo "<option value=\"" . $h . "\" " . ($extension_time == $h ? 'selected="selected"' : '') . ">" . $h . " </option>";
        }
        echo "</select>";
        echo "</td>";
        echo "</tr>";

        // mode_auto for mailing
        $mode_auto = $this->getConfigurationValue("mode_auto");
        echo '<tr class="tab_bg_2">';
        echo "<td>";
        echo __('Method used to send e-mails to users with late reservations', "reservation") . " : ";
        echo "<select name=\"mode_auto\">";
        echo "<option value=\"1\" " . ($mode_auto ? 'selected="selected"' : '') . ">" . __('Automatic', "reservation") . "</option>";
        echo "<option value=\"0\" " . ($mode_auto ? '' : 'selected="selected"') . ">" . __('Manual', "reservation") . "</option>";
        echo "</select>";
        echo "</td>";
        echo "</tr>";

        // conflicted reservation
        $conflict_action = $this->getConfigurationValue("conflict_action");
        echo '<tr class="tab_bg_2">';
        echo "<td>";
        echo __('Method used when there is a conflicted reservation', "reservation") . " : ";
        echo "<select name=\"conflict_action\">";
        echo "<option value=\"delete\" " . ($conflict_action == 'delete' ? 'selected="selected"' : '') . ">" . __('Delete the conflicted reservation', "reservation") . "</option>";
        echo "<option value=\"delay\" " . ($conflict_action == 'delay' ? 'selected="selected"' : '') . ">" . __('Delay the start of the conflicted reservation', "reservation") . "</option>";
        echo "</select>";
        echo "</td>";
        echo "</tr>";

        // read and make access
        $read_make_access = $this->getConfigurationValue("read_make_access", 0);
        echo '<tr class="tab_bg_2">';
        echo "<input type=\"hidden\" name=\"read_make_access\" value=\"0\">";
        echo "<td style=\"padding-left:20px;\">";
        echo "<input type=\"checkbox\" name=\"read_make_access\" value=\"1\" " . ($read_make_access ? 'checked' : '') . "> ";
        echo __('Enable access for users with Read and Make a reservation right', 'reservation') . "</td>";
        echo '</tr>';

        $only_ckeckin_own = $this->getConfigurationValue("only_ckeckin_own", 1);
        if ($read_make_access) {
            // only checkin own reservation (by pass for admins)
            echo '<tr class="tab_bg_2">';
            echo "<input type=\"hidden\" name=\"only_ckeckin_own\" value=\"0\">";
            echo "<td style=\"padding-left:20px;\">";
            echo "<input type=\"checkbox\" name=\"only_ckeckin_own\" value=\"1\" " . ($only_ckeckin_own ? 'checked' : '') . "> ";
            echo __('Users can only checkin/out and edit their own reservations (bypass for admins with delete rights)', 'reservation') . "</td>";
            echo '</tr>';
        }

        // checkin
        $checkin = $this->getConfigurationValue("checkin", 0);
        $checkin_timeout = $this->getConfigurationValue("checkin_timeout", 1);
        $checkin_action = $this->getConfigurationValue("checkin_action", '2');
        $auto_checkin = $this->getConfigurationValue("auto_checkin", '0');
        $auto_checkin_time = $this->getConfigurationValue("auto_checkin_time", '1');
        echo '<tr class="tab_bg_2">';
        echo "<td style=\"padding-left:20px;\">";
        echo "<input type=\"hidden\" name=\"checkin\" value=\"0\">";
        echo "<input onclick=\"javascript:afficher_cacher_simple('checkin_config');\" type=\"checkbox\" name=\"checkin\" value=\"1\" " . ($checkin ? 'checked' : '') . "> ";
        echo __('Enable check in', 'reservation') . "</td>";
        echo '</tr>';

        // checkin action
        echo '<tr class="tab_bg_2">';
        echo "<td>";
        if ($checkin) {
            echo '<table id="checkin_config">';
        } else {
            echo '<table id="checkin_config" style="display:none;" >';
        }
        echo '<tr>';
        echo "<td>";
        echo __('Action when reservation are not checkin', "reservation") . " : ";
        echo "<select name=\"checkin_action\">";
        echo "<option value=\"0\" " . ($checkin_action == '0' ? 'selected="selected"' : '') . ">" . __('Do Nothing', "reservation") . "</option>";
        echo "<option value=\"1\" " . ($checkin_action == '1' ? 'selected="selected"' : '') . ">" . __('Warn', "reservation") . "</option>";
        echo "<option value=\"2\" " . ($checkin_action == '2' ? 'selected="selected"' : '') . ">" . __('Warn and delete unclaimed reservation', "reservation") . "</option>";
        echo "</select>";
        echo "</td>";
        echo "</tr>";

        // checkin timeout
        echo '<tr>';
        echo "<td>";
        echo __('Waiting time (in hour) to cancel the unclaimed reservation', "reservation") . " : ";
        echo "<select name=\"checkin_timeout\">";
        for ($h = 1; $h <= 24; $h++) {
            echo "<option value=\"" . $h . "\" " . ($checkin_timeout == $h ? 'selected="selected"' : '') . ">" . $h . " </option>";
        }
        echo "</select>";
        echo '</td>';
        echo "</tr>";

        // auto checkin
        echo '<tr>';
        echo "<td>";
        echo "<input type=\"hidden\" name=\"auto_checkin\" value=\"0\">";
        echo "<input onclick=\"javascript:afficher_cacher_simple('auto_checkin_config');\" type=\"checkbox\" name=\"auto_checkin\" value=\"1\" " . ($auto_checkin ? 'checked' : '') . "> ";
        echo __('Enable auto check in', 'reservation') . "</td>";
        echo '<tr class="tab_bg_2">';
        echo "<td>";
        if ($auto_checkin) {
            echo '<table id="auto_checkin_config">';
        } else {
            echo '<table id="auto_checkin_config" style="display:none;" >';
        }
        echo '<tr>';
        echo "<td>";
        echo __('for reservations made until (in minutes) ', "reservation") . " : ";
        echo "<select name=\"auto_checkin_time\">";
        echo "<option value=\"" . $h . "\" " . ($auto_checkin_time == '1' ? 'selected="selected"' : '') . ">" . '1' . " </option>";
        for ($h = 5; $h <= 60; $h += 5) {
            echo "<option value=\"" . $h . "\" " . ($auto_checkin_time == $h ? 'selected="selected"' : '') . ">" . $h . " </option>";
        }
        echo "</select>";
        echo '</td>';
        echo "</tr>";
        echo '</table>';
        echo '</td>';
        echo "</tr>";
        echo '</td>';
        echo "</tr>";

        echo '</table>';
        echo "</table>";

        // define tabs
        echo "<table class='tab_cadre_fixe'  cellpadding='2'>";
        echo "<th>" . __('Tab Configuration', "reservation") . "</th>";
        // my reservation tab
        $tabmine = $this->getConfigurationValue("tabmine", 0);
        echo '<tr class="tab_bg_2">';
        echo "<input type=\"hidden\" name=\"tabmine\" value=\"0\">";
        echo "<td style=\"padding-left:20px;\">";
        echo "<input type=\"checkbox\" name=\"tabmine\" value=\"1\" " . ($tabmine ? 'checked' : '') . "> ";
        echo __('My Reservation tab', "reservation") . "</td>";
        echo "</tr>";
        // current reservation tab
        $tabcurrent = $this->getConfigurationValue("tabcurrent", 1);
        echo '<tr class="tab_bg_2">';
        echo "<input type=\"hidden\" name=\"tabcurrent\" value=\"0\">";
        echo "<td style=\"padding-left:20px;\">";
        echo "<input type=\"checkbox\" name=\"tabcurrent\" value=\"1\" " . ($tabcurrent ? 'checked' : '') . "> ";
        echo __('Current Reservation tab', "reservation") . "</td>";
        echo "</tr>";
        // incoming reservation tab
        $tabcoming = $this->getConfigurationValue("tabcoming", 0);
        echo '<tr class="tab_bg_2">';
        echo "<input type=\"hidden\" name=\"tabcoming\" value=\"0\">";
        echo "<td style=\"padding-left:20px;\">";
        echo "<input type=\"checkbox\" name=\"tabcoming\" value=\"1\" " . ($tabcoming ? 'checked' : '') . "> ";
        echo __('Incoming Reservation tab', "reservation") . "</td>";
        echo "</tr>";
        echo "</table>";

        // custom categories
        echo "<table class='tab_cadre_fixe'  cellpadding='2'>";
        echo "<th>" . __('Categories Configuration', "reservation") . "</th>";
        $custom_categories = $this->getConfigurationValue("custom_categories", 0);
        echo '<tr class="tab_bg_2">';
        echo "<input type=\"hidden\" name=\"custom_categories\" value=\"0\">";
        echo "<td style=\"padding-left:20px;\">";
        echo "<input onclick=\"javascript:afficher_cacher_simple('custom_categories_view');\" type=\"checkbox\" name=\"custom_categories\" value=\"1\" " . ($custom_categories ? 'checked' : '') . "> ";
        echo __('Use custom categories', "reservation") . "</td>";
        echo "</tr>";
        if ($custom_categories) {
            $use_items_types = $this->getConfigurationValue("use_items_types", 0);
            echo '<tr class="tab_bg_2">';
            echo "<input type=\"hidden\" name=\"use_items_types\" value=\"0\">";
            echo "<td style=\"padding-left:20px;\">";
            echo "<input onclick=\"javascript:afficher_cacher_simple('use_items_types_view');\" type=\"checkbox\" name=\"use_items_types\" value=\"1\" " . ($use_items_types ? 'checked' : '') . "> ";
            echo __('Use items types when not in a custom category', "reservation") . "</td>";
            echo "</tr>";
            echo '<tr class="tab_bg_2" id="use_items_types">';
            echo $this->showConfigCategoriesForm();
            echo "</tr>";
        }
        echo "</table>";

        // tooltip
        echo "<table class='tab_cadre_fixe'  cellpadding='2'>";
        echo "<th>" . __('ToolTip Configuration', "reservation") . "</th>";
        $tooltip = $this->getConfigurationValue("tooltip");
        echo '<tr class="tab_bg_2">';
        echo "<input type=\"hidden\" name=\"tooltip\" value=\"0\">";
        echo "<td> ";
        echo "<input type=\"checkbox\" name=\"tooltip\" value=\"1\" " . ($tooltip ? 'checked' : '') . "> ";
        echo __('ToolTip', "reservation") . "</td>";
        echo "</tr>";

        if ($tooltip) {
            $comment = $this->getConfigurationValue("comment");
            echo "<tr>";
            echo "<input type=\"hidden\" name=\"comment\" value=\"0\">";
            echo "<td style=\"padding-left:20px;\">";
            echo "<input type=\"checkbox\" name=\"comment\" value=\"1\" " . ($comment ? 'checked' : '') . "> " . __('Comment') . "</td>";
            echo "</tr>";

            $location = $this->getConfigurationValue("location");
            echo "<tr>";
            echo "<input type=\"hidden\" name=\"location\" value=\"0\">";
            echo "<td style=\"padding-left:20px;\">";
            echo "<input type=\"checkbox\" name=\"location\" value=\"1\" " . ($location ? 'checked' : '') . "> " . __('Location') . "</td>";
            echo "</tr>";

            $serial = $this->getConfigurationValue("serial");
            echo "<tr>";
            echo "<input type=\"hidden\" name=\"serial\" value=\"0\">";
            echo "<td style=\"padding-left:20px;\">";
            echo "<input type=\"checkbox\" name=\"serial\" value=\"1\" " . ($serial ? 'checked' : '') . "> " . __('Serial number') . "</td>";
            echo "</tr>";

            $inventory = $this->getConfigurationValue("inventory");
            echo "<tr>";
            echo "<input type=\"hidden\" name=\"inventory\" value=\"0\">";
            echo "<td style=\"padding-left:20px;\">";
            echo "<input type=\"checkbox\" name=\"inventory\" value=\"1\" " . ($inventory ? 'checked' : '') . "> " . __('Inventory number') . "</td>";
            echo "</tr>";

            $group = $this->getConfigurationValue("group");
            echo "<tr>";
            echo "<input type=\"hidden\" name=\"group\" value=\"0\">";
            echo "<td style=\"padding-left:20px;\">";
            echo "<input type=\"checkbox\" name=\"group\" value=\"1\" " . ($group ? 'checked' : '') . "> " . __('Group') . "</td>";
            echo "</tr>";

            $man_model = $this->getConfigurationValue("man_model");
            echo "<tr>";
            echo "<input type=\"hidden\" name=\"man_model\" value=\"0\">";
            echo "<td style=\"padding-left:20px;\">";
            echo "<input type=\"checkbox\" name=\"man_model\" value=\"1\" " . ($man_model ? 'checked' : '') . "> " . __('Manufacturer') . " & " . __('Model') . "</td>";
            echo "</tr>";

            $status = $this->getConfigurationValue("status");
            echo "<tr>";
            echo "<input type=\"hidden\" name=\"status\" value=\"0\">";
            echo "<td style=\"padding-left:20px;\">";
            echo "<input type=\"checkbox\" name=\"status\" value=\"1\" " . ($status ? 'checked' : '') . "> " . __('Status') . "</td>";
            echo "</tr>";
        }
        echo "</table>";

        echo "<table class='tab_cadre_fixe' cellpadding='2'>";
        echo '<tr><th>' . __('Availability filters', 'reservation') . '</th></tr>';
        echo "<input type='hidden' name='reservation_filter_config' value='1'>";

        $this->showGenericFilterConfiguration();
        echo '</table>';

        echo "<input class=\"submit\" type=\"submit\" value='" . _sx('button', 'Save') . "'>";
        echo "</div>";
    }

    private function showGenericFilterConfiguration()
    {
        global $CFG_GLPI;

        $definitions = PluginReservationFilter::getGenericDefinitions();
        $definitions['new'] = [
            'name' => '', 'filter_type' => 'text', 'operator' => 'equals', 'default_value' => '',
            'default_mode' => 'fixed',
            'missing_policy' => 'include', 'unset_policy' => 'exclude', 'is_active' => 0,
            'position' => count($definitions), 'mappings' => [],
        ];
        $itemtypes = [];
        foreach ($CFG_GLPI['reservation_types'] as $itemtype) {
            $item = getItemForItemtype($itemtype);
            if ($item) {
                $itemtypes[$itemtype] = [$item, PluginReservationFilter::getSearchOptions($itemtype)];
            }
        }
        $types = [
            'text' => __('Text', 'reservation'),
            'number' => __('Number', 'reservation'),
            'boolean' => __('Yes/No', 'reservation'),
            'date' => __('Date', 'reservation'),
            'datetime' => __('Date and time', 'reservation'),
            'dropdown' => __('Dropdown', 'reservation'),
        ];
        $operators = [
            'equals' => __('Equals', 'reservation'),
            'contains' => __('Contains', 'reservation'),
            'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<=',
        ];
        $policies = ['include' => __('Include', 'reservation'), 'exclude' => __('Exclude', 'reservation')];

        foreach ($definitions as $id => $filter) {
            $prefix = 'generic_filters[' . $id . ']';
            echo '<tr class="tab_bg_2"><td>';
            echo '<fieldset><legend>' . htmlescape($id === 'new' ? __('Add filter', 'reservation') : $filter['name']) . '</legend>';
            echo '<label>' . __('Name') . ' <input type="text" name="' . $prefix . '[name]" value="' . htmlescape($filter['name']) . '"></label> ';
            echo '<label>' . __('Order', 'reservation') . ' <input type="number" min="0" name="' . $prefix . '[position]" value="' . (int) $filter['position'] . '"></label> ';
            echo '<input type="hidden" name="' . $prefix . '[is_active]" value="0">';
            echo '<label><input type="checkbox" name="' . $prefix . '[is_active]" value="1" ' . (!empty($filter['is_active']) ? 'checked' : '') . '> ' . __('Active') . '</label> ';
            if ($id !== 'new') {
                echo '<label><input type="checkbox" name="' . $prefix . '[delete]" value="1"> ' . __('Delete') . '</label>';
            }
            echo '<br>' . __('Type') . ' : ';
            Dropdown::showFromArray($prefix . '[filter_type]', $types, ['value' => $filter['filter_type']]);
            echo ' ' . __('Operator', 'reservation') . ' : ';
            Dropdown::showFromArray($prefix . '[operator]', $operators, ['value' => $filter['operator']]);
            echo ' ' . __('Default value', 'reservation') . ' : ';
            if ($filter['filter_type'] === 'dropdown' && !empty($filter['dropdown_type']) && is_subclass_of($filter['dropdown_type'], CommonDropdown::class)) {
                if ($filter['dropdown_type'] === Group::class) {
                    Dropdown::showFromArray($prefix . '[default_mode]', [
                        'none' => __('No default', 'reservation'),
                        'fixed' => __('Selected groups', 'reservation'),
                        'user_groups' => __('Current user groups', 'reservation'),
                    ], ['value' => $filter['default_mode'] ?? 'fixed']);
                }
                Dropdown::show($filter['dropdown_type'], [
                    'name' => $prefix . '[default_value][]',
                    'multiple' => true,
                    'values' => $filter['default_value'],
                    'entity' => $_SESSION['glpiactiveentities'],
                ]);
            } elseif ($filter['filter_type'] === 'boolean') {
                Dropdown::showFromArray($prefix . '[default_value]', [
                    '' => __('No default', 'reservation'),
                    '0' => __('No'),
                    '1' => __('Yes'),
                ], ['value' => $filter['default_value'] ?? '']);
            } else {
                $inputType = match ($filter['filter_type']) {
                    'number' => 'number',
                    'date' => 'date',
                    'datetime' => 'datetime-local',
                    default => 'text',
                };
                $defaultValue = is_string($filter['default_value'] ?? null) ? $filter['default_value'] : '';
                if ($inputType === 'datetime-local') {
                    $defaultValue = str_replace(' ', 'T', $defaultValue);
                }
                echo '<input type="' . $inputType . '"' . ($inputType === 'number' ? ' step="any"' : '') . ' name="' . $prefix . '[default_value]" value="' . htmlescape($defaultValue) . '">';
            }
            echo '<br>' . __('When the field is missing', 'reservation') . ' : ';
            Dropdown::showFromArray($prefix . '[missing_policy]', $policies, ['value' => $filter['missing_policy']]);
            echo ' ' . __('When the value is unset', 'reservation') . ' : ';
            Dropdown::showFromArray($prefix . '[unset_policy]', $policies, ['value' => $filter['unset_policy']]);
            echo '<details><summary>' . __('Item type mappings', 'reservation') . '</summary>';
            foreach ($itemtypes as $itemtype => [$item, $options]) {
                $current = $filter['mappings'][$itemtype] ?? null;
                $currentId = is_array($current) ? ($current['option_id'] ?? '') : '';
                $currentOption = $options[$currentId] ?? null;
                $isStale = is_array($current) && (!is_array($currentOption) || !PluginReservationFilter::matchesSavedOption($item, $currentOption, $current, $filter['filter_type']));
                $needsReview = !array_key_exists($itemtype, $filter['mappings']);
                echo '<input type="hidden" name="' . htmlescape($prefix . '[mappings][' . $itemtype . ']') . '" value="__unavailable__">';
                echo '<label>' . htmlescape($item->getTypeName(1)) . ' <select data-generic-mapping="1" data-suggested-label="' . htmlescape(__('Suggested', 'reservation')) . '" name="' . htmlescape($prefix . '[mappings][' . $itemtype . ']') . '">';
                echo '<option value="">' . __('Field not present', 'reservation') . '</option>';
                if ($isStale) {
                    echo '<option value="__unavailable__" selected disabled>' . __('Previously selected field is unavailable', 'reservation') . '</option>';
                } elseif ($needsReview) {
                    echo '<option value="__unavailable__" selected disabled>' . __('Select a field or mark it absent', 'reservation') . '</option>';
                }
                foreach ($options as $optionId => $option) {
                    if (!is_numeric($optionId) || !is_array($option) || !isset($option['name']) || !is_string($option['name'])) {
                        continue;
                    }
                    $type = PluginReservationFilter::directOptionType($item, $option);
                    $selected = !$isStale && (string) $optionId === (string) $currentId;
                    echo '<option value="' . (int) $optionId . '"' . ($selected ? ' selected' : '') . ($type === null ? ' disabled' : '');
                    if ($type === 'dropdown') {
                        echo ' data-domain="' . htmlescape($option['table']) . '" data-linkfield="' . htmlescape($option['linkfield']) . '" data-search-field="' . htmlescape($option['field']) . '"';
                    }
                    echo '>';
                    echo htmlescape($option['name'] . ($type === null ? ' (' . __('Unsupported', 'reservation') . ')' : ' (' . $types[$type] . ')')) . '</option>';
                }
                echo '</select></label><br>';
            }
            echo '</details></fieldset></td></tr>';
        }
    }

    private function showConfigCategoriesForm()
    {
        $menu = "<table class='tab_cadre_fixe'  cellpadding='2'>";
        $menu .= "<input type=\"hidden\" name=\"configCategoriesForm\">";
        $menu .= "<th>" . __('Categories customisation', "reservation") . "</th>";
        $menu .= '<tr>';

        $menu .= '<td>';
        $menu .= '<input class="noEnterSubmit" onkeydown="createCategoryEnter()" type="text" id="newCategoryTitle" size="15"  title="Please enter a type">';
        $menu .= '<button type="button" onclick="createCategory()">' . _sx('button', 'Add') . '</button>';
        $menu .= '<table class="listCustomCategories" id="categoriesContainer">';
        $menu .= '<tbody>';

        $categories_names = PluginReservationCategory::getCategoriesNames();
        foreach ($categories_names as $category_name) {
            $it = 0;
            if ($category_name === "zzpluginnotcategorized") {
                continue;
            }
            $menu .= '<tr style="min-width: 200px;" id="trConfigCategory_' . $category_name . '" class="listCustomCategories" >';
            $menu .= '<td>' . $category_name . '</td>';
            $menu .= '<td><button type="button" onclick="configCategory(\'' . $category_name . '\')" class="categoryConfig" >config</td>';
            $menu .= '<td><button type="button" onclick="deleteCategory(\'' . $category_name . '\')" class="categoryClose" >X</td>';
            $menu .= '<input type="hidden" name="category_' . $category_name . '" value="' . $category_name . '">';
            $menu .= '</tr>';
        }
        $menu .= '</tbody>';
        $menu .= '</table>';
        $menu .= '</td>';
        $menu .= "</tr>";
        $menu .= "</table>";

        return $menu;
    }
}
