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

use Gibbon\Domain\Finance\ExpenseGateway;
use Gibbon\Forms\Form;
use Gibbon\Services\Format;
use Gibbon\Forms\Prefab\BulkActionForm;
use Gibbon\Domain\System\SettingGateway;
use Gibbon\Domain\Finance\FinanceBudgetCycleGateway;
use Gibbon\Domain\Finance\FinanceExpenseApproverGateway;
use Gibbon\Http\Url;

//Module includes
require_once __DIR__ . '/moduleFunctions.php';

if (isActionAccessible($guid, $connection2, '/modules/Finance/expenses_manage.php') == false) {
    // Access denied
    $page->addError(__('You do not have access to this action.'));
} elseif (!expenseVoucherSchemaReady($connection2)) {
    $page->breadcrumbs->add(__('Manage Expenses'));
    $page->addError(__('The expense list cannot be opened until the voucher progress database update is applied.'));
    if (isActionAccessible($guid, $connection2, '/modules/System Admin/update.php')) {
        echo renderExpenseVoucherSchemaForm($session->get('absoluteURL'), '/modules/Finance/expenses_manage.php');
    }
} else {
    //Get action with highest precendence
    $highestAction = getHighestGroupedAction($guid, $_GET['q'], $connection2);
    if ($highestAction == false) {
        $page->addError(__('The highest grouped action cannot be determined.'));
        return;
    } 

    //Proceed!
    $page->breadcrumbs->add(__('Manage Expenses'));

    $page->return->addReturns(['success0' => __('Your request was completed successfully.'), 'success1' => __('Your request was completed successfully, but notifications could not be sent out.')]);
    if (isset($_GET['voucherUpdated'])) {
        $page->return->addReturns([
            'successVoucher' => sprintf(__('Voucher progress updated for %1$s expenses. %2$s skipped.'), (int) $_GET['voucherUpdated'], (int) ($_GET['voucherSkipped'] ?? 0)),
            'warningVoucher' => __('No expenses were updated because their voucher progress did not match this action.'),
        ]);
    }

    echo '<p>';
    if ($highestAction == 'Manage Expenses_all') {
        echo __('This action allows you to manage all expenses for all budgets, regardless of your access rights to individual budgets.').'<br/>';
    } else {
        echo __('This action allows you to manage expenses for the budgets in which you have relevant access rights.').'<br/>';
    }
    echo '</p>';

    //Check if have Full, Write or Read access in any budgets
    $budgetsAccess = false;
    $budgetsActionAccess = false;
    $budgets = getBudgetsByPerson($connection2, $session->get('gibbonPersonID'));
    $budgetsAll = null;
    if ($highestAction == 'Manage Expenses_all') {
        $budgetsAll = getBudgets($connection2);
        $budgetsAccess = true;
        $budgetsActionAccess = true;
    } else {
        if (is_array($budgets) && count($budgets)>0) {
            foreach ($budgets as $budget) {
                if ($budget[2] == 'Full' or $budget[2] == 'Write') {
                    $budgetsActionAccess = true;
                    $budgetsAccess = true;
                }
                if ($budget[2] == 'Read') {
                    $budgetsAccess = true;
                }
            }
        }
    }

    if ($budgetsAccess == false) {
        $page->addError(__('You do not have Full or Write access to any budgets.'));
        return;
    } 

    //Get and check settings
    $settingGateway = $container->get(SettingGateway::class);
    $expenseApprovalType = $settingGateway->getSettingByScope('Finance', 'expenseApprovalType');
    $budgetLevelExpenseApproval = $settingGateway->getSettingByScope('Finance', 'budgetLevelExpenseApproval');
    if ($expenseApprovalType == '' or $budgetLevelExpenseApproval == '') {
        $page->addError(__('An error has occurred with your expense and budget settings.'));
        return;
    } 

    // Check if there are approvers
    $result = $container->get(FinanceExpenseApproverGateway::class)->selectExpenseApprovers();
    if ($result->rowCount() < 1) {
        $page->addError(__('An error has occurred with your expense and budget settings.'));
        return;
    } 

    //Ready to go!
    $gibbonFinanceBudgetCycleID = '';
    if (isset($_GET['gibbonFinanceBudgetCycleID'])) {
        $gibbonFinanceBudgetCycleID = $_GET['gibbonFinanceBudgetCycleID'] ?? '';
    }

    if ($gibbonFinanceBudgetCycleID == '') {
            $data = [];
            $sql = "SELECT * FROM gibbonFinanceBudgetCycle WHERE status='Current'";
            $result = $connection2->prepare($sql);
            $result->execute($data);
        if ($result->rowcount() != 1) {
            echo "<div class='error'>";
            echo __('The Current budget cycle cannot be determined.');
            echo '</div>';
        } else {
            $row = $result->fetch();
            $gibbonFinanceBudgetCycleID = $row['gibbonFinanceBudgetCycleID'];
            $gibbonFinanceBudgetCycleName = $row['name'];
        }
    }

    if (empty($gibbonFinanceBudgetCycleID)) {
        return;
    }
    $result = $container->get(FinanceBudgetCycleGateway::class)->getByID($gibbonFinanceBudgetCycleID);

    if (empty($result)) {
        echo "<div class='error'>";
        echo __('The specified budget cycle cannot be determined.');
        echo '</div>';
    } else {
        $row = $result;
        $gibbonFinanceBudgetCycleName = $row['name'];
    }

    echo '<h2>';
    echo $gibbonFinanceBudgetCycleName;
    echo '</h2>';

    echo "<div class='linkTop'>";
    //Print year picker
    $previousCycle = getPreviousBudgetCycleID($gibbonFinanceBudgetCycleID, $connection2);
    if ($previousCycle != false) {
        echo "<a href='".$session->get('absoluteURL').'/index.php?q=/modules/'.$session->get('module').'/expenses_manage.php&gibbonFinanceBudgetCycleID='.$previousCycle."'>".__('Previous Cycle').'</a> ';
    } else {
        echo __('Previous Cycle').' ';
    }
    echo ' | ';
    $nextCycle = getNextBudgetCycleID($gibbonFinanceBudgetCycleID, $connection2);
    if ($nextCycle != false) {
        echo "<a href='".$session->get('absoluteURL').'/index.php?q=/modules/'.$session->get('module').'/expenses_manage.php&gibbonFinanceBudgetCycleID='.$nextCycle."'>".__('Next Cycle').'</a> ';
    } else {
        echo __('Next Cycle').' ';
    }
    echo '</div>';


    $status2 = $_GET['status2'] ?? '';
    $gibbonFinanceBudgetID2 = $_GET['gibbonFinanceBudgetID2'] ?? '';
    $canManageExpenseVouchers = canManageExpenseVouchers($guid, $connection2);
    $voucherStatus2 = $canManageExpenseVouchers ? ($_GET['voucherStatus2'] ?? '') : '';
    $paymentDateFilter = expensePaymentDateFilter($_GET['paymentDateMode2'] ?? '', $_GET['paymentDateFrom2'] ?? '', $_GET['paymentDateTo2'] ?? '');
    $paymentDateMode2 = $paymentDateFilter['mode'];
    $paymentDateFrom2 = $paymentDateFilter['from'];
    $paymentDateTo2 = $paymentDateFilter['to'];

    $paymentDatePlaceholder = __('Select a date range');
    $paymentDateSummary = expensePaymentDateSummary($paymentDateFrom2, $paymentDateTo2);
    $paymentDateSummaryText = $paymentDateSummary !== '' ? $paymentDateSummary : $paymentDatePlaceholder;

    $form = Form::create('searchForm', $session->get('absoluteURL').'/index.php', 'get');
    $form->setTitle(__('Filters'));
    $form->setClass('noIntBorder w-full');

    $form->addHiddenValue('q', '/modules/Finance/expenses_manage.php');
    $form->addHiddenValue('gibbonFinanceBudgetCycleID', $gibbonFinanceBudgetCycleID);

    $statuses = [
        '' => __('All'),
        'Requested' => __('Requested'),
        'Requested - Approval Required' => __('Requested - Approval Required'),
        'Approved' => __('Approved'),
        'Over Budget' => __('Approved over budget'),
        'Rejected' => __('Rejected'),
        'Cancelled' => __('Cancelled'),
        'Ordered' => __('Ordered'),
        'Paid' => __('Paid'),
    ];
    $row = $form->addRow();
        $row->addLabel('status2', __('Status'));
        $row->addSelect('status2')
            ->fromArray($statuses)
            ->selected($status2);

    $budgetsList = array_reduce($budgetsAll != null? $budgetsAll : $budgets, function($group, $item) {
        $group[$item[0]] = $item[1];
        return $group;
    }, array());
    $row = $form->addRow();
        $row->addLabel('gibbonFinanceBudgetID2', __('Budget'));
        $row->addSelect('gibbonFinanceBudgetID2')
            ->fromArray(array('' => __('All')))
            ->fromArray($budgetsList)
            ->selected($gibbonFinanceBudgetID2);

    if ($canManageExpenseVouchers) {
        $voucherFilters = [
            '' => __('All'),
            'Untracked' => __('Not Tracked'),
            'Pending Invoice' => __('Waiting for Invoice'),
            'Pending Invoice First' => __('First-time Waiting for Invoice'),
            'Pending Invoice Reissue' => __('Reissue Waiting for Invoice'),
            'Pending Print' => __('Waiting to Print'),
            'Pending Submission' => __('Waiting to Submit'),
            'Submitted' => __('Submitted to Finance'),
        ];
        $row = $form->addRow();
            $row->addLabel('voucherStatus2', __('Voucher Progress'));
            $row->addSelect('voucherStatus2')
                ->fromArray($voucherFilters)
                ->selected($voucherStatus2);
    }

    $paymentDateModes = [
        '' => __('All'),
        'range' => __('Specific Range'),
        'unset' => __('Not Yet Entered'),
    ];
    $paymentDateModeOptions = '';
    foreach ($paymentDateModes as $modeValue => $modeLabel) {
        $paymentDateModeOptions .= '<option value="'.htmlspecialchars($modeValue, ENT_QUOTES, 'UTF-8').'"'
            .($modeValue === $paymentDateMode2 ? ' selected' : '').'>'
            .htmlspecialchars($modeLabel, ENT_QUOTES, 'UTF-8').'</option>';
    }
    $paymentDateRangeHidden = $paymentDateMode2 === 'range' ? '' : ' hidden';
    $paymentDateClearHidden = $paymentDateSummary === '' ? ' hidden' : '';
    $row = $form->addRow();
        $row->addLabel('paymentDateMode2', __('Payment Date'));
        $row->addContent(
            '<div class="pd-field">'
            .'<select name="paymentDateMode2" id="paymentDateMode2" class="w-full min-w-0 flex-1 border py-2 text-gray-900 placeholder:text-gray-500 focus:ring-1 focus:ring-inset focus:ring-blue-500 sm:text-sm sm:leading-6 bg-white">'
            .$paymentDateModeOptions
            .'</select>'
            .'<div id="paymentDateRange" class="paymentDateRange'.$paymentDateRangeHidden.'"'
            .' data-placeholder="'.htmlspecialchars($paymentDatePlaceholder, ENT_QUOTES, 'UTF-8').'">'
            .'<div class="pd-tools">'
            .'<button type="button" id="paymentDateSummary" class="pd-summary'.($paymentDateSummary === '' ? ' is-empty' : '').'">'
            .htmlspecialchars($paymentDateSummaryText, ENT_QUOTES, 'UTF-8')
            .'</button>'
            .'<button type="button" id="paymentDateClear" class="pd-clear'.$paymentDateClearHidden.'" aria-label="'.htmlspecialchars(__('Clear'), ENT_QUOTES, 'UTF-8').'">×</button>'
            .'</div>'
            .'<input type="hidden" name="paymentDateFrom2" value="'.htmlspecialchars($paymentDateFrom2, ENT_QUOTES, 'UTF-8').'">'
            .'<input type="hidden" name="paymentDateTo2" value="'.htmlspecialchars($paymentDateTo2, ENT_QUOTES, 'UTF-8').'">'
            .'<div id="paymentDatePopover" class="pd-pop" hidden></div>'
            .'</div></div>'
        )->setClass('pd-value');
    $form->toggleVisibilityByClass('paymentDateRange')->onSelect('paymentDateMode2')->when('range');

    $row = $form->addRow();
        $row->addSearchSubmit($session, __('Clear Filters'), array('gibbonFinanceBudgetCycleID'));

    echo $form->getOutput();
    echo <<<'HTML'
<style>
.pd-value { justify-content: flex-start; align-items: stretch; }
.pd-field { display: flex; width: 100%; align-items: center; justify-content: flex-start; gap: 0.5rem; }
#paymentDateMode2 { flex: 1 1 0%; width: auto; min-width: 0; }
#paymentDateRange { position: relative; flex: 1 1 0%; min-width: 0; }
.pd-tools { display: flex; align-items: center; gap: 2px; width: 100%; }
.pd-summary, .pd-clear, .pd-nav, .pd-title, .pd-day, .pd-month {
    font: inherit;
    cursor: pointer;
    background: #fff;
    color: #111827;
}
.pd-summary {
    flex: 1 1 auto;
    min-width: 0;
    text-align: left;
    border: 1px solid #9ca3af;
    border-radius: 0.375rem;
    padding: 0.5rem 0.75rem;
    line-height: 1.5rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.pd-summary.is-empty { color: #6b7280; }
.pd-clear { flex: 0 0 auto; border: 0; background: transparent; color: #4b5563; padding: 0.4rem 0.35rem; font-size: 1.1rem; line-height: 1; }
.pd-pop {
    display: none;
    position: absolute;
    right: 0;
    top: 100%;
    z-index: 50;
    width: 17.5rem;
    margin-top: 4px;
    padding: 0.75rem;
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 0.5rem;
    box-shadow: 0 10px 15px rgba(0, 0, 0, 0.08);
}
.pd-pop.is-open { display: block; }
.pd-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.5rem; }
.pd-title { border: 0; font-weight: 600; padding: 0.25rem 0.5rem; border-radius: 0.375rem; }
.pd-nav { width: 1.75rem; height: 1.75rem; border: 0; border-radius: 0.375rem; }
.pd-nav:hover, .pd-title:hover, .pd-day:hover, .pd-month:hover { background: #f3f4f6; }
.pd-week, .pd-days { display: grid; grid-template-columns: repeat(7, 1fr); }
.pd-week { color: #6b7280; font-size: 0.75rem; text-align: center; margin-bottom: 0.25rem; }
.pd-day, .pd-month { border: 0; border-radius: 0.375rem; }
.pd-day { height: 2rem; }
.pd-day.is-muted { color: #9ca3af; }
.pd-day.is-in { background: #dbeafe; }
.pd-day.is-end, .pd-month.is-on { background: #2563eb; color: #fff; }
.pd-day.is-end:hover, .pd-month.is-on:hover { background: #1d4ed8; color: #fff; }
.pd-day.is-today { box-shadow: inset 0 0 0 1px #93c5fd; }
.pd-months { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.25rem; }
.pd-month { padding: 0.6rem 0.25rem; }
</style>
<script>
(function () {
    var root = document.getElementById('paymentDateRange');
    var mode = document.querySelector('[name="paymentDateMode2"]');
    var summary = document.getElementById('paymentDateSummary');
    var clearButton = document.getElementById('paymentDateClear');
    var pop = document.getElementById('paymentDatePopover');
    var fromInput = root ? root.querySelector('[name="paymentDateFrom2"]') : null;
    var toInput = root ? root.querySelector('[name="paymentDateTo2"]') : null;
    if (!root || !mode || !summary || !clearButton || !pop || !fromInput || !toInput) {
        return;
    }

    var placeholder = root.getAttribute('data-placeholder') || '';
    var view = 'day';
    var cursor = new Date();
    var anchor = '';
    var hover = '';
    var open = false;
    cursor.setDate(1);

    function pad(number) {
        return number < 10 ? '0' + number : String(number);
    }

    function iso(year, month, day) {
        return year + '-' + pad(month) + '-' + pad(day);
    }

    function parse(value) {
        var parts = String(value || '').split('-');
        if (parts.length !== 3) {
            return null;
        }
        var year = parseInt(parts[0], 10);
        var month = parseInt(parts[1], 10);
        var day = parseInt(parts[2], 10);
        if (!year || month < 1 || month > 12 || day < 1 || day > 31) {
            return null;
        }
        return { y: year, m: month, d: day };
    }

    function lastDay(year, month) {
        return new Date(year, month, 0).getDate();
    }

    function summaryText(from, to) {
        if (from && to && from > to) {
            var swapped = from;
            from = to;
            to = swapped;
        }
        var start = parse(from);
        var end = parse(to);
        if (start && end) {
            if (start.y === end.y && start.m === end.m && start.d === 1 && end.d === lastDay(start.y, start.m)) {
                return start.y + '年' + start.m + '月';
            }
            var startText = start.y + '年' + start.m + '月' + start.d + '日';
            if (from === to) {
                return startText;
            }
            var endText = start.y === end.y
                ? end.m + '月' + end.d + '日'
                : end.y + '年' + end.m + '月' + end.d + '日';
            return startText + ' – ' + endText;
        }
        var only = start || end;
        return only ? only.y + '年' + only.m + '月' + only.d + '日' : placeholder;
    }

    function paintSummary() {
        var text = summaryText(fromInput.value, toInput.value);
        summary.textContent = text;
        summary.classList.toggle('is-empty', text === placeholder);
        clearButton.classList.toggle('hidden', !fromInput.value && !toInput.value);
    }

    function bounds() {
        var from = fromInput.value;
        var to = toInput.value;
        if (anchor) {
            from = anchor;
            to = hover || anchor;
        }
        if (from && to && from > to) {
            var swapped = from;
            from = to;
            to = swapped;
        }
        if (!from || !to) {
            from = from || to;
            to = to || from;
        }
        return { from: from, to: to };
    }

    function commit(from, to) {
        if (from && to && from > to) {
            var swapped = from;
            from = to;
            to = swapped;
        }
        fromInput.value = from || '';
        toInput.value = to || '';
        anchor = '';
        hover = '';
        paintSummary();
        closePop(false);
    }

    function clearRange() {
        fromInput.value = '';
        toInput.value = '';
        anchor = '';
        hover = '';
        paintSummary();
        closePop(false);
    }

    function closePop(commitAnchor) {
        if (commitAnchor && anchor) {
            var day = anchor;
            anchor = '';
            commit(day, day);
            return;
        }
        open = false;
        anchor = '';
        hover = '';
        pop.classList.remove('is-open');
        pop.hidden = true;
    }

    function openPop() {
        var start = parse(fromInput.value) || parse(toInput.value);
        cursor = start ? new Date(start.y, start.m - 1, 1) : new Date();
        if (!start) {
            cursor.setDate(1);
        }
        view = 'day';
        anchor = '';
        hover = '';
        open = true;
        pop.hidden = false;
        pop.classList.add('is-open');
        render();
    }

    function render() {
        var year = cursor.getFullYear();
        var month = cursor.getMonth() + 1;
        pop.textContent = '';

        var head = document.createElement('div');
        head.className = 'pd-head';
        head.appendChild(navButton('prev', '‹'));
        head.appendChild(navButton('title', view === 'day' ? year + '年' + month + '月' : year + '年'));
        head.appendChild(navButton('next', '›'));
        pop.appendChild(head);

        if (view === 'month') {
            var months = document.createElement('div');
            months.className = 'pd-months';
            for (var monthNumber = 1; monthNumber <= 12; monthNumber++) {
                var monthFrom = iso(year, monthNumber, 1);
                var monthTo = iso(year, monthNumber, lastDay(year, monthNumber));
                var monthButton = document.createElement('button');
                monthButton.type = 'button';
                monthButton.className = 'pd-month' + (fromInput.value === monthFrom && toInput.value === monthTo ? ' is-on' : '');
                monthButton.textContent = monthNumber + '月';
                monthButton.dataset.action = 'month';
                monthButton.dataset.from = monthFrom;
                monthButton.dataset.to = monthTo;
                months.appendChild(monthButton);
            }
            pop.appendChild(months);
            return;
        }

        var week = document.createElement('div');
        week.className = 'pd-week';
        ['一', '二', '三', '四', '五', '六', '日'].forEach(function (label) {
            var cell = document.createElement('span');
            cell.textContent = label;
            week.appendChild(cell);
        });
        pop.appendChild(week);

        var grid = document.createElement('div');
        grid.className = 'pd-days';
        var first = new Date(year, month - 1, 1);
        var offset = first.getDay() === 0 ? 6 : first.getDay() - 1;
        var gridStart = new Date(year, month - 1, 1 - offset);
        var range = bounds();
        var today = new Date();
        var todayValue = iso(today.getFullYear(), today.getMonth() + 1, today.getDate());
        for (var index = 0; index < 42; index++) {
            var cellDate = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + index);
            var value = iso(cellDate.getFullYear(), cellDate.getMonth() + 1, cellDate.getDate());
            var dayButton = document.createElement('button');
            var className = 'pd-day';
            if (cellDate.getMonth() + 1 !== month) {
                className += ' is-muted';
            }
            if (value === todayValue) {
                className += ' is-today';
            }
            if (range.from && range.to && value >= range.from && value <= range.to) {
                className += (value === range.from || value === range.to) ? ' is-end' : ' is-in';
            }
            dayButton.type = 'button';
            dayButton.className = className;
            dayButton.textContent = String(cellDate.getDate());
            dayButton.dataset.action = 'day';
            dayButton.dataset.date = value;
            grid.appendChild(dayButton);
        }
        pop.appendChild(grid);
    }

    function navButton(action, text) {
        var control = document.createElement('button');
        control.type = 'button';
        control.className = action === 'title' ? 'pd-title' : 'pd-nav';
        control.textContent = text;
        control.dataset.action = action;
        return control;
    }

    pop.addEventListener('click', function (event) {
        var target = event.target.closest('button');
        if (!target) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        if (target.dataset.action === 'prev') {
            view === 'day' ? cursor.setMonth(cursor.getMonth() - 1) : cursor.setFullYear(cursor.getFullYear() - 1);
            render();
        } else if (target.dataset.action === 'next') {
            view === 'day' ? cursor.setMonth(cursor.getMonth() + 1) : cursor.setFullYear(cursor.getFullYear() + 1);
            render();
        } else if (target.dataset.action === 'title') {
            view = view === 'day' ? 'month' : 'day';
            render();
        } else if (target.dataset.action === 'month') {
            commit(target.dataset.from, target.dataset.to);
        } else if (target.dataset.action === 'day') {
            if (!anchor) {
                anchor = target.dataset.date;
                hover = anchor;
                render();
                return;
            }
            commit(anchor, target.dataset.date);
        }
    });

    function paintDays() {
        var range = bounds();
        pop.querySelectorAll('[data-action="day"]').forEach(function (day) {
            var value = day.dataset.date;
            day.classList.remove('is-in', 'is-end');
            if (range.from && range.to && value >= range.from && value <= range.to) {
                day.classList.add(value === range.from || value === range.to ? 'is-end' : 'is-in');
            }
        });
    }

    pop.addEventListener('mouseover', function (event) {
        var day = event.target.closest('[data-action="day"]');
        if (!anchor || !day || hover === day.dataset.date) {
            return;
        }
        hover = day.dataset.date;
        paintDays();
    });

    summary.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        if (open) {
            closePop(true);
        } else {
            openPop();
        }
    });

    clearButton.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        clearRange();
    });

    mode.addEventListener('change', function () {
        if (mode.value === 'range') {
            root.classList.remove('hidden');
            return;
        }
        clearRange();
    });

    document.addEventListener('click', function (event) {
        if (open && !root.contains(event.target)) {
            closePop(true);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && open) {
            closePop(true);
        }
    });

    paintSummary();
})();
</script>
HTML;

    $expenseGateway = $container->get(ExpenseGateway::class);

    $criteria = $expenseGateway->newQueryCriteria()
        ->sortBy(['defaultSortOrder', 'timestampCreator'])
        ->filterBy('budget', $gibbonFinanceBudgetID2)
        ->filterBy('status', $status2)
        ->filterBy('voucher', $voucherStatus2)
        ->filterBy('paymentDate', $paymentDateFilter['filter'])
        ->fromPOST();

    if ($highestAction == 'Manage Expenses_all') {
        $expenses = $expenseGateway->queryExpensesByBudgetCycleID($criteria, $gibbonFinanceBudgetCycleID);
    } else {
        $expenses = $expenseGateway->queryExpensesByBudgetCycleID($criteria, $gibbonFinanceBudgetCycleID, $session->get('gibbonPersonID'));
    }

    $expenses->transform(function (&$expense) use ($guid, $session, $gibbonFinanceBudgetCycleID, $connection2) {
        $expense['approvalRequired'] = approvalRequired($guid, $session->get('gibbonPersonID'), $expense['gibbonFinanceExpenseID'], $gibbonFinanceBudgetCycleID, $connection2, false);
    });

    if ($status2 == 'Requested - Approval Required') {
        $status2 = 'Requested';
        $expenses->filter(function ($expense) {
            return $expense['approvalRequired'];
        });
    }

    $urlParams = [
        'status2'                    => $status2,
        'gibbonFinanceBudgetCycleID' => $gibbonFinanceBudgetCycleID,
        'gibbonFinanceBudgetID2'     => $gibbonFinanceBudgetID2,
        'voucherStatus2'             => $voucherStatus2,
        'paymentDateMode2'           => $paymentDateMode2,
        'paymentDateFrom2'           => $paymentDateFrom2,
        'paymentDateTo2'             => $paymentDateTo2,
    ];
    $voucherScope = $budgetsActionAccess
        ? canBulkUpdateExpenseVouchers($connection2, $guid, $session->get('gibbonPersonID'))
        : false;

    $form = BulkActionForm::create('bulkAction', $session->get('absoluteURL') . '/modules/Finance/expenses_manage_processBulk.php?'.http_build_query($urlParams));
    $form->setTitle(__('View'));

    $form->addHiddenValue('address', $session->get('address'));

    $allowExpenseAdd = $settingGateway->getSettingByScope('Finance', 'allowExpenseAdd');
    if ($highestAction == 'Manage Expenses_all' and $allowExpenseAdd == 'Y') { //Access to everything
        $form->addHeaderAction('add', __('Add Expense'))
            ->setURL('/modules/Finance/expenses_manage_add.php')
            ->addParams($urlParams)
            ->displayLabel();
    }

    // DATA TABLE
    $table = $form->addRow()->addDataTable('expenses', $criteria)->withData($expenses);

    $table->modifyRows(function ($expense, $row) {
        if ($expense['status'] == 'Approved') $row->addClass('success');
        if ($expense['status'] == 'Rejected') $row->addClass('error');
        if ($expense['status'] == 'Cancelled') $row->addClass('dull');
        return $row;
    });

    if ($budgetsActionAccess) {
        $bulkActions = [
            'export' => __('Export'),
        ];
        if ($voucherScope) {
            $bulkActions['voucherIssue'] = __('Mark Invoice Issued');
            $bulkActions['voucherPrint'] = __('Mark Printed');
            $bulkActions['voucherSubmit'] = __('Mark Submitted to Finance');
            $bulkActions['voucherReissue'] = __('Return for Reissue');
            $bulkActions['voucherAssign'] = __('Record Untracked Orders');
            $form->toggleVisibilityByClass('voucherReissueFields')->onSelect('action')->when('voucherReissue');
            $form->toggleVisibilityByClass('voucherAssignFields')->onSelect('action')->when('voucherAssign');
        }

        $col = $form->createBulkActionColumn($bulkActions);
        if ($voucherScope) {
            $col->addTextField('voucherReissueReason')
                ->placeholder(__('Reason for reissue'))
                ->setClass('voucherReissueFields w-48 hidden');
            $col->addSelect('voucherAssignChoice')
                ->fromArray(expenseVoucherAssignChoices())
                ->placeholder(__('Where is the invoice now?'))
                ->setClass('voucherAssignFields w-64 hidden');
        }
        $col->addSubmit(__('Go'));

        $table->addMetaData('bulkActions', $col);
        $table->addMetaData('bulkActionSticky', true);
    }

    $table->addColumn('title', __m('Finance', 'Title'))
        ->description(__('Budget'))
        ->formatDetails(function ($values) {
            return Format::small($values['budget'] ?? '');
        });
    $table->addColumn('staff', __('Staff'))
        ->sortable(['surname', 'preferredName'])
        ->format(function ($values) {
            return Format::nameLinked($values['gibbonPersonIDCreator'], '', $values['preferredName'], $values['surname'], 'Staff', false, true);
        });
    $table->addColumn('status', __('Status'))
        ->description(__('Reimbursement'))
        ->formatDetails(function ($values) {
            return Format::small($values['paymentReimbursementStatus'] ?? '');
        });
    if ($canManageExpenseVouchers) {
    $table->addColumn('voucherStatus', __('Voucher Progress'))
        ->format(function ($values) use ($voucherScope, $session, $urlParams) {
            $label = formatExpenseVoucherProgress($values);
            $labelHtml = $label === '' ? '' : '<span style="display:inline-block;min-width:4.5em;white-space:nowrap">'.$label.'</span>';
            $canUpdate = $voucherScope === 'all'
                || ($voucherScope === 'own' && (int) ($values['gibbonPersonIDCreator'] ?? 0) === (int) $session->get('gibbonPersonID'));
            if (!$canUpdate) {
                return $labelHtml;
            }
            $icons = renderExpenseVoucherRowActions($values, $urlParams);
            if ($icons === '') {
                return $labelHtml;
            }

            return '<span class="inline-flex items-center gap-2" style="flex-wrap:nowrap">'.$labelHtml.$icons.'</span>';
        })
        ->formatDetails(function ($values) {
            $count = (int) ($values['voucherReissueCount'] ?? 0);
            if (($values['voucherStatus'] ?? '') === 'Pending Invoice' && $count > 0) {
                return Format::small(sprintf(__('Reissued %1$s time(s)'), $count));
            }
            return '';
        });
    }
    $table->addColumn('cost', __('Cost'))->description($session->get('currency'))
        ->format(Format::using('currency', 'cost'));
    // XXX: added by wxz
    // Show paymentAmount if it is not empty
    $table->addColumn('paymentAmount', __('Payment Amount'))->description($session->get('currency'))
        ->format(Format::using('currency', 'paymentAmount'));
    // XXX: ends here
    $table->addColumn('timestampCreator', __('Timestamp'))
        ->format(Format::using('date', 'timestampCreator'));
    $table->addColumn('paymentDate', __('Payment Date'))
        // XXX: added by wxz
        ->description(__('Date Self Paid'))
        ->format(Format::using('date', 'paymentDate'))
        ->formatDetails(function ($values) {
            if (($values['purchaseBy'] ?? '') == 'Self' && !empty($values['selfPaymentDate'])) {
                return Format::small(Format::date($values['selfPaymentDate']));
            }
            return '';
        });
        // XXX: ends here

    if ($budgetsActionAccess) {
    $table->addActionColumn()
        ->addParam('gibbonFinanceExpenseID')
        ->addParam('search', $criteria->getSearchText(true))
        ->addParams($urlParams)
        ->format(function ($expense, $actions) use ($highestAction, $urlParams) {

            if ($highestAction == 'Manage Expenses_all' && $expense['status'] == 'Requested' && $expense['approvalRequired'] == true) {
                $actions->addAction('approve', __('Approve/Reject'))
                        ->setURL('/modules/Finance/expenses_manage_approve.php')
                        ->setIcon('iconTick');
            }
            
            $actions->addAction('view', __('View'))
                    ->setURL('/modules/Finance/expenses_manage_view.php');

            $actions->addAction('print', __('Print'))
                    ->setURL(Url::fromHandlerModuleRoute('report.php', 'Finance', 'expenses_manage_print_print')->withQueryParams($urlParams + ['gibbonFinanceExpenseID' => $expense['gibbonFinanceExpenseID']]))
                    ->directLink();

            if ($highestAction == 'Manage Expenses_all') {
                if ($expense['status'] == 'Requested' || $expense['status'] == 'Approved' || $expense['status'] == 'Ordered' || ($expense['status'] == 'Paid' && $expense['paymentReimbursementStatus'] == 'Requested')) {
                    $actions->addAction('edit', __('Edit'))
                            ->setURL('/modules/Finance/expenses_manage_edit.php');
                }

                
            }
        });
    
        $table->addCheckboxColumn('gibbonFinanceExpenseID');
    }

    echo $form->getOutput();
}
