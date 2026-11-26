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

if (isActionAccessible($guid, $connection2, '/modules/Timetable/tt_change_manage_add.php') == false) {
    $page->addError(__('You do not have access to this action.'));
} else {
    $page->breadcrumbs
        ->add(__('Lesson Changes'), 'tt_change_manage.php')
        ->add(__('Add'));

    $form = Form::create('change', $session->get('absoluteURL').'/modules/Timetable/tt_change_manage_addProcess.php');
    $form->setFactory(DatabaseFormFactory::create($pdo));
    $form->addHiddenValue('address', $session->get('address'));
    $row = $form->addRow();
    $row->addLabel('type', __('Type'));
    $row->addSelect('type')->fromArray([
        'Cover' => __('Cover'),
        'Swap' => __('Swap'),
        'Cancel' => __('Cancel'),
        'Add' => __('Add'),
        'Room' => __('Room Change'),
    ])->required();
    $row = $form->addRow();
    $row->addLabel('date', __('Date'));
    $row->addDate('date')->required();
    $row = $form->addRow();
    $row->addLabel('gibbonTTDayRowClassID', __('Class Slot'));
    $row->addNumber('gibbonTTDayRowClassID')->required();
    $row = $form->addRow();
    $row->addLabel('gibbonCourseClassID', __('Class'));
    $row->addNumber('gibbonCourseClassID');
    $row = $form->addRow();
    $row->addLabel('gibbonPersonIDOriginal', __('Teacher'));
    $row->addSelectStaff('gibbonPersonIDOriginal')->placeholder();
    $row = $form->addRow();
    $row->addLabel('gibbonPersonIDReplacement', __('Substitute'));
    $row->addSelectStaff('gibbonPersonIDReplacement')->placeholder();
    $row = $form->addRow();
    $row->addLabel('pairedSlot', __('Swap With Slot'));
    $row->addNumber('pairedSlot');
    $row = $form->addRow();
    $row->addLabel('reason', __('Reason'));
    $row->addTextField('reason');
    $row = $form->addRow();
    $row->addLabel('overrideReason', __('Reason for publishing despite a clash'));
    $row->addTextField('overrideReason');
    $row = $form->addRow();
    $row->addLabel('notifyStudents', __('Notify Students'));
    $row->addYesNo('notifyStudents')->selected('N');
    $row = $form->addRow();
    $row->addLabel('notifyParents', __('Notify Parents'));
    $row->addYesNo('notifyParents')->selected('N');
    $row = $form->addRow();
    $row->addLabel('canEditPlanner', __('Cover teacher can edit the lesson plan'));
    $row->addYesNo('canEditPlanner')->selected('N');
    $row = $form->addRow();
    $row->addFooter();
    $row->addSubmit();
    echo $form->getOutput();
}
