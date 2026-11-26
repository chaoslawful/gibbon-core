-- Over-budget approval records a frozen authorization and the board photographs.
-- Run once on databases that have not yet applied version 30.0.01.5-od.

DROP PROCEDURE IF EXISTS gibbonOdExpenseException;
CREATE PROCEDURE gibbonOdExpenseException()
BEGIN
  IF (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gibbonFinanceExpense' AND COLUMN_NAME = 'budgetException') = 0 THEN
    ALTER TABLE `gibbonFinanceExpense`
      ADD `budgetException` enum('Y','N') NOT NULL DEFAULT 'N' AFTER `budgetEncumbered`,
      ADD `budgetExceptionAmount` decimal(12,2) DEFAULT NULL AFTER `budgetException`,
      ADD `budgetExceptionBalance` decimal(12,2) DEFAULT NULL AFTER `budgetExceptionAmount`,
      ADD `budgetExceptionOverrun` decimal(12,2) DEFAULT NULL AFTER `budgetExceptionBalance`,
      ADD `budgetExceptionAllocation` decimal(12,2) DEFAULT NULL AFTER `budgetExceptionOverrun`,
      ADD `budgetExceptionSpent` decimal(12,2) DEFAULT NULL AFTER `budgetExceptionAllocation`,
      ADD `budgetExceptionRequested` decimal(12,2) DEFAULT NULL AFTER `budgetExceptionSpent`,
      ADD `budgetExceptionReason` text NULL AFTER `budgetExceptionRequested`,
      ADD `budgetExceptionResolutionDate` date DEFAULT NULL AFTER `budgetExceptionReason`,
      ADD `gibbonPersonIDBudgetException` int(10) UNSIGNED ZEROFILL DEFAULT NULL AFTER `budgetExceptionResolutionDate`,
      ADD `timestampBudgetException` timestamp NULL DEFAULT NULL AFTER `gibbonPersonIDBudgetException`;
  END IF;
  CREATE TABLE IF NOT EXISTS `gibbonFinanceExpenseExceptionFile` (
    `gibbonFinanceExpenseExceptionFileID` int(10) UNSIGNED ZEROFILL NOT NULL AUTO_INCREMENT,
    `gibbonFinanceExpenseID` int(14) UNSIGNED ZEROFILL NOT NULL,
    `path` varchar(255) NOT NULL,
    `sequenceNumber` tinyint UNSIGNED NOT NULL,
    PRIMARY KEY (`gibbonFinanceExpenseExceptionFileID`),
    KEY `gibbonFinanceExpenseID` (`gibbonFinanceExpenseID`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
  SELECT COLUMN_TYPE INTO @exceptionActionType FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gibbonFinanceExpenseLog' AND COLUMN_NAME = 'action';
  IF LOCATE('Approval - Over Budget', @exceptionActionType) = 0 THEN
    SET @exceptionActionSql = CONCAT('ALTER TABLE `gibbonFinanceExpenseLog` MODIFY `action` ', LEFT(@exceptionActionType, CHAR_LENGTH(@exceptionActionType) - 1), ',''Approval - Over Budget'') NOT NULL');
    PREPARE exceptionActionStmt FROM @exceptionActionSql;
    EXECUTE exceptionActionStmt;
    DEALLOCATE PREPARE exceptionActionStmt;
  END IF;
END;
CALL gibbonOdExpenseException();
DROP PROCEDURE IF EXISTS gibbonOdExpenseException;
