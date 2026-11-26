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
use Gibbon\Http\Url;
use Gibbon\Services\Format;
use Gibbon\Domain\Timetable\TimetableChangeItemGateway;

if (isActionAccessible($guid, $connection2, '/modules/Timetable/tt_change_manage.php') == false) {
    $page->addError(__('You do not have access to this action.'));
} else {
    $page->breadcrumbs->add(__('Lesson Changes'));
    $date = $_GET['date'] ?? date('Y-m-d');
    $gateway = $container->get(TimetableChangeItemGateway::class);
    $gateway->markMissingSlots();

    $form = Form::create('filter', $session->get('absoluteURL').'/index.php', 'get');
    $form->addHiddenValue('q', '/modules/Timetable/tt_change_manage.php');
    $row = $form->addRow();
    $row->addLabel('date', __('Date'));
    $row->addDate('date')->setValue(Format::date($date))->required();
    $row = $form->addRow();
    $row->addSearchSubmit($session);
    echo $form->getOutput();

    $rows = $gateway->selectByDate($date)->fetchAll();
    echo '<p>'.Format::link(Url::fromModuleRoute('Timetable', 'tt_change_manage_add'), __('Add')).' ';
    echo Format::link(Url::fromModuleRoute('Timetable', 'tt_change_report'), __('Report')).'</p>';
    if (empty($rows)) {
        echo '<div class="message">'.__('There are no records to display.').'</div>';
    } else {
        echo '<table class="w-full">';
        echo '<tr><th>'.__('Period').'</th><th>'.__('Class').'</th><th>'.__('Action').'</th><th>'.__('Status').'</th><th>'.__('Substitute').'</th><th></th></tr>';
        foreach ($rows as $item) {
            if ($item['invalid'] == 'Y') {
                continue;
            }
            $accept = Url::fromModuleRoute('Timetable', 'tt_change_acceptProcess.php')->withQueryParams(['gibbonTTChangeItemID' => $item['gibbonTTChangeItemID']]);
            echo '<tr><td>'.htmlPrep($item['period']).'</td><td>'.htmlPrep(($item['courseNameShort'] ?? '').'.'.($item['classNameShort'] ?? '')).'</td><td>'.htmlPrep($item['action']).'</td><td>'.htmlPrep($item['status']).'</td><td>'.htmlPrep(trim(($item['preferredNameReplacement'] ?? '').' '.($item['surnameReplacement'] ?? ''))).'</td><td>';
            if ($item['status'] == 'Pending' && $item['requestType'] == 'Broadcast') {
                echo Format::link($accept, __('Accept'));
            }
            echo '</td></tr>';
        }
        echo '</table>';
    }
}
