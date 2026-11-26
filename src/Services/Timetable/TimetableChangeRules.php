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
 * Status and key rules for a timetable change item.
 */
class TimetableChangeRules
{
    public const ACTIVE_STATUSES = ['Pending Confirmation', 'Pending', 'Published'];

    public const TEACHING_ACTIONS = ['ReplaceTeacher', 'Add', 'Move'];

    public static function activeKey(?string $slotID, ?string $date, string $status): ?string
    {
        if ($slotID === null || $slotID === '' || $date === null || $date === '') {
            return null;
        }
        if (!in_array($status, self::ACTIVE_STATUSES, true)) {
            return null;
        }

        return $slotID.'|'.$date;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, string> duplicate keys
     */
    public static function duplicateActiveKeys(array $items): array
    {
        $seen = [];
        $duplicates = [];
        foreach ($items as $item) {
            $key = $item['activeSlotDate'] ?? self::activeKey(
                isset($item['gibbonTTDayRowClassID']) ? (string) $item['gibbonTTDayRowClassID'] : null,
                $item['sourceDate'] ?? null,
                (string) ($item['status'] ?? '')
            );
            if ($key === null) {
                continue;
            }
            if (isset($seen[$key])) {
                $duplicates[] = $key;
            }
            $seen[$key] = true;
        }

        return $duplicates;
    }

    /**
     * Decide the item created for one of an absent teacher's class periods.
     *
     * @return array{action: string, status: string, gibbonPersonIDReplacement: ?string}
     */
    public static function absenceItem(bool $coTeacherAvailable, bool $absenceApproved): array
    {
        if ($coTeacherAvailable) {
            return [
                'action' => 'NotRequired',
                'status' => $absenceApproved ? 'Published' : 'Pending',
                'gibbonPersonIDReplacement' => null,
            ];
        }

        return [
            'action' => 'ReplaceTeacher',
            'status' => 'Pending',
            'gibbonPersonIDReplacement' => null,
        ];
    }
}
