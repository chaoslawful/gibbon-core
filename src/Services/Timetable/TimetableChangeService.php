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
use Gibbon\Domain\Staff\SubstituteGateway;
use Gibbon\Domain\Timetable\TimetableChangeGateway;
use Gibbon\Domain\Timetable\TimetableChangeItemGateway;

/**
 * Writes lesson-change orders. Class periods no longer create gibbonStaffCoverage rows.
 */
class TimetableChangeService
{
    public function __construct(
        protected Connection $db,
        protected TimetableChangeGateway $changes,
        protected TimetableChangeItemGateway $items,
        protected TimetableChangeOccupancy $occupancy,
        protected TimetableChangeConflict $conflict,
        protected SubstituteGateway $substitutes
    ) {
    }

    /**
     * Create or update one change item for every class lesson in an absence.
     * $choices is keyed by "date:gibbonTTDayRowClass:slotID" => person ID, or "broadcast".
     *
     * @param array<string, string|null> $choices
     * @param array<string, string> $notes
     * @return array<int, string> item IDs
     */
    public function recordClassPeriods(array $absence, array $choices, array $notes, string $requesterID, string $requestType = 'Assigned'): array
    {
        $dates = $this->db->select(
            'SELECT MIN(date) AS dateStart, MAX(date) AS dateEnd FROM gibbonStaffAbsenceDate WHERE gibbonStaffAbsenceID=:gibbonStaffAbsenceID',
            ['gibbonStaffAbsenceID' => $absence['gibbonStaffAbsenceID']]
        )->fetch();
        if (empty($dates['dateStart'])) {
            return [];
        }

        $header = $this->changes->selectByAbsence($absence['gibbonStaffAbsenceID'])->fetch();
        if (empty($header)) {
            $headerID = $this->changes->insert([
                'gibbonSchoolYearID' => $absence['gibbonSchoolYearID'],
                'type' => 'Cover',
                'status' => $absence['status'] == 'Approved' ? 'Pending' : 'Draft',
                'reason' => $absence['reason'] ?? '',
                'gibbonStaffAbsenceID' => $absence['gibbonStaffAbsenceID'],
                'dateStart' => $dates['dateStart'],
                'dateEnd' => $dates['dateEnd'],
                'gibbonPersonIDRequester' => $requesterID,
            ]);
            $headerID = str_pad((string) $headerID, 14, '0', STR_PAD_LEFT);
        } else {
            $headerID = $header['gibbonTTChangeID'];
        }

        $lessons = $this->items->selectClassLessons(
            $absence['gibbonSchoolYearID'],
            $absence['gibbonPersonID'],
            $dates['dateStart'],
            $dates['dateEnd']
        )->fetchAll();

        $ids = [];
        $approved = ($absence['status'] ?? '') == 'Approved';
        foreach ($lessons as $lesson) {
            $key = $lesson['sourceDate'].':gibbonTTDayRowClass:'.$lesson['gibbonTTDayRowClassID'];
            $choice = $choices[$key] ?? null;
            $decision = TimetableChangeRules::absenceItem(((int) $lesson['otherTeachers']) > 0 && empty($choice), $approved);
            $action = $decision['action'];
            $status = $decision['status'];
            $replacement = null;
            $itemRequest = 'Assigned';
            if (!empty($choice) && $choice !== 'broadcast') {
                $action = 'ReplaceTeacher';
                $replacement = $choice;
                $status = 'Pending';
                $itemRequest = $requestType == 'Broadcast' ? 'Broadcast' : 'Individual';
            } elseif ($choice === 'broadcast' || ($requestType == 'Broadcast' && array_key_exists($key, $choices))) {
                $action = 'ReplaceTeacher';
                $status = 'Pending';
                $itemRequest = 'Broadcast';
            }

            $existing = $this->items->getActiveBySlot($lesson['gibbonTTDayRowClassID'], $lesson['sourceDate']);
            $data = [
                'gibbonTTChangeID' => $headerID,
                'action' => $action,
                'gibbonTTDayRowClassID' => $lesson['gibbonTTDayRowClassID'],
                'sourceDate' => $lesson['sourceDate'],
                'date' => $lesson['sourceDate'],
                'gibbonTTColumnRowID' => $lesson['gibbonTTColumnRowID'],
                'gibbonSpaceID' => $lesson['gibbonSpaceID'] ?: null,
                'gibbonCourseClassID' => $lesson['gibbonCourseClassID'],
                'gibbonPersonIDOriginal' => $absence['gibbonPersonID'],
                'gibbonPersonIDReplacement' => $replacement,
                'notes' => $notes[$key] ?? '',
                'status' => $status,
                'requestType' => $itemRequest,
                'activeSlotDate' => TimetableChangeRules::activeKey($lesson['gibbonTTDayRowClassID'], $lesson['sourceDate'], $status),
            ];
            if (!empty($existing)) {
                $this->items->update($existing['gibbonTTChangeItemID'], $data);
                $ids[] = $existing['gibbonTTChangeItemID'];
            } else {
                $id = $this->items->insert($data);
                $ids[] = str_pad((string) $id, 14, '0', STR_PAD_LEFT);
            }
        }

        return $ids;
    }

    /**
     * @return array{unpublished: int, published: array<int, array<string, mixed>>}
     */
    public function cancelForAbsence(string $gibbonStaffAbsenceID): array
    {
        $rows = $this->items->selectByAbsence($gibbonStaffAbsenceID)->fetchAll();
        $published = [];
        $unpublished = 0;
        foreach ($rows as $row) {
            if (in_array($row['status'], ['Published', 'Pending Confirmation'], true)) {
                $published[] = $row;
                continue;
            }
            if (in_array($row['status'], ['Cancelled', 'Superseded', 'Declined'], true)) {
                continue;
            }
            $this->items->update($row['gibbonTTChangeItemID'], [
                'status' => 'Cancelled',
                'activeSlotDate' => null,
            ]);
            $unpublished++;
        }
        $headers = $this->changes->selectByAbsence($gibbonStaffAbsenceID)->fetchAll();
        foreach ($headers as $header) {
            if ($published === []) {
                $this->changes->update($header['gibbonTTChangeID'], ['status' => 'Cancelled']);
            }
        }

        return ['unpublished' => $unpublished, 'published' => $published];
    }

    public function publishNotRequired(string $gibbonStaffAbsenceID): void
    {
        $rows = $this->items->selectByAbsence($gibbonStaffAbsenceID)->fetchAll();
        foreach ($rows as $row) {
            if ($row['action'] == 'NotRequired' && $row['status'] == 'Pending') {
                $this->items->update($row['gibbonTTChangeItemID'], [
                    'status' => 'Published',
                    'activeSlotDate' => TimetableChangeRules::activeKey($row['gibbonTTDayRowClassID'], $row['sourceDate'], 'Published'),
                ]);
            }
        }
    }

    /**
     * First accept wins. A second accept hits the unique active key.
     */
    public function accept(string $gibbonTTChangeItemID, string $gibbonPersonID): bool
    {
        $this->db->beginTransaction();
        try {
            $row = $this->items->lock($gibbonTTChangeItemID);
            if (empty($row) || !in_array($row['status'], ['Pending', 'Pending Confirmation'], true)) {
                $this->db->rollBack();

                return false;
            }
            if ($row['requestType'] == 'Individual' && !empty($row['gibbonPersonIDReplacement']) && $row['gibbonPersonIDReplacement'] != $gibbonPersonID) {
                $this->db->rollBack();

                return false;
            }
            $this->items->update($gibbonTTChangeItemID, [
                'gibbonPersonIDReplacement' => $gibbonPersonID,
                'status' => 'Published',
                'action' => 'ReplaceTeacher',
                'activeSlotDate' => TimetableChangeRules::activeKey($row['gibbonTTDayRowClassID'], $row['sourceDate'], 'Published'),
            ]);
            $this->changes->update($row['gibbonTTChangeID'], [
                'status' => 'Published',
                'timestampPublished' => date('Y-m-d H:i:s'),
                'gibbonPersonIDPublisher' => $gibbonPersonID,
            ]);
            $this->db->commit();
        } catch (\PDOException $e) {
            $this->db->rollBack();

            return false;
        }

        return true;
    }

    public function assign(string $gibbonTTChangeItemID, ?string $gibbonPersonID, string $publisherID, string $action = 'ReplaceTeacher', bool $urgent = false, ?string $overrideReason = null): bool
    {
        $row = $this->items->getByID($gibbonTTChangeItemID);
        if (empty($row) || $row['invalid'] == 'Y') {
            return false;
        }
        if ($action == 'ReplaceTeacher' && !empty($gibbonPersonID)) {
            $times = $this->occupancy->columnTimes($row['gibbonTTColumnRowID'] ?? null);
            $date = $row['sourceDate'] ?? $row['date'];
            $order = [[
                'action' => 'ReplaceTeacher',
                'personID' => $gibbonPersonID,
                'spaceID' => $row['gibbonSpaceID'] ?? '',
                'classID' => $row['gibbonCourseClassID'] ?? '',
                'date' => $date,
                'timeStart' => $times['timeStart'],
                'timeEnd' => $times['timeEnd'],
                'releases' => [[
                    'classID' => $row['gibbonCourseClassID'] ?? '',
                    'spaceID' => $row['gibbonSpaceID'] ?? '',
                    'date' => $date,
                    'timeStart' => $times['timeStart'],
                    'timeEnd' => $times['timeEnd'],
                ]],
            ]];
            if ($this->conflict->check($this->occupancy->forDate($date), $order) !== [] && trim((string) $overrideReason) === '') {
                return false;
            }
        }
        $status = 'Published';
        $this->items->update($gibbonTTChangeItemID, [
            'action' => $action,
            'gibbonPersonIDReplacement' => $action == 'ReplaceTeacher' ? $gibbonPersonID : null,
            'gibbonPersonIDSupervisor' => $action == 'Study' ? $gibbonPersonID : null,
            'status' => $status,
            'requestType' => 'Assigned',
            'activeSlotDate' => TimetableChangeRules::activeKey($row['gibbonTTDayRowClassID'], $row['sourceDate'] ?? $row['date'], $status),
            'gibbonPersonIDOverride' => trim((string) $overrideReason) === '' ? null : $publisherID,
            'overrideReason' => trim((string) $overrideReason) === '' ? null : $overrideReason,
        ]);
        $this->changes->update($row['gibbonTTChangeID'], [
            'status' => 'Published',
            'urgent' => $urgent ? 'Y' : 'N',
            'gibbonPersonIDPublisher' => $publisherID,
            'timestampPublished' => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    public function supersede(string $gibbonTTChangeItemID, array $replacement, string $publisherID): ?string
    {
        $row = $this->items->getByID($gibbonTTChangeItemID);
        if (empty($row)) {
            return null;
        }
        $this->items->update($gibbonTTChangeItemID, [
            'status' => 'Superseded',
            'activeSlotDate' => null,
        ]);
        $status = 'Published';
        $newID = $this->items->insert([
            'gibbonTTChangeID' => $row['gibbonTTChangeID'],
            'action' => $replacement['action'] ?? 'ReplaceTeacher',
            'gibbonTTDayRowClassID' => $row['gibbonTTDayRowClassID'],
            'sourceDate' => $row['sourceDate'],
            'date' => $replacement['date'] ?? $row['date'],
            'gibbonTTColumnRowID' => $replacement['gibbonTTColumnRowID'] ?? $row['gibbonTTColumnRowID'],
            'gibbonSpaceID' => $replacement['gibbonSpaceID'] ?? $row['gibbonSpaceID'],
            'gibbonCourseClassID' => $row['gibbonCourseClassID'],
            'gibbonPersonIDOriginal' => $row['gibbonPersonIDOriginal'],
            'gibbonPersonIDReplacement' => $replacement['gibbonPersonIDReplacement'] ?? null,
            'status' => $status,
            'requestType' => 'Assigned',
            'activeSlotDate' => TimetableChangeRules::activeKey($row['gibbonTTDayRowClassID'], $row['sourceDate'], $status),
        ]);
        $newID = str_pad((string) $newID, 14, '0', STR_PAD_LEFT);
        $this->items->update($gibbonTTChangeItemID, ['supersededByItemID' => $newID]);
        $this->changes->update($row['gibbonTTChangeID'], [
            'status' => 'Published',
            'urgent' => 'Y',
            'gibbonPersonIDPublisher' => $publisherID,
            'timestampPublished' => date('Y-m-d H:i:s'),
        ]);

        return $newID;
    }

    public function sameDepartment(string $personA, string $personB): bool
    {
        return $this->items->sharesDepartment($personA, $personB);
    }

    /**
     * People free for this period, highest coverage priority first, then fewest covers this month.
     *
     * @return array<int, array<string, mixed>>
     */
    public function candidates(string $date, string $timeStart, string $timeEnd): array
    {
        $internal = $this->db->selectOne("SELECT value FROM gibbonSetting WHERE scope='Staff' AND name='coverageInternal'");
        $criteria = $this->substitutes->newQueryCriteria()
            ->sortBy('available', 'DESC')
            ->filterBy('allStaff', $internal == 'Y' ? 'Y' : 'N');
        $subs = $this->substitutes->queryAvailableSubsByDate($criteria, $date, $timeStart, $timeEnd)->toArray();
        $busy = $this->db->select(
            "SELECT gibbonPersonIDReplacement FROM gibbonTTChangeItem
            WHERE status='Published' AND invalid='N' AND action IN ('ReplaceTeacher','Add','Move')
            AND date=:date AND gibbonPersonIDReplacement IS NOT NULL",
            ['date' => $date]
        )->fetchAll();
        $busyIDs = array_map('strval', array_column($busy, 'gibbonPersonIDReplacement'));
        $monthStart = date('Y-m-01', strtotime($date));
        $monthEnd = date('Y-m-t', strtotime($date));
        $rows = [];
        foreach ($subs as $sub) {
            if (empty($sub['available']) || in_array((string) $sub['gibbonPersonID'], $busyIDs, true)) {
                continue;
            }
            $sub['monthCover'] = $this->items->countCoverBetween($sub['gibbonPersonID'], $monthStart, $monthEnd);
            $rows[] = $sub;
        }
        usort($rows, function ($left, $right) {
            $priority = ((int) ($right['coveragePriority'] ?? 0)) <=> ((int) ($left['coveragePriority'] ?? 0));
            if ($priority !== 0) {
                return $priority;
            }

            return ((int) $left['monthCover']) <=> ((int) $right['monthCover']);
        });

        return $rows;
    }
}
