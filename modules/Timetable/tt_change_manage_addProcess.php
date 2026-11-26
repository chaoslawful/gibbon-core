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

use Gibbon\Data\Validator;
use Gibbon\Domain\Timetable\TimetableChangeGateway;
use Gibbon\Domain\Timetable\TimetableChangeItemGateway;
use Gibbon\Module\Staff\CoverageNotificationProcess;
use Gibbon\Services\Timetable\TimetableChangeConflict;
use Gibbon\Services\Timetable\TimetableChangeOccupancy;
use Gibbon\Services\Timetable\TimetableChangeRules;

require_once '../../gibbon.php';

$_POST = $container->get(Validator::class)->sanitize($_POST);
$URL = $session->get('absoluteURL').'/index.php?q=/modules/Timetable/tt_change_manage_add.php';

if (isActionAccessible($guid, $connection2, '/modules/Timetable/tt_change_manage_add.php') == false) {
    header('Location: '.$URL.'&return=error0');
    exit;
}

$date = $_POST['date'] ?? '';
$slotID = $_POST['gibbonTTDayRowClassID'] ?? '';
$type = $_POST['type'] ?? 'Cover';
if ($date == '' || $slotID == '') {
    header('Location: '.$URL.'&return=error1');
    exit;
}

$action = [
    'Cover' => 'ReplaceTeacher',
    'Swap' => 'Move',
    'Cancel' => 'Cancel',
    'Add' => 'Add',
    'Room' => 'RoomOnly',
][$type] ?? 'ReplaceTeacher';

$canPublish = isActionAccessible($guid, $connection2, '/modules/Timetable/tt_change_assignProcess.php', 'Publish Timetable Changes');
$status = $canPublish && $type != 'Swap' ? 'Published' : ($type == 'Swap' ? 'Pending Confirmation' : 'Pending');
$occupancy = $container->get(TimetableChangeOccupancy::class);
$slot = $action == 'Add' ? [] : $occupancy->slot((string) $slotID);
$paired = ($type == 'Swap' && !empty($_POST['pairedSlot'])) ? $occupancy->slot((string) $_POST['pairedSlot']) : [];
if ($action != 'Add' && empty($slot)) {
    header('Location: '.$URL.'&return=error1');
    exit;
}

$classID = $_POST['gibbonCourseClassID'] ?: ($slot['gibbonCourseClassID'] ?? null);
$spaceID = $slot['gibbonSpaceID'] ?? null;
$columnID = $type == 'Swap' && !empty($paired) ? $paired['gibbonTTColumnRowID'] : ($slot['gibbonTTColumnRowID'] ?? null);
$times = $type == 'Swap' && !empty($paired) ? $paired : ($slot ?: ['timeStart' => '00:00:00', 'timeEnd' => '00:00:00']);
$person = in_array($action, ['Move', 'RoomOnly'], true) ? ($_POST['gibbonPersonIDOriginal'] ?: null) : ($_POST['gibbonPersonIDReplacement'] ?: null);
$students = $occupancy->studentsOf($classID);

$order = [[
    'action' => $action,
    'personID' => (string) $person,
    'spaceID' => (string) $spaceID,
    'classID' => (string) $classID,
    'date' => $date,
    'timeStart' => $times['timeStart'],
    'timeEnd' => $times['timeEnd'],
    'students' => $students,
    'releases' => $action == 'Add' ? [] : [[
        'classID' => (string) ($slot['gibbonCourseClassID'] ?? $classID),
        'spaceID' => (string) ($slot['gibbonSpaceID'] ?? ''),
        'date' => $date,
        'timeStart' => $slot['timeStart'] ?? $times['timeStart'],
        'timeEnd' => $slot['timeEnd'] ?? $times['timeEnd'],
    ]],
]];
if (!empty($paired)) {
    $order[] = [
        'action' => 'Move',
        'personID' => (string) ($_POST['gibbonPersonIDReplacement'] ?: ''),
        'spaceID' => (string) ($slot['gibbonSpaceID'] ?? ''),
        'classID' => (string) ($paired['gibbonCourseClassID'] ?? ''),
        'date' => $date,
        'timeStart' => $slot['timeStart'],
        'timeEnd' => $slot['timeEnd'],
        'students' => $occupancy->studentsOf($paired['gibbonCourseClassID'] ?? null),
        'releases' => [[
            'classID' => (string) ($paired['gibbonCourseClassID'] ?? ''),
            'spaceID' => (string) ($paired['gibbonSpaceID'] ?? ''),
            'date' => $date,
            'timeStart' => $paired['timeStart'],
            'timeEnd' => $paired['timeEnd'],
        ]],
    ];
}

$overrideReason = trim((string) ($_POST['overrideReason'] ?? ''));
$conflicts = (new TimetableChangeConflict())->check($occupancy->forDate($date), $order);
if ($conflicts !== [] && (!$canPublish || $overrideReason === '')) {
    header('Location: '.$URL.'&return=warning1');
    exit;
}

$changes = $container->get(TimetableChangeGateway::class);
$items = $container->get(TimetableChangeItemGateway::class);
$changeID = $changes->insert([
    'gibbonSchoolYearID' => $session->get('gibbonSchoolYearID'),
    'type' => $type,
    'status' => $status == 'Published' ? 'Published' : 'Pending',
    'reason' => $_POST['reason'] ?? '',
    'dateStart' => $date,
    'dateEnd' => $date,
    'gibbonPersonIDRequester' => $session->get('gibbonPersonID'),
    'gibbonPersonIDPublisher' => $status == 'Published' ? $session->get('gibbonPersonID') : null,
    'timestampPublished' => $status == 'Published' ? date('Y-m-d H:i:s') : null,
    'notifyStudents' => ($_POST['notifyStudents'] ?? 'N') == 'Y' ? 'Y' : 'N',
    'notifyParents' => ($_POST['notifyParents'] ?? 'N') == 'Y' ? 'Y' : 'N',
    'canEditPlanner' => ($_POST['canEditPlanner'] ?? 'N') == 'Y' ? 'Y' : 'N',
]);
$changeID = str_pad((string) $changeID, 14, '0', STR_PAD_LEFT);

$first = $items->insert([
    'gibbonTTChangeID' => $changeID,
    'action' => $action,
    'gibbonTTDayRowClassID' => $action == 'Add' ? null : $slotID,
    'sourceDate' => $action == 'Add' ? null : $date,
    'date' => $date,
    'gibbonTTColumnRowID' => $columnID,
    'gibbonSpaceID' => $spaceID,
    'gibbonCourseClassID' => $classID,
    'gibbonPersonIDOriginal' => $_POST['gibbonPersonIDOriginal'] ?: null,
    'gibbonPersonIDReplacement' => $action == 'Move' ? null : ($_POST['gibbonPersonIDReplacement'] ?: null),
    'status' => $status,
    'requestType' => 'Assigned',
    'activeSlotDate' => TimetableChangeRules::activeKey($action == 'Add' ? null : (string) $slotID, $action == 'Add' ? null : $date, $status),
    'gibbonPersonIDOverride' => $conflicts === [] ? null : $session->get('gibbonPersonID'),
    'overrideReason' => $conflicts === [] ? null : $overrideReason,
]);

if (!empty($paired)) {
    $second = $items->insert([
        'gibbonTTChangeID' => $changeID,
        'action' => 'Move',
        'gibbonTTDayRowClassID' => $_POST['pairedSlot'],
        'sourceDate' => $date,
        'date' => $date,
        'gibbonTTColumnRowID' => $slot['gibbonTTColumnRowID'] ?? null,
        'gibbonSpaceID' => $slot['gibbonSpaceID'] ?? null,
        'gibbonCourseClassID' => $paired['gibbonCourseClassID'] ?? null,
        'gibbonPersonIDOriginal' => $_POST['gibbonPersonIDReplacement'] ?: null,
        'gibbonPersonIDReplacement' => null,
        'status' => 'Pending Confirmation',
        'pairedItemID' => str_pad((string) $first, 14, '0', STR_PAD_LEFT),
        'activeSlotDate' => TimetableChangeRules::activeKey((string) $_POST['pairedSlot'], $date, 'Pending Confirmation'),
    ]);
    $items->update(str_pad((string) $first, 14, '0', STR_PAD_LEFT), [
        'pairedItemID' => str_pad((string) $second, 14, '0', STR_PAD_LEFT),
    ]);
}

if ($status == 'Published') {
    $recipients = array_filter([$_POST['gibbonPersonIDOriginal'] ?? null, $_POST['gibbonPersonIDReplacement'] ?? null]);
    if (($_POST['notifyStudents'] ?? '') == 'Y' || ($_POST['notifyParents'] ?? '') == 'Y') {
        $people = $connection2->prepare("SELECT student.gibbonPersonID AS studentID, adult.gibbonPersonID AS parentID
            FROM gibbonCourseClassPerson AS student
            LEFT JOIN gibbonFamilyChild AS child ON (child.gibbonPersonID=student.gibbonPersonID)
            LEFT JOIN gibbonFamilyAdult AS adult ON (adult.gibbonFamilyID=child.gibbonFamilyID AND adult.childDataAccess='Y')
            WHERE student.gibbonCourseClassID=:gibbonCourseClassID AND student.role='Student'");
        $people->execute(['gibbonCourseClassID' => $classID]);
        foreach ($people->fetchAll() as $personRow) {
            if (($_POST['notifyStudents'] ?? '') == 'Y') {
                $recipients[] = $personRow['studentID'];
            }
            if (($_POST['notifyParents'] ?? '') == 'Y') {
                $recipients[] = $personRow['parentID'];
            }
        }
    }
    $container->get(CoverageNotificationProcess::class)->notifyTimetableChange(
        $recipients,
        __('A lesson change has been published.'),
        (string) $session->get('gibbonPersonID'),
        false
    );
}

header('Location: '.$session->get('absoluteURL').'/index.php?q=/modules/Timetable/tt_change_manage.php&date='.$date.'&return=success0');
