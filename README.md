# expenseTrackerAPI

## Deploying the expense attachment changes

1. Back up the existing `public/upload_receipt` and `public/upload_doc` directories before checking out the update. Some files were previously tracked and Git will remove those copies.
2. Block web access to both legacy paths at the server or proxy and clear any cached copies. The included Apache rewrite rule covers deployments that honor `public/.htaccess`. Configure equivalent deny rules on other servers.
3. Deploy with a writable, persistent `storage/app/expense-attachments` directory shared by all app instances that serve expenses. Keep this directory outside the document root and public storage links.
4. Run `php artisan expenses:move-attachments /path/to/staged-copy` using a working copy of the backup. The source must contain the two upload directories. Running the command without a source moves remaining files from the live public directory. It preserves the relative paths in existing expense records.
5. Use the returned receipt and document URLs with the client's API authentication. For bearer tokens, fetch the URL with the Authorization header and display or save the returned blob as needed.

## Environment configuration

Keep the deployed environment configuration outside Git and set `APP_DEBUG=false` in production. Rotate the previously committed database credential. Before rotating the Laravel application key, inventory encrypted data and plan its migration and any session invalidation. Update the deployment's secret store and rebuild the Laravel configuration cache after changing settings.

## Savings transfers

Run `php artisan migrate --force` against the existing application database before serving this release.

Send an authenticated `POST /api/savings/transfer` request with `saving_category`, `amount`, `transfer_key` (a UUID generated once per transfer), and optional `remarks`. For example, transfer `500.00` from `CIT` with remarks `CIT withdrawal`. The amount is drawn from that category's unfiltered savings balance. Reuse the same UUID and payload when retrying a request whose outcome is unknown. A new transfer returns 201 and a successful replay returns 200.

Use `GET /api/savings/transfer-options` for category balances. Transfer entries appear in `GET /api/savings` with `is_transfer: true`, a positive transfer amount in `add_saving`, remarks, and a running savings total. The account statement lists them as credits labeled **Saving Transfer Balance**. They are internal transfers and do not increase income.

For a bulk transfer, use `POST /api/savings/transfer-selected` with a new UUID in `transfer_key`, optional shared `remarks`, and up to 100 distinct entries in `entries`. Each entry includes the savings row `id` and decimal `amount`. Use `transferable_amount` from `GET /api/savings` to find each row's available amount, even when filtering the list.

```json
{
  "entries": [
    { "id": 33, "amount": "500.00" },
    { "id": 36, "amount": "250.00" }
  ],
  "transfer_key": "70adc55b-a5f0-4dfa-af6a-17631e901561",
  "remarks": "Transfer to balance"
}
```

The request credits today's balance once and records a transfer for each source row. If any row is unavailable, the whole request fails. The source category is preserved and serves as the default remark. Earlier category transfers did not link individual rows, so they reduce the oldest available entries in their category first. Reuse the same UUID and payload to retry a bulk request safely.

New transfers reduce the reported savings total only for source rows originally marked **Deduct from balance**. Every transfer credits the balance, and every transferred amount uses up the source's transferable amount, including transfers with a zero savings deduction. Savings rows expose the actual change as `savings_deduction` on transfer entries. Earlier transfer records with a null deduction retain their original full deduction. Category transfers use the oldest available entries first.

## Forgot password API

Run `php artisan migrate --force` to create the `password_reset_challenges` table. Configure the production mailer and sender using the deployment's `MAIL_*` settings so reset codes reach the user's registered email.

These endpoints are public and accept JSON. Send `Accept: application/json` and `Content-Type: application/json`.

1. `POST /api/forgot-password` with `{"email":"user@example.com"}`. A successful request returns `202`. The six-digit code is sent by email when the account exists. Wait at least one minute before requesting another code.
2. `POST /api/verify-otp` with `{"email":"user@example.com","otp":"012345"}`. Send the code as a string to preserve leading zeros. A valid code returns `200` with a single-use `reset_token` and `expires_in` in seconds. The code expires in 10 minutes or after five incorrect attempts.
3. `POST /api/reset-password` with the same `email`, the returned `reset_token`, and matching `password` and `password_confirmation` fields. The reset token expires in 10 minutes. A successful reset returns `200`, revokes existing API tokens, and requires users to sign in with the new password.

Invalid or expired codes and reset tokens return `422`. These endpoints share a per-IP rate limit and return `429` when it is exceeded.

## Admin access

Deploy the backend and run `php artisan migrate --force`. The migration adds a nullable `users.access_role` field and an `admin_access_requests` table. Existing users retain their regular access. Approved admin accounts use `a`, and superadmin accounts use `sa`.

To provision a superadmin directly in the database, run the following from the deployed Laravel directory. If the email is new, enter the requested account details. Enter a fresh password at the hidden prompts.

```bash
php artisan admin:provision-superadmin sachinmrjn001@gmail.com
```

The command hashes the password, sets the superadmin role, and revokes existing API tokens for that account. The superadmin signs in at `/superadmin` and lands on the approval view. Their authenticated API access is restricted to reviewing requests, approving requests, and signing out.

- `POST /api/admin-access/request` accepts `{"email":"user@example.com"}` and sends an email code to an eligible registered user.
- `POST /api/admin-access/verify` accepts `{"email":"user@example.com","otp":"012345"}` and submits the verified request to the superadmin. Configure real production mail delivery using the deployment's `MAIL_*` settings.
- `GET /api/admin-access/requests` and `POST /api/admin-access/requests/{userId}/approve` require a superadmin bearer token. The list contains request and verification metadata. Codes are stored as keyed hashes and delivered to the requester by email.

### Login types

`POST /api/login` accepts `email`, `password`, and `login_type`. Use `main` for regular individual and company accounts, `admin` for accounts with role `a`, and `superadmin` for accounts with role `sa`. Omitting `login_type` uses `main`. A valid password with the wrong login type returns HTTP 401 before an access token is issued.
