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

namespace Gibbon\Module\Finance\Tables;

use Gibbon\Services\Format;
use Gibbon\Tables\DataTable;
use Gibbon\Domain\Finance\ExpenseGateway;

/**
 * ExpenseLog
 *
 * @version v21
 * @since   v21
 */
class ExpenseLog
{
    protected $expenseGateway;

    public function __construct(ExpenseGateway $expenseGateway)
    {
        $this->expenseGateway = $expenseGateway;
    }

    public function create($gibbonFinanceExpenseID, $expanded = false)
    {
        $criteria = $this->expenseGateway->newQueryCriteria()
            ->sortBy('timestamp')
            ->fromPOST();

        $expenses = $this->expenseGateway->queryExpenseLogByID($criteria, $gibbonFinanceExpenseID);

        global $guid, $connection2;
        if (!function_exists('canManageExpenseVouchers')) {
            require_once dirname(__DIR__, 2).'/moduleFunctions.php';
        }
        if (empty($guid) || empty($connection2) || !canManageExpenseVouchers($guid, $connection2)) {
            $expenses->filter(function ($log) {
                return strpos((string) ($log['action'] ?? ''), 'Voucher - ') !== 0;
            });
        }

        $exceptionFiles = array();
        global $pdo;
        if (isset($pdo)) {
            $exceptionFiles = expenseExceptionFiles($pdo, $gibbonFinanceExpenseID);
        }

        $table = DataTable::create('expenseLog')->withData($expenses);

        $table->addExpandableColumn('comment')->setExpanded($expanded)
            ->format(function ($log) use ($exceptionFiles) {
                $comment = (string) ($log['comment'] ?? '');
                if (($log['action'] ?? '') !== 'Approval - Over Budget') {
                    return $comment;
                }
                $html = nl2br(htmlspecialchars($comment, ENT_QUOTES, 'UTF-8'));
                global $session;
                $index = 1;
                foreach ($exceptionFiles as $file) {
                    $path = (string) ($file['path'] ?? '');
                    if ($path === '' || strpos($path, '..') !== false) {
                        continue;
                    }
                    $href = htmlspecialchars(rtrim((string) $session->get('absoluteURL'), '/').'/'.ltrim($path, '/'), ENT_QUOTES, 'UTF-8');
                    $label = htmlspecialchars(__('Board authorization photograph').' '.$index, ENT_QUOTES, 'UTF-8');
                    $html .= '<div style="margin-top: 0.5rem">'.Format::photo($path, 75).' <a target="_blank" href="'.$href.'">'.$label.'</a></div>';
                    ++$index;
                }

                return $html;
            });

        $table->addColumn('name', __('Person'))
            ->format(Format::using('name', ['title', 'preferredName', 'surname', 'Staff', false, true]));
            
        $table->addColumn('date', __('Date'))
            ->format(Format::using('date', 'timestamp'));
            
        $table->addColumn('action', __('Event'))
            ->format(function ($log) {
                return __($log['action']);
            });

        return $table;
    }
}
