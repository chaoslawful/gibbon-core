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

namespace Gibbon\Module\Staff\Messages;

use Gibbon\Module\Staff\Message;

class TimetableChangeNotice extends Message
{
    public function __construct(protected string $text, protected bool $urgent = false)
    {
    }

    public function via() : array
    {
        return $this->urgent ? ['database', 'mail', 'sms'] : ['database', 'mail'];
    }

    public function getTitle() : string
    {
        return __('Lesson Change');
    }

    public function getText() : string
    {
        return $this->text;
    }

    public function getModule() : string
    {
        return __('Timetable');
    }

    public function getAction() : string
    {
        return __('View');
    }

    public function getLink() : string
    {
        return 'index.php?q=/modules/Timetable/tt_change_manage.php';
    }
}
