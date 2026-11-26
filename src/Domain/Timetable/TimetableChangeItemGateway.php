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

namespace Gibbon\Domain\Timetable;

use Gibbon\Domain\QueryableGateway;
use Gibbon\Domain\Traits\TableAware;

/**
 * One occurrence of a lesson change.
 */
class TimetableChangeItemGateway extends QueryableGateway
{
    use TableAware;

    private static $tableName = 'gibbonTTChangeItem';
    private static $primaryKey = 'gibbonTTChangeItemID';

    private static $columns = 'gibbonTTChangeItem.*, gibbonTTColumnRow.timeStart, gibbonTTColumnRow.timeEnd, gibbonTTColumnRow.name AS period, gibbonSpace.name AS roomName, gibbonCourse.nameShort AS courseNameShort, gibbonCourseClass.nameShort AS classNameShort, gibbonCourse.name AS courseName';

    private static $joins = 'FROM gibbonTTChangeItem
        JOIN gibbonTTChange ON (gibbonTTChange.gibbonTTChangeID=gibbonTTChangeItem.gibbonTTChangeID)
        LEFT JOIN gibbonTTColumnRow ON (gibbonTTColumnRow.gibbonTTColumnRowID=gibbonTTChangeItem.gibbonTTColumnRowID)
        LEFT JOIN gibbonSpace ON (gibbonSpace.gibbonSpaceID=gibbonTTChangeItem.gibbonSpaceID)
        LEFT JOIN gibbonCourseClass ON (gibbonCourseClass.gibbonCourseClassID=gibbonTTChangeItem.gibbonCourseClassID)
        LEFT JOIN gibbonCourse ON (gibbonCourse.gibbonCourseID=gibbonCourseClass.gibbonCourseID)';

    public function selectForPersonBetween(string $gibbonPersonID, string $dateStart, string $dateEnd, bool $includePending)
    {
        $status = $includePending
            ? "gibbonTTChangeItem.status IN ('Published','Pending','Pending Confirmation')"
            : "gibbonTTChangeItem.status='Published'";

        $sql = 'SELECT '.self::$columns.' '.self::$joins."
            WHERE gibbonTTChangeItem.invalid='N'
            AND {$status}
            AND (
                (gibbonTTChangeItem.sourceDate BETWEEN :dateStart AND :dateEnd AND (gibbonTTChangeItem.gibbonPersonIDOriginal=:gibbonPersonID OR gibbonTTChangeItem.gibbonPersonIDReplacement=:gibbonPersonID OR gibbonTTChangeItem.gibbonPersonIDSupervisor=:gibbonPersonID))
                OR (gibbonTTChangeItem.date BETWEEN :dateStart AND :dateEnd AND (gibbonTTChangeItem.gibbonPersonIDReplacement=:gibbonPersonID OR gibbonTTChangeItem.gibbonPersonIDOriginal=:gibbonPersonID))
            )";

        return $this->db()->select($sql, [
            'gibbonPersonID' => $gibbonPersonID,
            'dateStart' => $dateStart,
            'dateEnd' => $dateEnd,
        ]);
    }

    public function selectForClassesBetween(array $classIDs, string $dateStart, string $dateEnd)
    {
        $classIDs = array_filter($classIDs);
        if ($classIDs === []) {
            return $this->db()->select('SELECT '.self::$columns.' '.self::$joins.' WHERE 1=0');
        }
        $in = implode(',', array_fill(0, count($classIDs), '?'));
        $sql = 'SELECT '.self::$columns.' '.self::$joins."
            WHERE gibbonTTChangeItem.invalid='N'
            AND gibbonTTChangeItem.status='Published'
            AND gibbonTTChangeItem.gibbonCourseClassID IN ({$in})
            AND (gibbonTTChangeItem.date BETWEEN ? AND ? OR gibbonTTChangeItem.sourceDate BETWEEN ? AND ?)";
        $params = array_merge(array_values($classIDs), [$dateStart, $dateEnd, $dateStart, $dateEnd]);

        return $this->db()->select($sql, $params);
    }

    public function selectByDate(string $date)
    {
        $sql = 'SELECT '.self::$columns.', gibbonTTChange.gibbonStaffAbsenceID, gibbonTTChange.urgent, original.preferredName AS preferredNameOriginal, original.surname AS surnameOriginal, replacement.preferredName AS preferredNameReplacement, replacement.surname AS surnameReplacement
            '.self::$joins.'
            LEFT JOIN gibbonPerson AS original ON (original.gibbonPersonID=gibbonTTChangeItem.gibbonPersonIDOriginal)
            LEFT JOIN gibbonPerson AS replacement ON (replacement.gibbonPersonID=gibbonTTChangeItem.gibbonPersonIDReplacement)
            WHERE gibbonTTChangeItem.invalid=\'N\'
            AND gibbonTTChangeItem.status NOT IN (\'Cancelled\',\'Declined\',\'Superseded\')
            AND (gibbonTTChangeItem.date=:date OR gibbonTTChangeItem.sourceDate=:date)
            ORDER BY gibbonTTColumnRow.timeStart, gibbonTTChangeItem.status';

        return $this->db()->select($sql, ['date' => $date]);
    }

    public function selectByAbsence(string $gibbonStaffAbsenceID)
    {
        $sql = 'SELECT gibbonTTChangeItem.* '.self::$joins.' WHERE gibbonTTChange.gibbonStaffAbsenceID=:gibbonStaffAbsenceID';

        return $this->db()->select($sql, ['gibbonStaffAbsenceID' => $gibbonStaffAbsenceID]);
    }

    public function getActiveBySlot(string $gibbonTTDayRowClassID, string $date): array
    {
        $sql = "SELECT * FROM gibbonTTChangeItem
            WHERE gibbonTTDayRowClassID=:gibbonTTDayRowClassID AND sourceDate=:date
            AND status IN ('Pending Confirmation','Pending','Published') AND invalid='N'";

        return $this->db()->selectOne($sql, [
            'gibbonTTDayRowClassID' => $gibbonTTDayRowClassID,
            'date' => $date,
        ]) ?: [];
    }

    public function hasActive(string $gibbonTTDayRowClassID, string $date): bool
    {
        return !empty($this->getActiveBySlot($gibbonTTDayRowClassID, $date));
    }

    public function selectClassLessons(string $gibbonSchoolYearID, string $gibbonPersonID, string $dateStart, string $dateEnd)
    {
        $sql = "SELECT gibbonTTDayRowClass.gibbonTTDayRowClassID, gibbonTTDayDate.date AS sourceDate, gibbonTTColumnRow.gibbonTTColumnRowID,
                gibbonTTColumnRow.timeStart, gibbonTTColumnRow.timeEnd, gibbonTTColumnRow.name AS period,
                gibbonCourseClass.gibbonCourseClassID, gibbonCourse.nameShort AS courseNameShort, gibbonCourseClass.nameShort AS classNameShort,
                gibbonTTDayRowClass.gibbonSpaceID, gibbonSpace.name AS roomName,
                (SELECT COUNT(*) FROM gibbonCourseClassPerson AS otherTeacher
                    WHERE otherTeacher.gibbonCourseClassID=gibbonCourseClass.gibbonCourseClassID
                    AND otherTeacher.role='Teacher' AND otherTeacher.reportable='Y'
                    AND otherTeacher.gibbonPersonID<>:gibbonPersonID
                    AND otherTeacher.gibbonPersonID NOT IN (
                        SELECT absence.gibbonPersonID FROM gibbonStaffAbsence AS absence
                        JOIN gibbonStaffAbsenceDate AS absenceDate ON (absenceDate.gibbonStaffAbsenceID=absence.gibbonStaffAbsenceID)
                        WHERE absenceDate.date=gibbonTTDayDate.date AND absence.status='Approved'
                    )
                    AND NOT EXISTS (
                        SELECT 1 FROM gibbonTTDayRowClassException AS exception
                        WHERE exception.gibbonTTDayRowClassID=gibbonTTDayRowClass.gibbonTTDayRowClassID
                        AND exception.gibbonPersonID=otherTeacher.gibbonPersonID
                    )
                ) AS otherTeachers
            FROM gibbonCourseClassPerson
            JOIN gibbonCourseClass ON (gibbonCourseClassPerson.gibbonCourseClassID=gibbonCourseClass.gibbonCourseClassID)
            JOIN gibbonCourse ON (gibbonCourse.gibbonCourseID=gibbonCourseClass.gibbonCourseID)
            JOIN gibbonTTDayRowClass ON (gibbonTTDayRowClass.gibbonCourseClassID=gibbonCourseClass.gibbonCourseClassID)
            JOIN gibbonTTColumnRow ON (gibbonTTColumnRow.gibbonTTColumnRowID=gibbonTTDayRowClass.gibbonTTColumnRowID)
            JOIN gibbonTTDay ON (gibbonTTDay.gibbonTTDayID=gibbonTTDayRowClass.gibbonTTDayID)
            JOIN gibbonTTDayDate ON (gibbonTTDayDate.gibbonTTDayID=gibbonTTDay.gibbonTTDayID)
            JOIN gibbonTT ON (gibbonTT.gibbonTTID=gibbonTTDay.gibbonTTID)
            LEFT JOIN gibbonSpace ON (gibbonSpace.gibbonSpaceID=gibbonTTDayRowClass.gibbonSpaceID)
            LEFT JOIN gibbonTTDayRowClassException ON (gibbonTTDayRowClassException.gibbonTTDayRowClassID=gibbonTTDayRowClass.gibbonTTDayRowClassID AND gibbonTTDayRowClassException.gibbonPersonID=gibbonCourseClassPerson.gibbonPersonID)
            WHERE gibbonCourseClassPerson.gibbonPersonID=:gibbonPersonID
            AND gibbonCourse.gibbonSchoolYearID=:gibbonSchoolYearID
            AND gibbonTT.active='Y'
            AND gibbonTTDayDate.date BETWEEN :dateStart AND :dateEnd
            AND gibbonCourseClassPerson.role NOT LIKE '%Left'
            AND gibbonTTDayRowClassException.gibbonTTDayRowClassExceptionID IS NULL
            ORDER BY gibbonTTDayDate.date, gibbonTTColumnRow.timeStart";

        return $this->db()->select($sql, [
            'gibbonSchoolYearID' => $gibbonSchoolYearID,
            'gibbonPersonID' => $gibbonPersonID,
            'dateStart' => $dateStart,
            'dateEnd' => $dateEnd,
        ]);
    }

    public function lock(string $gibbonTTChangeItemID): array
    {
        return $this->db()->selectOne(
            'SELECT * FROM gibbonTTChangeItem WHERE gibbonTTChangeItemID=:gibbonTTChangeItemID FOR UPDATE',
            ['gibbonTTChangeItemID' => $gibbonTTChangeItemID]
        ) ?: [];
    }

    public function markMissingSlots(): int
    {
        $sql = "UPDATE gibbonTTChangeItem
            LEFT JOIN gibbonTTDayRowClass ON (gibbonTTDayRowClass.gibbonTTDayRowClassID=gibbonTTChangeItem.gibbonTTDayRowClassID)
            SET gibbonTTChangeItem.invalid='Y', gibbonTTChangeItem.activeSlotDate=NULL
            WHERE gibbonTTChangeItem.gibbonTTDayRowClassID IS NOT NULL
            AND gibbonTTDayRowClass.gibbonTTDayRowClassID IS NULL
            AND gibbonTTChangeItem.invalid='N'";

        return $this->db()->update($sql);
    }

    public function countCoverBetween(string $gibbonPersonID, string $dateStart, string $dateEnd): int
    {
        return (int) $this->db()->selectOne(
            "SELECT COUNT(*) FROM gibbonTTChangeItem
            WHERE gibbonPersonIDReplacement=:gibbonPersonID
            AND action='ReplaceTeacher' AND status='Published' AND invalid='N'
            AND date BETWEEN :dateStart AND :dateEnd",
            ['gibbonPersonID' => $gibbonPersonID, 'dateStart' => $dateStart, 'dateEnd' => $dateEnd]
        );
    }

    public function sharesDepartment(string $personA, string $personB): bool
    {
        $count = $this->db()->selectOne(
            'SELECT COUNT(*) FROM gibbonDepartmentStaff AS a
            JOIN gibbonDepartmentStaff AS b ON (a.gibbonDepartmentID=b.gibbonDepartmentID)
            WHERE a.gibbonPersonID=:personA AND b.gibbonPersonID=:personB',
            ['personA' => $personA, 'personB' => $personB]
        );

        return (int) $count > 0;
    }
}
