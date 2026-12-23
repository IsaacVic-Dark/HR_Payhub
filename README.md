# Loan restrictions

Apply on top of the P9 update. Back up first, then copy `backend/` and `frontend/`.

1. Run `backend/database/2026_12_loans.sql` (existing database only).
2. `composer dump-autoload`.
3. Process every draft or reviewed payrun again, so loan deductions are planned with the new rules.

## Check your existing data

Running loans with no monthly deduction are not recovered until you set one:

    SELECT id, employee_id, amount FROM loans
    WHERE status IN ('approved','active') AND COALESCE(monthly_deduction,0) = 0;

Loan lines already taken by finalized payruns (balances were never reduced). Compare them with
what staff should have paid, then record the correct repayments:

    SELECT pr.payrun_name, pd.employee_id, d.amount
    FROM payrun_deductions d
    JOIN payrun_details pd ON pd.id = d.payrun_detail_id
    JOIN payruns pr ON pr.id = pd.payrun_id
    JOIN organization_configs oc ON oc.id = d.config_id
    WHERE oc.config_type = 'loan' AND pr.status = 'finalized';
