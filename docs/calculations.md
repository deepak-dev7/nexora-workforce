# Calculation and reporting rules

## Money and document totals

NEXORA stores money in integer minor units. INR, USD, EUR and GBP use two decimal places. JPY uses zero. Invoice quantities support three decimal places, and discounts and taxes support two percentage decimal places. The server rounds each discounted line subtotal half up to a minor unit. It then applies and rounds line tax. The document totals sum the stored line subtotals and taxes. The client previews the same calculation, and PDFs read the stored results.

Invoice numbering reserves the next organization-wide sequence at issue time in a database transaction. The date year appears in the number and the sequence continues across years. Issued invoices and sent quotations preserve customer details, brand settings and line amounts at finalization. A quotation conversion creates a single draft invoice linked to the accepted quotation.

An invoice's outstanding balance equals its issued total less active recorded payments. Cancelled drafts and invoices fall outside sales totals. A payment reversal reopens the balance and preserves the original payment and reason. Recording a payment tracks money collected outside Workforce.

## Attendance and leave

Work dates follow the organization time zone. A shift that ends before its start rolls over to the following calendar day. Working minutes are elapsed minutes less the shift break. Overtime begins above standard shift minutes when the shift enables it. Late time applies after the grace period. Personal clock records must be reviewed before payroll counts them.

Approved leave applies on the employee's scheduled working days. Organization holidays and days outside the employee's workweek do not consume leave. Paid leave consumes a calendar-year category allocation, with an individual override available for each employee. Requests that cross a year boundary are entered as two requests.

Dashboard attendance percentage divides present-day equivalents by elapsed scheduled days within the selected period. A half-day counts as one half. The daily headcount includes half-day employees in the present count, and counts absences only when explicitly recorded. Upcoming scheduled days do not lower the displayed attendance percentage.

## Payroll

A payroll run uses one calendar month. For scheduled-day proration, the monthly base is multiplied by eligible paid days divided by all scheduled working days in the month. For calendar-day proration, calendar days form the denominator and eligible holiday or weekly-off days during employment count towards pay. Scheduled-day proration excludes holidays and weekly days off from the denominator. Employment dates constrain payroll eligibility.

Daily employees receive their daily rate for eligible paid working days. Hourly employees receive their hourly rate for approved regular minutes, plus scheduled paid-leave minutes when the organization enables paid leave for hourly wages. Approved overtime uses the configured multiplier. Monthly and daily overtime derive an equivalent hourly rate from the period-start shift's standard hours. When an approved leave day and a worked entry overlap, the leave rules take precedence on scheduled days.

The system rounds each computed component to a minor unit, then adds configured earnings and deductions at their stored amounts. Net pay equals gross less deductions. Payroll cannot be submitted when a deduction total exceeds gross. Submitted payroll uses captured calculations, and approval releases the resulting payslips. Later salary updates take effect in their own months. Statutory deductions use employer-defined components. Review actual payroll, tax and invoice requirements for each business before using them in production.

## Financial reporting

Invoiced sales use the document issue date and exclude drafts and cancelled invoices. Cash receipts use recorded payment dates and exclude reversed payments. Operating expenses count approved, unarchived expenses and exclude categories flagged as payroll-related. Dashboard outstanding covers all open invoices, independent of the selected sales period. Customer statements also include configured opening balances.

The MVP covers operational reporting in one currency per organization, monthly payroll and payments collected outside the application.
