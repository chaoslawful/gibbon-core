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
use Gibbon\Domain\Planner\PlannerEntryGateway;
use Gibbon\Domain\Timetable\TimetableChangeItemGateway;
use Gibbon\Domain\Timetable\TimetableDayDateGateway;

/**
 * The only place that turns master-timetable rows plus change items
 * into the lessons a person actually has on a date.
 */
class EffectivePeriodService
{
    public function __construct(
        protected Connection $db,
        protected TimetableDayDateGateway $dayDates,
        protected TimetableChangeItemGateway $items,
        protected PlannerEntryGateway $planner,
        protected EffectivePeriodMerger $merger
    ) {
    }

    public function forPerson(string $gibbonPersonID, string $dateStart, string $dateEnd, ?string $audience = null, bool $showPending = false): array
    {
        $base = $this->dayDates->selectTimetabledPeriodsByPersonAndDateRange($gibbonPersonID, $dateStart, $dateEnd)->fetchAll();
        $audience = $audience ?? $this->audienceFor($gibbonPersonID);
        $changeItems = $this->items->selectForPersonBetween($gibbonPersonID, $dateStart, $dateEnd, $showPending)->fetchAll();
        if ($audience == 'student') {
            $classIDs = array_column($base, 'gibbonCourseClassID');
            $changeItems = array_merge($changeItems, $this->items->selectForClassesBetween($classIDs, $dateStart, $dateEnd)->fetchAll());
        }
        $changeItems = $this->markReplacementAdds($changeItems);

        $rows = $this->merger->merge($base, $changeItems, $gibbonPersonID, $audience, $showPending);
        $closed = $this->closedDates($dateStart, $dateEnd);

        return array_values(array_filter($rows, function ($row) use ($dateStart, $dateEnd, $closed) {
            $date = $row['date'] ?? '';

            return $date >= $dateStart && $date <= $dateEnd && !isset($closed[$date]);
        }));
    }

    public function classesOnDate(string $gibbonPersonID, string $date): array
    {
        $rows = $this->forPerson($gibbonPersonID, $date, $date, 'teacher', false);
        $classes = [];
        foreach ($rows as $row) {
            if (empty($row['gibbonCourseClassID'])) {
                continue;
            }
            if (!empty($row['countsAsTeaching']) || !empty($row['countsAsSupervision'])) {
                $classes[$row['gibbonCourseClassID']] = trim(($row['courseNameShort'] ?? '').'.'.($row['classNameShort'] ?? ''), '.');
            }
        }

        return $classes;
    }

    public function changeItemForAttendance(string $gibbonPersonID, string $gibbonCourseClassID, string $date, ?string $gibbonTTDayRowClassID): ?string
    {
        $rows = $this->forPerson($gibbonPersonID, $date, $date, 'teacher', false);
        foreach ($rows as $row) {
            if (($row['gibbonCourseClassID'] ?? '') != $gibbonCourseClassID) {
                continue;
            }
            if ($gibbonTTDayRowClassID && ($row['gibbonTTDayRowClassID'] ?? '') != $gibbonTTDayRowClassID) {
                continue;
            }
            if (!empty($row['gibbonTTChangeItemID']) && (!empty($row['countsAsTeaching']) || !empty($row['countsAsSupervision']))) {
                return (string) $row['gibbonTTChangeItemID'];
            }
        }

        return null;
    }

    public function canViewPlannerEntry(string $gibbonPersonID, array $entry, bool $edit = false): bool
    {
        $rows = $this->forPerson($gibbonPersonID, $entry['date'], $entry['date'], 'teacher', false);
        foreach ($rows as $row) {
            if (($row['gibbonCourseClassID'] ?? '') != ($entry['gibbonCourseClassID'] ?? '')) {
                continue;
            }
            if (($row['timeStart'] ?? '') != ($entry['timeStart'] ?? '') || ($row['timeEnd'] ?? '') != ($entry['timeEnd'] ?? '')) {
                continue;
            }
            if ($edit) {
                $item = !empty($row['gibbonTTChangeItemID']) ? $this->items->getByID($row['gibbonTTChangeItemID']) : [];
                $header = !empty($item) ? $this->db->selectOne('SELECT canEditPlanner FROM gibbonTTChange WHERE gibbonTTChangeID=:id', ['id' => $item['gibbonTTChangeID']]) : null;

                return ($header ?? 'N') == 'Y';
            }

            return !empty($row['countsAsTeaching']) || ($row['changeStatus'] ?? '') == 'covering';
        }

        return false;
    }

    public function canAddBehaviour(string $gibbonPersonID, string $gibbonCourseClassID, string $date): bool
    {
        return isset($this->classesOnDate($gibbonPersonID, $date)[$gibbonCourseClassID]);
    }

    /**
     * @return array<int, array<string, int|string>>
     */
    public function monthlySummary(string $gibbonSchoolYearID, string $month): array
    {
        $start = $month.'-01';
        $end = date('Y-m-t', strtotime($start));
        $people = $this->db->select(
            "SELECT gibbonPerson.gibbonPersonID, gibbonPerson.preferredName, gibbonPerson.surname, gibbonSubstitute.type AS substituteType
            FROM gibbonStaff
            JOIN gibbonPerson ON (gibbonPerson.gibbonPersonID=gibbonStaff.gibbonPersonID)
            LEFT JOIN gibbonSubstitute ON (gibbonSubstitute.gibbonPersonID=gibbonPerson.gibbonPersonID AND gibbonSubstitute.active='Y')
            WHERE gibbonPerson.status='Full'
            ORDER BY gibbonPerson.surname, gibbonPerson.preferredName"
        )->fetchAll();

        $summary = [];
        $closed = $this->closedDates($start, $end);
        foreach ($people as $person) {
            $base = $this->dayDates->selectTimetabledPeriodsByPersonAndDateRange($person['gibbonPersonID'], $start, $end)->fetchAll();
            $masterSeen = [];
            $master = 0;
            foreach ($base as $row) {
                $date = $row['date'] ?? '';
                if (isset($closed[$date])) {
                    continue;
                }
                $slot = $date.'|'.($row['timeStart'] ?? '').'|'.($row['timeEnd'] ?? '');
                if (isset($masterSeen[$slot])) {
                    continue;
                }
                $masterSeen[$slot] = true;
                $master++;
            }
            $rows = $this->forPerson($person['gibbonPersonID'], $start, $end, 'teacher', true);
            $actual = $coverInternal = $coverExternal = $released = $supervision = $pending = 0;
            $seen = [];
            foreach ($rows as $row) {
                $slot = ($row['date'] ?? '').'|'.($row['timeStart'] ?? '').'|'.($row['timeEnd'] ?? '');
                if (!empty($row['countsAsTeaching'])) {
                    if (isset($seen[$slot])) {
                        continue;
                    }
                    $seen[$slot] = true;
                    $actual++;
                    if (($row['changeStatus'] ?? '') == 'covering') {
                        if (!empty($person['substituteType'])) {
                            $coverExternal++;
                        } else {
                            $coverInternal++;
                        }
                    }
                } elseif (($row['changeStatus'] ?? '') == 'supervision') {
                    $supervision++;
                } elseif (in_array($row['changeStatus'] ?? '', ['released', 'cancelled', 'notRequired'], true)) {
                    $released++;
                } elseif (($row['changeStatus'] ?? '') == 'pending') {
                    $pending++;
                }
            }
            if ($master == 0 && $actual == 0 && $coverInternal == 0 && $coverExternal == 0 && $released == 0 && $supervision == 0 && $pending == 0) {
                continue;
            }
            $summary[] = [
                'gibbonPersonID' => $person['gibbonPersonID'],
                'name' => $person['surname'].', '.$person['preferredName'],
                'master' => $master,
                'actual' => $actual,
                'coverInternal' => $coverInternal,
                'coverExternal' => $coverExternal,
                'released' => $released,
                'supervision' => $supervision,
                'pending' => $pending,
            ];
        }

        return $summary;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function markReplacementAdds(array $items): array
    {
        $adds = [];
        foreach ($items as $item) {
            if (($item['action'] ?? '') == 'Add' && ($item['status'] ?? '') == 'Published') {
                $adds[($item['gibbonCourseClassID'] ?? '').'|'.($item['date'] ?? '').'|'.($item['gibbonTTColumnRowID'] ?? '')] = true;
            }
        }
        foreach ($items as &$item) {
            if (($item['action'] ?? '') != 'Cancel') {
                continue;
            }
            $key = ($item['gibbonCourseClassID'] ?? '').'|'.($item['sourceDate'] ?? '').'|'.($item['gibbonTTColumnRowID'] ?? '');
            $item['replacedByAdd'] = !empty($adds[$key]);
        }

        return $items;
    }

    /**
     * @return array<string, true>
     */
    private function closedDates(string $dateStart, string $dateEnd): array
    {
        $rows = $this->db->select(
            "SELECT date FROM gibbonSchoolYearSpecialDay WHERE cancelClasses='Y' AND date BETWEEN :dateStart AND :dateEnd",
            ['dateStart' => $dateStart, 'dateEnd' => $dateEnd]
        )->fetchAll();
        $closed = [];
        foreach ($rows as $row) {
            $closed[$row['date']] = true;
        }

        return $closed;
    }

    private function audienceFor(string $gibbonPersonID): string
    {
        $category = $this->db->selectOne(
            'SELECT gibbonRole.category FROM gibbonPerson JOIN gibbonRole ON (gibbonPerson.gibbonRoleIDPrimary=gibbonRole.gibbonRoleID) WHERE gibbonPerson.gibbonPersonID=:gibbonPersonID',
            ['gibbonPersonID' => $gibbonPersonID]
        );

        return $category == 'Student' ? 'student' : 'teacher';
    }
}
