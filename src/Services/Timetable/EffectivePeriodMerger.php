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

/**
 * Applies timetable change items onto master-timetable rows for one person.
 * Unpublished items are ignored unless $showPending is true.
 */
class EffectivePeriodMerger
{
    /**
     * @param array<int, array<string, mixed>> $basePeriods
     * @param array<int, array<string, mixed>> $changeItems
     * @return array<int, array<string, mixed>>
     */
    public function merge(array $basePeriods, array $changeItems, string $personID, string $audience = 'teacher', bool $showPending = false): array
    {
        $items = $this->usableItems($changeItems, $showPending);
        $bySlot = [];
        foreach ($items as $item) {
            if (empty($item['gibbonTTDayRowClassID']) || empty($item['sourceDate'])) {
                continue;
            }
            $bySlot[$item['gibbonTTDayRowClassID'].'|'.$item['sourceDate']] = $item;
        }

        $replacedSlots = [];
        $result = [];
        foreach ($basePeriods as $period) {
            $key = ($period['gibbonTTDayRowClassID'] ?? '').'|'.($period['date'] ?? '');
            $item = $bySlot[$key] ?? null;
            if ($item === null) {
                $result[] = $this->withFlags($period, true, null);
                continue;
            }

            $applied = $this->applyToBase($period, $item, $personID, $audience);
            if ($applied === null) {
                $replacedSlots[$key] = true;
                continue;
            }
            $result[] = $applied;
            if (!empty($applied['countsAsTeaching']) || ($applied['changeStatus'] ?? '') === 'covered') {
                $replacedSlots[$key] = true;
            }
        }

        foreach ($items as $item) {
            $row = $this->incomingRow($item, $personID, $audience);
            if ($row === null) {
                continue;
            }
            $key = ($row['gibbonTTDayRowClassID'] ?? '').'|'.($row['date'] ?? '');
            if (isset($replacedSlots[$key]) && ($item['action'] ?? '') !== 'Add' && ($item['action'] ?? '') !== 'Move') {
                continue;
            }
            $result[] = $row;
        }

        return array_values($result);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function usableItems(array $items, bool $showPending): array
    {
        $usable = [];
        foreach ($items as $item) {
            if (($item['invalid'] ?? 'N') === 'Y') {
                continue;
            }
            $status = (string) ($item['status'] ?? '');
            if ($status === 'Published' || ($showPending && in_array($status, TimetableChangeRules::ACTIVE_STATUSES, true))) {
                $usable[] = $item;
            }
        }

        return $usable;
    }

    /**
     * @param array<string, mixed> $period
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null
     */
    private function applyToBase(array $period, array $item, string $personID, string $audience): ?array
    {
        $action = (string) ($item['action'] ?? '');
        $isOriginal = (string) ($item['gibbonPersonIDOriginal'] ?? '') === $personID;

        if (($item['status'] ?? '') !== 'Published') {
            if ($audience === 'teacher' && $isOriginal) {
                return $this->withFlags($period, false, 'pending', $item);
            }

            return $this->withFlags($period, true, null);
        }

        if ($audience === 'student' && $action === 'Cancel' && $this->hasReplacementAdd($item)) {
            return null;
        }

        if ($action === 'ReplaceTeacher') {
            if ($audience === 'teacher' && $isOriginal) {
                return $this->withFlags($period, false, 'released', $item);
            }
            if ($audience === 'student') {
                $period['gibbonPersonIDTeacher'] = $item['gibbonPersonIDReplacement'] ?? null;
                return $this->withFlags($period, false, 'covered', $item);
            }

            return $this->withFlags($period, true, null);
        }

        if ($action === 'NotRequired') {
            if ($audience === 'teacher' && $isOriginal) {
                return $this->withFlags($period, false, 'notRequired', $item);
            }

            return $this->withFlags($period, $audience === 'teacher', null);
        }

        if ($action === 'Cancel') {
            return $this->withFlags($period, false, 'cancelled', $item);
        }

        if ($action === 'Study') {
            if ($audience === 'teacher' && (string) ($item['gibbonPersonIDSupervisor'] ?? '') === $personID) {
                return $this->withFlags($period, false, 'supervision', $item) + ['countsAsSupervision' => true];
            }
            if ($audience === 'student') {
                return $this->withFlags($period, false, 'study', $item);
            }

            return $this->withFlags($period, false, 'released', $item);
        }

        if ($action === 'RoomOnly') {
            return $this->withFlags($this->applyRoom($period, $item), true, 'room', $item);
        }

        if ($action === 'Move') {
            return null;
        }

        return $this->withFlags($period, true, null);
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null
     */
    private function incomingRow(array $item, string $personID, string $audience): ?array
    {
        $action = (string) ($item['action'] ?? '');
        $teacher = (string) ($item['gibbonPersonIDReplacement'] ?? '');
        if ($action === 'Move' && $teacher === '') {
            $teacher = (string) ($item['gibbonPersonIDOriginal'] ?? '');
        }

        if (($item['status'] ?? '') !== 'Published') {
            return null;
        }
        $forTeacher = $audience === 'teacher' && $teacher === $personID && in_array($action, ['ReplaceTeacher', 'Add', 'Move'], true);
        $forStudent = $audience === 'student' && in_array($action, ['Add', 'Move'], true);
        if (!$forTeacher && !$forStudent) {
            return null;
        }

        $date = $action === 'ReplaceTeacher' ? ($item['sourceDate'] ?? $item['date'] ?? '') : ($item['date'] ?? '');
        $row = [
            'gibbonTTDayRowClassID' => $item['gibbonTTDayRowClassID'] ?? null,
            'date' => $date,
            'gibbonCourseClassID' => $item['gibbonCourseClassID'] ?? null,
            'gibbonTTColumnRowID' => $item['gibbonTTColumnRowID'] ?? null,
            'timeStart' => $item['timeStart'] ?? null,
            'timeEnd' => $item['timeEnd'] ?? null,
            'gibbonSpaceID' => $item['gibbonSpaceID'] ?? null,
            'roomName' => $item['roomName'] ?? '',
            'gibbonPersonIDTeacher' => $teacher,
            'period' => $item['period'] ?? '',
            'courseNameShort' => $item['courseNameShort'] ?? '',
            'classNameShort' => $item['classNameShort'] ?? '',
            'courseName' => $item['courseName'] ?? '',
        ];

        return $this->withFlags($row, true, $action === 'ReplaceTeacher' ? 'covering' : 'added', $item);
    }

    /**
     * @param array<string, mixed> $item
     */
    private function hasReplacementAdd(array $item): bool
    {
        return !empty($item['replacedByAdd']);
    }

    /**
     * @param array<string, mixed> $period
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function applyRoom(array $period, array $item): array
    {
        if (!empty($item['roomName'])) {
            $period['roomName'] = $item['roomName'];
        }
        if (!empty($item['gibbonSpaceID'])) {
            $period['gibbonSpaceID'] = $item['gibbonSpaceID'];
        }

        return $period;
    }

    /**
     * @param array<string, mixed> $period
     * @param array<string, mixed>|null $item
     * @return array<string, mixed>
     */
    private function withFlags(array $period, bool $countsAsTeaching, ?string $changeStatus, ?array $item = null): array
    {
        $period['countsAsTeaching'] = $countsAsTeaching;
        $period['countsAsSupervision'] = $period['countsAsSupervision'] ?? false;
        $period['changeStatus'] = $changeStatus;
        if ($item !== null) {
            $period['gibbonTTChangeItemID'] = $item['gibbonTTChangeItemID'] ?? null;
            $period['changeNotes'] = $item['notes'] ?? '';
            $period = $this->applyRoom($period, $item);
        }

        return $period;
    }
}
