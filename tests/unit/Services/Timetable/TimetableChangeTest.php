<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

For the full copyright and license information, please view the LICENSE
file that was distributed with this source code.
*/

namespace Gibbon\Services\Timetable;

use PHPUnit\Framework\TestCase;

/**
 * @covers \Gibbon\Services\Timetable\EffectivePeriodMerger
 * @covers \Gibbon\Services\Timetable\TimetableChangeConflict
 * @covers \Gibbon\Services\Timetable\TimetableChangeRules
 */
class TimetableChangeTest extends TestCase
{
    public function testCoTeacherDoesNotNeedCover()
    {
        $decision = TimetableChangeRules::absenceItem(true, true);

        $this->assertSame('NotRequired', $decision['action']);
        $this->assertSame('Published', $decision['status']);
    }

    public function testAbsenceWithoutCoTeacherStaysPending()
    {
        $decision = TimetableChangeRules::absenceItem(false, true);

        $this->assertSame('ReplaceTeacher', $decision['action']);
        $this->assertSame('Pending', $decision['status']);
    }

    public function testCancelPlusAddShowsOnlyTheAddedLesson()
    {
        $merger = new EffectivePeriodMerger();
        $base = [[
            'gibbonTTDayRowClassID' => '1',
            'date' => '2026-11-16',
            'gibbonCourseClassID' => '10',
            'gibbonTTColumnRowID' => '3',
            'timeStart' => '08:00:00',
            'timeEnd' => '08:40:00',
            'roomName' => 'Field',
        ]];
        $items = [
            [
                'action' => 'Cancel',
                'status' => 'Published',
                'gibbonTTDayRowClassID' => '1',
                'sourceDate' => '2026-11-16',
                'gibbonCourseClassID' => '10',
                'gibbonTTColumnRowID' => '3',
                'replacedByAdd' => true,
            ],
            [
                'action' => 'Add',
                'status' => 'Published',
                'gibbonCourseClassID' => '20',
                'date' => '2026-11-16',
                'gibbonTTColumnRowID' => '3',
                'timeStart' => '08:00:00',
                'timeEnd' => '08:40:00',
                'gibbonPersonIDReplacement' => 'B',
                'roomName' => 'Room 1',
                'courseNameShort' => 'CH',
                'classNameShort' => 'Y',
            ],
        ];

        $rows = $merger->merge($base, $items, 'student-1', 'student');
        $teaching = array_values(array_filter($rows, function ($row) {
            return !empty($row['countsAsTeaching']);
        }));

        $this->assertCount(1, $teaching);
        $this->assertSame('20', $teaching[0]['gibbonCourseClassID']);
    }

    public function testNotRequiredRemovesOnlyTheAbsentTeacher()
    {
        $merger = new EffectivePeriodMerger();
        $period = [
            'gibbonTTDayRowClassID' => '1',
            'date' => '2026-11-18',
            'gibbonCourseClassID' => '10',
            'timeStart' => '08:00:00',
            'timeEnd' => '08:40:00',
        ];
        $item = [[
            'action' => 'NotRequired',
            'status' => 'Published',
            'gibbonTTDayRowClassID' => '1',
            'sourceDate' => '2026-11-18',
            'gibbonPersonIDOriginal' => 'A',
        ]];

        $absent = $merger->merge([$period], $item, 'A', 'teacher');
        $colleague = $merger->merge([$period], $item, 'C', 'teacher');

        $this->assertFalse($absent[0]['countsAsTeaching']);
        $this->assertTrue($colleague[0]['countsAsTeaching']);
    }

    public function testSupersededItemDoesNotOccupyTheSlot()
    {
        $merger = new EffectivePeriodMerger();
        $period = [
            'gibbonTTDayRowClassID' => '1',
            'date' => '2026-11-18',
            'timeStart' => '11:00:00',
            'timeEnd' => '11:40:00',
        ];
        $items = [[
            'action' => 'ReplaceTeacher',
            'status' => 'Superseded',
            'gibbonTTDayRowClassID' => '1',
            'sourceDate' => '2026-11-18',
            'gibbonPersonIDOriginal' => 'A',
            'gibbonPersonIDReplacement' => 'D',
        ]];

        $rows = $merger->merge([$period], $items, 'A', 'teacher');

        $this->assertTrue($rows[0]['countsAsTeaching']);
        $this->assertNull($rows[0]['changeStatus']);
    }

    public function testSwapDoesNotCountAsAClash()
    {
        $checker = new TimetableChangeConflict();
        $existing = [
            ['personID' => 'A', 'spaceID' => '1', 'classID' => 'X', 'students' => ['s1'], 'date' => '2026-11-20', 'timeStart' => '10:00', 'timeEnd' => '10:40'],
            ['personID' => 'B', 'spaceID' => '2', 'classID' => 'X', 'students' => ['s1'], 'date' => '2026-11-20', 'timeStart' => '14:00', 'timeEnd' => '14:40'],
        ];
        $order = [
            [
                'action' => 'Move', 'personID' => 'A', 'spaceID' => '2', 'classID' => 'X', 'students' => ['s1'],
                'date' => '2026-11-20', 'timeStart' => '14:00', 'timeEnd' => '14:40',
                'releases' => [['personID' => 'A', 'spaceID' => '1', 'classID' => 'X', 'date' => '2026-11-20', 'timeStart' => '10:00', 'timeEnd' => '10:40']],
            ],
            [
                'action' => 'Move', 'personID' => 'B', 'spaceID' => '1', 'classID' => 'X', 'students' => ['s1'],
                'date' => '2026-11-20', 'timeStart' => '10:00', 'timeEnd' => '10:40',
                'releases' => [['personID' => 'B', 'spaceID' => '2', 'classID' => 'X', 'date' => '2026-11-20', 'timeStart' => '14:00', 'timeEnd' => '14:40']],
            ],
        ];

        $this->assertSame([], $checker->check($existing, $order));
    }

    public function testCombinedClassesShareOneRoom()
    {
        $checker = new TimetableChangeConflict();
        $order = [
            ['action' => 'Add', 'personID' => 'T', 'spaceID' => 'hall', 'classID' => 'A', 'students' => ['1'], 'combineGroup' => 'g1', 'date' => '2026-11-20', 'timeStart' => '09:00', 'timeEnd' => '09:40', 'releases' => []],
            ['action' => 'Add', 'personID' => 'T', 'spaceID' => 'hall', 'classID' => 'B', 'students' => ['2'], 'combineGroup' => 'g1', 'date' => '2026-11-20', 'timeStart' => '09:00', 'timeEnd' => '09:40', 'releases' => []],
        ];

        $this->assertSame([], $checker->check([], $order));
    }

    public function testSecondBroadcastItemSharesTheActiveKey()
    {
        $first = ['gibbonTTDayRowClassID' => '9', 'sourceDate' => '2026-11-18', 'status' => 'Published'];
        $second = ['gibbonTTDayRowClassID' => '9', 'sourceDate' => '2026-11-18', 'status' => 'Pending'];

        $duplicates = TimetableChangeRules::duplicateActiveKeys([$first, $second]);

        $this->assertSame(['9|2026-11-18'], $duplicates);
    }
}
