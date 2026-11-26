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

use Gibbon\Domain\Timetable\TimetableChangeItemGateway;
use Gibbon\Module\Staff\CoverageNotificationProcess;
use Gibbon\Services\Timetable\TimetableChangeService;

require_once '../../gibbon.php';

$gibbonTTChangeItemID = $_REQUEST['gibbonTTChangeItemID'] ?? '';
$URL = $session->get('absoluteURL').'/index.php?q=/modules/Staff/coverage_my.php';

if (isActionAccessible($guid, $connection2, '/modules/Timetable/tt_change_acceptProcess.php') == false || $gibbonTTChangeItemID == '') {
    header('Location: '.$URL.'&return=error0');
    exit;
}

$item = $container->get(TimetableChangeItemGateway::class)->getByID($gibbonTTChangeItemID);
$ok = $container->get(TimetableChangeService::class)->accept($gibbonTTChangeItemID, (string) $session->get('gibbonPersonID'));
if ($ok) {
    $container->get(CoverageNotificationProcess::class)->notifyTimetableChange(
        [$item['gibbonPersonIDOriginal'] ?? null, $session->get('gibbonPersonID')],
        __('A lesson change has been accepted.'),
        (string) $session->get('gibbonPersonID'),
        false
    );
}
header('Location: '.$URL.'&return='.($ok ? 'success0' : 'error1'));
