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
use Gibbon\Forms\DatabaseFormFactory;
use Gibbon\Domain\Timetable\TimetableChangeItemGateway;
use Gibbon\Module\Staff\CoverageNotificationProcess;
use Gibbon\Services\Timetable\TimetableChangeOccupancy;
use Gibbon\Services\Timetable\TimetableChangeService;
use Gibbon\Data\Validator;

require_once '../../gibbon.php';

$gibbonTTChangeItemID = $_REQUEST['gibbonTTChangeItemID'] ?? '';
$item = $gibbonTTChangeItemID ? $container->get(TimetableChangeItemGateway::class)->getByID($gibbonTTChangeItemID) : [];
$canPublish = isActionAccessible($guid, $connection2, '/modules/Timetable/tt_change_assignProcess.php', 'Publish Timetable Changes');
$sameDepartment = !empty($item) && $container->get(TimetableChangeService::class)->sameDepartment((string) $session->get('gibbonPersonID'), (string) ($item['gibbonPersonIDOriginal'] ?? ''));
$canDepartment = isActionAccessible($guid, $connection2, '/modules/Timetable/tt_change_assignProcess.php', 'Publish Timetable Changes_myDepartment') && $sameDepartment;

if ((!$canPublish && !$canDepartment) || empty($item)) {
    $page->addError(__('You do not have access to this action.'));
} elseif (isset($_POST['action'])) {
    $_POST = $container->get(Validator::class)->sanitize($_POST);
    $action = $_POST['action'] ?? 'ReplaceTeacher';
    $person = in_array($action, ['Cancel', 'NotRequired'], true) ? null : ($_POST['gibbonPersonIDReplacement'] ?? null);
    $ok = $container->get(TimetableChangeService::class)->assign($gibbonTTChangeItemID, $person ?: null, (string) $session->get('gibbonPersonID'), $action, !empty($_POST['urgent']), $_POST['overrideReason'] ?? null);
    if ($ok) {
        $container->get(CoverageNotificationProcess::class)->notifyTimetableChange(
            [$item['gibbonPersonIDOriginal'] ?? null, $person],
            __('A lesson change has been published.'),
            (string) $session->get('gibbonPersonID'),
            !empty($_POST['urgent'])
        );
    }
    $page->addAlert($ok ? __('Your request was completed successfully.') : __('This substitute is not free. Enter a reason to publish anyway.'), $ok ? 'success' : 'warning');
} else {
    $page->breadcrumbs->add(__('Assign'));
    $form = Form::create('assign', $session->get('absoluteURL').'/modules/Timetable/tt_change_assignProcess.php');
    $form->setFactory(DatabaseFormFactory::create($pdo));
    $form->addHiddenValue('gibbonTTChangeItemID', $gibbonTTChangeItemID);
    $form->addHiddenValue('address', $session->get('address'));
    $row = $form->addRow();
    $row->addLabel('action', __('Action'));
    $row->addSelect('action')->fromArray([
        'ReplaceTeacher' => __('Cover'),
        'Study' => __('Study'),
        'Cancel' => __('Cancel'),
        'NotRequired' => __('Not Required'),
    ])->required();
    $times = $container->get(TimetableChangeOccupancy::class)->columnTimes($item['gibbonTTColumnRowID'] ?? null);
    $date = $item['sourceDate'] ?? $item['date'];
    $candidates = ($times['timeStart'] != '00:00:00') ? $container->get(TimetableChangeService::class)->candidates($date, $times['timeStart'], $times['timeEnd']) : [];
    $options = [];
    foreach ($candidates as $candidate) {
        $options[$candidate['gibbonPersonID']] = trim(($candidate['surname'] ?? '').', '.($candidate['preferredName'] ?? ''), ', ');
    }
    $row = $form->addRow();
    $row->addLabel('gibbonPersonIDReplacement', __('Substitute'));
    if ($options !== []) {
        $row->addSelect('gibbonPersonIDReplacement')->fromArray($options)->placeholder();
    } else {
        $row->addSelectStaff('gibbonPersonIDReplacement')->placeholder();
    }
    $row = $form->addRow();
    $row->addLabel('urgent', __('Urgent'));
    $row->addCheckbox('urgent')->setValue('Y');
    if ($canPublish) {
        $row = $form->addRow();
        $row->addLabel('overrideReason', __('Reason for publishing despite a clash'));
        $row->addTextField('overrideReason');
    }
    $row = $form->addRow();
    $row->addSubmit();
    echo $form->getOutput();
}
