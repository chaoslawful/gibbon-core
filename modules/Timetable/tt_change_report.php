<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program. If not, see <http://www.gnu.org/licenses/>.
*/

use Gibbon\Forms\Form;
use Gibbon\Services\Timetable\EffectivePeriodService;

if (isActionAccessible($guid, $connection2, '/modules/Timetable/tt_change_report.php') == false) {
    $page->addError(__('You do not have access to this action.'));
} else {
    $page->breadcrumbs
        ->add(__('Lesson Changes'), 'tt_change_manage.php')
        ->add(__('Monthly Teaching Load'));

    $month = $_GET['month'] ?? date('Y-m');
    $form = Form::create('month', $session->get('absoluteURL').'/index.php', 'get');
    $form->addHiddenValue('q', '/modules/Timetable/tt_change_report.php');
    $row = $form->addRow();
    $row->addLabel('month', __('Month'));
    $row->addTextField('month')->setValue($month)->required();
    $row = $form->addRow();
    $row->addSearchSubmit($session);
    echo $form->getOutput();

    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        echo '<div class="error">'.__('Your request failed because your inputs do not meet the minimum standards required.').'</div>';
        return;
    }

    $rows = $container->get(EffectivePeriodService::class)->monthlySummary((string) $session->get('gibbonSchoolYearID'), $month);
    echo '<table class="w-full">';
    echo '<tr><th>'.__('Teacher').'</th><th>'.__('Master Timetable').'</th><th>'.__('Actual').'</th><th>'.__('Cover').' ('.__('Staff').')</th><th>'.__('Cover').' ('.__('External').')</th><th>'.__('Released').'</th><th>'.__('Supervision').'</th><th>'.__('Pending').'</th></tr>';
    foreach ($rows as $row) {
        echo '<tr><td>'.htmlPrep($row['name']).'</td><td>'.$row['master'].'</td><td>'.$row['actual'].'</td><td>'.$row['coverInternal'].'</td><td>'.$row['coverExternal'].'</td><td>'.$row['released'].'</td><td>'.$row['supervision'].'</td><td>'.$row['pending'].'</td></tr>';
    }
    echo '</table>';
}
