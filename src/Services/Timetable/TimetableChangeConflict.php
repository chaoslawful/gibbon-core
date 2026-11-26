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
 * Checks one change order against occupancies that are already published.
 * Releases declared by the order are removed before the check, so a swap
 * does not collide with the lessons it moves.
 */
class TimetableChangeConflict
{
    /**
     * @param array<int, array<string, mixed>> $existing
     * @param array<int, array<string, mixed>> $orderItems
     * @return array<int, array<string, string>>
     */
    public function check(array $existing, array $orderItems): array
    {
        $occupied = $existing;
        foreach ($orderItems as $item) {
            foreach ($item['releases'] ?? [] as $release) {
                $occupied = array_values(array_filter($occupied, function ($row) use ($release) {
                    return !$this->sameOccupancy($row, $release);
                }));
            }
        }

        $conflicts = [];
        $placed = [];
        foreach ($orderItems as $item) {
            if (!$this->occupies($item)) {
                continue;
            }
            foreach (array_merge($occupied, $placed) as $other) {
                if (!$this->overlaps($item, $other)) {
                    continue;
                }
                $conflict = $this->compare($item, $other);
                if ($conflict !== null) {
                    $conflicts[] = $conflict;
                }
            }
            $placed[] = $item;
        }

        return $conflicts;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function occupies(array $item): bool
    {
        $action = (string) ($item['action'] ?? 'ReplaceTeacher');

        return !in_array($action, ['Cancel', 'Study', 'NotRequired'], true);
    }

    /**
     * @param array<string, mixed> $left
     * @param array<string, mixed> $right
     */
    private function sameOccupancy(array $left, array $right): bool
    {
        $person = (string) ($right['personID'] ?? '') === '' || (string) ($left['personID'] ?? '') === (string) $right['personID'];
        $space = (string) ($right['spaceID'] ?? '') === '' || (string) ($left['spaceID'] ?? '') === (string) $right['spaceID'];
        $class = (string) ($right['classID'] ?? '') === '' || (string) ($left['classID'] ?? '') === (string) $right['classID'];

        return $person && $space && $class && $this->overlaps($left, $right);
    }

    /**
     * @param array<string, mixed> $left
     * @param array<string, mixed> $right
     */
    private function overlaps(array $left, array $right): bool
    {
        if (($left['date'] ?? '') !== ($right['date'] ?? '')) {
            return false;
        }
        $start = (string) ($left['timeStart'] ?? '');
        $end = (string) ($left['timeEnd'] ?? '');
        $otherStart = (string) ($right['timeStart'] ?? '');
        $otherEnd = (string) ($right['timeEnd'] ?? '');

        return $start < $otherEnd && $end > $otherStart;
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $other
     * @return array<string, string>|null
     */
    private function compare(array $item, array $other): ?array
    {
        $person = (string) ($item['personID'] ?? '');
        $otherPerson = (string) ($other['personID'] ?? '');
        if ($person !== '' && $person === $otherPerson && !$this->sameCombine($item, $other)) {
            return ['type' => 'person', 'personID' => $person, 'date' => (string) $item['date']];
        }

        $space = (string) ($item['spaceID'] ?? '');
        $otherSpace = (string) ($other['spaceID'] ?? '');
        if ($space !== '' && $space === $otherSpace && !$this->sameCombine($item, $other)) {
            return ['type' => 'space', 'spaceID' => $space, 'date' => (string) $item['date']];
        }

        $students = array_intersect($item['students'] ?? [], $other['students'] ?? []);
        $class = (string) ($item['classID'] ?? '');
        $otherClass = (string) ($other['classID'] ?? '');
        if ($students !== [] && $class !== $otherClass) {
            return ['type' => 'student', 'date' => (string) $item['date']];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $other
     */
    private function sameCombine(array $item, array $other): bool
    {
        $group = (string) ($item['combineGroup'] ?? '');

        return $group !== '' && $group === (string) ($other['combineGroup'] ?? '');
    }
}
