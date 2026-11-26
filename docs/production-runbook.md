# Elkris Foods DFAS - Phase E Production Runbook

This runbook covers the Sprint 12-14 release: executive intelligence, fixed assets, payroll, Nigerian statutory processing, opening balances, and hardening.

Use it together with the server deployment steps in `deploymentguide.md` (local server copy) or `DEPLOYMENT.md` (tracked repository copy).

## 1. Pre-deployment checklist

- [ ] Confirm a current database backup exists and has been downloaded off the server.
- [ ] Confirm a current `storage/` backup exists, including payment proofs and generated reports.
- [ ] Confirm `.env` has `APP_ENV=production` and `APP_DEBUG=false`.
- [ ] Confirm the queue worker and scheduler cron run under `www`.
- [ ] Confirm the release ZIP contains `composer.lock` and `package-lock.json`.
- [ ] Announce a maintenance window to Finance, Payroll, Procurement, and Warehouse users.
- [ ] Freeze payroll and invoice posting during the migration window.

## 2. Apply the Phase E database changes

Run the standard deployment steps, then:

```bash
sudo -u www -H "$PHP_BIN" artisan migrate:status | grep -E "fixed_assets|payroll|statutory|wht|reporting_indexes"
sudo -u www -H "$PHP_BIN" artisan migrate --force
```

This release adds:

- `fixed_assets` and `asset_depreciations`
- `employees`, `payroll_runs`, and `payroll_items`
- `statutory_remittances`
- WHT fields on `invoices` and `payment_vouchers`
- reporting indexes for VAT, WHT, payroll, production, and fixed assets

Refresh the chart of accounts so payroll, WHT, and fixed-asset ledger accounts exist:

```bash
sudo -u www -H "$PHP_BIN" artisan db:seed \
  --class=Database\\Seeders\\FinanceChartOfAccountsSeeder \
  --force
```

The seeder is idempotent: it updates account names and mappings and only creates accounting periods when none exist. It does not delete posted balances.

## 3. Import legacy opening balances

Generate a template of active balance-sheet accounts:

```bash
sudo -u www -H "$PHP_BIN" artisan finance:import-opening-balances \
  --template=storage/app/opening-balances.csv
```

Required columns:

```text
account_code,account_name,debit,credit,description
```

Rules:

- Use account codes from **Chart of Accounts**.
- Enter a debit **or** a credit per line, not both.
- Total debits must equal total credits.
- Use only assets, liabilities, and equity accounts.
- Post the opening entry at the first day of the financial year, for example `--date=2026-01-01`.

Import once:

```bash
sudo -u www -H "$PHP_BIN" artisan finance:import-opening-balances \
  storage/app/opening-balances.csv \
  --date=2026-01-01 \
  --force
```

The command refuses a second import unless `--force` is supplied. Before forcing a second run, reverse the existing **Opening balances** journal in the UI.

Verify:

```bash
sudo -u www -H "$PHP_BIN" artisan tinker --execute '
  $entry = App\Models\JournalEntry::where("description", "Opening balances")->latest("id")->first();
  dump($entry?->reference, $entry?->status, $entry?->isBalanced());
'
```

## 4. Schedules and queues

```bash
sudo -u www -H "$PHP_BIN" artisan schedule:list
sudo -u www -H "$PHP_BIN" artisan queue:restart
```

Confirm the scheduler includes:

```text
0 * * * *  php artisan reports:run-scheduled
```

If the server does not already run Laravel's scheduler, add this cron entry for `www`:

```cron
* * * * * cd /www/wwwroot/dfas.elkrisfoods.com && /usr/bin/php8.3 artisan schedule:run >> /dev/null 2>&1
```

Use the demo path and PHP binary where appropriate.

## 5. Post-deployment verification

- [ ] `/admin/executive-dashboard` opens and every KPI drill-down tab works.
- [ ] `/admin/fixed-assets` lists assets and the create form opens.
- [ ] A new asset can be capitalised from **Post Acquisition** and posts to the fixed-asset ledger.
- [ ] `/admin/depreciation-schedule` opens and **Run Depreciation** posts a balanced journal.
- [ ] `/admin/employees` and `/admin/payroll-runs` open.
- [ ] A test payroll run calculates PAYE, pension, NHF, NSITF, and ITF.
- [ ] Approving payroll posts salaries, statutory liabilities, and net pay.
- [ ] Paying payroll posts the net-pay clearing entry.
- [ ] `/admin/tax-statutory` shows VAT, WHT, payroll statutory, and remittance tabs.
- [ ] A supplier payment with WHT posts the WHT payable liability.
- [ ] A WHT or PAYE remittance clears the liability and credits the bank.
- [ ] A scheduled report generates a CSV/XLSX file and sends the in-app notification.
- [ ] Trial balance totals agree; balance sheet assets equal liabilities plus equity.
- [ ] Customer statements, invoice PDFs, payment voucher PDFs, and payslips download.

## 6. Payroll role separation

The HR role is limited to payroll preparation:

- HR can manage employees, create payroll runs, calculate them, and download payslips.
- HR cannot approve payroll, post payroll to the ledger, pay salaries, or record statutory remittances.
- Finance roles (Accountant, General Accountant, Manager, General Manager, Admin) retain approval, payment, and remittance authority.
- HR cannot access Financial Reports, Invoices, Tax & Statutory, Fixed Assets, or the Executive Dashboard.

Confirm this separation during UAT with one HR account and one Finance account.

## 7. Security review checks

- [ ] `APP_DEBUG=false` and `APP_ENV=production`.
- [ ] HTTPS is enforced and `SESSION_SECURE_COOKIE=true`.
- [ ] `composer install --no-dev --optimize-autoloader` was used.
- [ ] The old database connection is removed from `.env` after final migration.
- [ ] Only `admin` can access **System Maintenance** and its raw SQL tools.
- [ ] API login is limited to 5 requests per minute; authenticated API traffic to 60 per minute.
- [ ] Resigned or transferred staff are deactivated in **Users**.
- [ ] `storage/` and `bootstrap/cache` are writable by `www` only.
- [ ] Payment-proof and report files are not publicly browsable outside `public/storage`.

## 8. Performance checks

- [ ] The Phase E reporting-index migration is applied.
- [ ] OPcache is enabled for PHP 8.3/8.4.
- [ ] Config, route, view, and Filament caches are rebuilt.
- [ ] Queue workers run with `--tries=3` and restart on deployment.
- [ ] The slow query log is enabled during UAT.
- [ ] Executive dashboard and financial reports load in under two seconds on production-sized data.
- [ ] Large scheduled reports are generated by the hourly command, not in a web request.

## 9. UAT scenarios before sign-off

- [ ] Procure stock: requisition -> purchase order -> goods receipt -> supplier invoice -> WHT payment -> WHT remittance.
- [ ] Sell on credit: sales approval -> invoice -> receipt voucher -> customer statement and debtor ageing.
- [ ] Run payroll: calculate -> approve -> pay -> remit PAYE/pension/NHF/NSITF/ITF.
- [ ] Fixed assets: acquire -> depreciate -> dispose with gain or loss.
- [ ] Reports: executive KPI drill-down, CSV/XLSX export, scheduled email/in-app delivery.
- [ ] Period close: post adjustments, close the month, confirm new postings are blocked.

## 10. Rollback guidance

If a code rollback is required:

1. Put the site into maintenance mode.
2. Restore the previous release files.
3. Restore the database backup if Phase E data has already been entered.
4. Run `php artisan optimize:clear`, rebuild caches, and restart queue workers.
5. Bring the site out of maintenance mode.

Do **not** run `migrate:rollback` on production after Phase E data exists. Reverse individual opening-balance, payroll, or WHT entries through the application instead, so the audit trail remains intact.
