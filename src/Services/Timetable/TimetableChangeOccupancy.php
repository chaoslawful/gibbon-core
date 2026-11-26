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

namespace Gibbon\Services\Timetable;

use Gibbon\Contracts\Database\Connection;

/**
 * Occupancies already published for one date: lessons, duty, activities and room bookings.
 * A published change replaces the master-timetable row for that slot.
 */
class TimetableChangeOccupancy
{
    public function __construct(protected Connection $db)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forDate(string $date): array
    {
        $students = [];
        $studentRows = $this->db->select(
            "SELECT gibbonCourseClassID, gibbonPersonID FROM gibbonCourseClassPerson WHERE role='Student'"
        )->fetchAll();
        foreach ($studentRows as $student) {
            $students[$student['gibbonCourseClassID']][] = $student['gibbonPersonID'];
        }

        $master = $this->db->select(
            "SELECT gibbonTTDayRowClass.gibbonTTDayRowClassID AS slotID, gibbonCourseClassPerson.gibbonPersonID AS personID,
                gibbonTTDayRowClass.gibbonSpaceID AS spaceID, gibbonCourseClass.gibbonCourseClassID AS classID,
                gibbonTTDayDate.date AS date, gibbonTTColumnRow.timeStart, gibbonTTColumnRow.timeEnd
            FROM gibbonTTDayDate
            JOIN gibbonTTDayRowClass ON (gibbonTTDayRowClass.gibbonTTDayID=gibbonTTDayDate.gibbonTTDayID)
            JOIN gibbonTTColumnRow ON (gibbonTTColumnRow.gibbonTTColumnRowID=gibbonTTDayRowClass.gibbonTTColumnRowID)
            JOIN gibbonCourseClass ON (gibbonCourseClass.gibbonCourseClassID=gibbonTTDayRowClass.gibbonCourseClassID)
            JOIN gibbonCourseClassPerson ON (gibbonCourseClassPerson.gibbonCourseClassID=gibbonCourseClass.gibbonCourseClassID)
            LEFT JOIN gibbonTTDayRowClassException ON (gibbonTTDayRowClassException.gibbonTTDayRowClassID=gibbonTTDayRowClass.gibbonTTDayRowClassID AND gibbonTTDayRowClassException.gibbonPersonID=gibbonCourseClassPerson.gibbonPersonID)
            WHERE gibbonTTDayDate.date=:date
            AND gibbonCourseClassPerson.role='Teacher'
            AND gibbonTTDayRowClassException.gibbonTTDayRowClassExceptionID IS NULL",
            ['date' => $date]
        )->fetchAll();

        $items = $this->db->select(
            "SELECT gibbonTTChangeItem.*, gibbonTTColumnRow.timeStart, gibbonTTColumnRow.timeEnd
            FROM gibbonTTChangeItem
            LEFT JOIN gibbonTTColumnRow ON (gibbonTTColumnRow.gibbonTTColumnRowID=gibbonTTChangeItem.gibbonTTColumnRowID)
            WHERE gibbonTTChangeItem.status='Published' AND gibbonTTChangeItem.invalid='N'
            AND (gibbonTTChangeItem.date=:date OR gibbonTTChangeItem.sourceDate=:date)",
            ['date' => $date]
        )->fetchAll();

        $changed = [];
        foreach ($items as $item) {
            if (!empty($item['gibbonTTDayRowClassID']) && ($item['sourceDate'] ?? '') === $date) {
                $changed[$item['gibbonTTDayRowClassID']] = true;
            }
        }

        $rows = [];
        foreach ($master as $row) {
            if (!empty($changed[$row['slotID']])) {
                continue;
            }
            $row['students'] = $students[$row['classID']] ?? [];
            $rows[] = $row;
        }

        foreach ($items as $item) {
            if (in_array($item['action'], ['Cancel', 'Study', 'NotRequired'], true) || ($item['date'] ?? '') !== $date) {
                continue;
            }
            $person = in_array($item['action'], ['ReplaceTeacher', 'Add'], true)
                ? ($item['gibbonPersonIDReplacement'] ?? '')
                : ($item['gibbonPersonIDReplacement'] ?: ($item['gibbonPersonIDOriginal'] ?? ''));
            $rows[] = [
                'personID' => $person,
                'spaceID' => $item['gibbonSpaceID'] ?? '',
                'classID' => $item['gibbonCourseClassID'] ?? '',
                'date' => $date,
                'timeStart' => $item['timeStart'] ?? '00:00:00',
                'timeEnd' => $item['timeEnd'] ?? '00:00:00',
                'students' => $students[$item['gibbonCourseClassID'] ?? ''] ?? [],
                'combineGroup' => $item['combineGroup'] ?? '',
            ];
        }

        $duty = $this->db->select(
            "SELECT gibbonStaffDutyPerson.gibbonPersonID AS personID, gibbonStaffDuty.timeStart, gibbonStaffDuty.timeEnd
            FROM gibbonStaffDutyPerson
            JOIN gibbonStaffDuty ON (gibbonStaffDuty.gibbonStaffDutyID=gibbonStaffDutyPerson.gibbonStaffDutyID)
            JOIN gibbonDaysOfWeek ON (gibbonDaysOfWeek.gibbonDaysOfWeekID=gibbonStaffDutyPerson.gibbonDaysOfWeekID)
            WHERE gibbonDaysOfWeek.gibbonDaysOfWeekID-1 = WEEKDAY(:date)",
            ['date' => $date]
        )->fetchAll();
        foreach ($duty as $row) {
            $rows[] = $row + ['spaceID' => '', 'classID' => '', 'date' => $date, 'students' => []];
        }

        $activity = $this->db->select(
            "SELECT gibbonActivityStaff.gibbonPersonID AS personID, gibbonActivitySlot.gibbonSpaceID AS spaceID, gibbonActivitySlot.timeStart, gibbonActivitySlot.timeEnd
            FROM gibbonActivityStaff
            JOIN gibbonActivitySlot ON (gibbonActivitySlot.gibbonActivityID=gibbonActivityStaff.gibbonActivityID)
            JOIN gibbonDaysOfWeek ON (gibbonDaysOfWeek.gibbonDaysOfWeekID=gibbonActivitySlot.gibbonDaysOfWeekID)
            WHERE gibbonDaysOfWeek.gibbonDaysOfWeekID-1 = WEEKDAY(:date)",
            ['date' => $date]
        )->fetchAll();
        foreach ($activity as $row) {
            $rows[] = $row + ['classID' => '', 'date' => $date, 'students' => []];
        }

        $bookings = $this->db->select(
            "SELECT gibbonPersonID AS personID, foreignKeyID AS spaceID, timeStart, timeEnd
            FROM gibbonTTSpaceBooking
            WHERE date=:date AND foreignKey='gibbonSpaceID'",
            ['date' => $date]
        )->fetchAll();
        foreach ($bookings as $row) {
            $rows[] = $row + ['classID' => '', 'date' => $date, 'students' => []];
        }

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    public function studentsOf(?string $gibbonCourseClassID): array
    {
        if (empty($gibbonCourseClassID)) {
            return [];
        }
        $rows = $this->db->select(
            "SELECT gibbonPersonID FROM gibbonCourseClassPerson WHERE gibbonCourseClassID=:gibbonCourseClassID AND role='Student'",
            ['gibbonCourseClassID' => $gibbonCourseClassID]
        )->fetchAll();

        return array_column($rows, 'gibbonPersonID');
    }

    /**
     * @return array{timeStart: string, timeEnd: string}
     */
    public function columnTimes(?string $gibbonTTColumnRowID): array
    {
        if (empty($gibbonTTColumnRowID)) {
            return ['timeStart' => '00:00:00', 'timeEnd' => '00:00:00'];
        }
        $row = $this->db->selectOne(
            'SELECT timeStart, timeEnd FROM gibbonTTColumnRow WHERE gibbonTTColumnRowID=:gibbonTTColumnRowID',
            ['gibbonTTColumnRowID' => $gibbonTTColumnRowID]
        );

        return $row ?: ['timeStart' => '00:00:00', 'timeEnd' => '00:00:00'];
    }

    /**
     * @return array<string, mixed>
     */
    public function slot(string $gibbonTTDayRowClassID): array
    {
        return $this->db->selectOne(
            "SELECT gibbonTTDayRowClass.gibbonTTDayRowClassID, gibbonTTDayRowClass.gibbonTTColumnRowID, gibbonTTDayRowClass.gibbonSpaceID,
                gibbonTTDayRowClass.gibbonCourseClassID, gibbonTTColumnRow.timeStart, gibbonTTColumnRow.timeEnd
            FROM gibbonTTDayRowClass
            JOIN gibbonTTColumnRow ON (gibbonTTColumnRow.gibbonTTColumnRowID=gibbonTTDayRowClass.gibbonTTColumnRowID)
            WHERE gibbonTTDayRowClass.gibbonTTDayRowClassID=:gibbonTTDayRowClassID",
            ['gibbonTTDayRowClassID' => $gibbonTTDayRowClassID]
        ) ?: [];
    }
}
