# Deployment Checklist

## Before Deploy

- Confirm `.env` points to the intended MySQL database.
- Run migrations in a staging environment first.
- Confirm queues, cache, Redis, Reverb, and mail settings.
- Confirm file storage permissions.
- Confirm Vite assets build successfully.
- The account activation page uses Livewire and the KernelBridge Laravel licensing package. For the current Composer path repository, make `../kernelbridge-license/packages/laravel` available during installation; use a versioned package source for deployments where that path is unavailable.
- Configure the KernelBridge API URL and server-side platform credential for the intended environment. Never expose the credential in frontend assets.
- Publish the KernelBridge activation stylesheet and logo if Composer scripts are disabled or assets are not present.

### Platform licensing credential

The AlignEx platform backend requires a product-scoped credential, not a subscription-bound installation credential. In KernelBridge administration, open **Operations > Integration Credentials**, select the AlignEx product and the **Platform licensing integration** preset (`licensing:account-link`), and issue a token with a distinct client name. Copy the one-time token to `KERNELBRIDGE_API_TOKEN` in the AlignEx server environment or secret manager, not the KernelBridge server environment or browser. Do not send it in tickets or logs. If configuration was cached, run `php artisan config:clear` in AlignEx and restart long-running workers before retrying. Do not replace credentials used by other installations.

The error `This credential is restricted to installation licensing.` means the configured token is subscription-bound and cannot call platform account-link endpoints. The separate platform token must belong to AlignEx, be active, and have the `licensing:account-link` scope.

Offline server codes display the linked plan's expiry; activation uses the current linked license expiry even for an older code. The server exchanges its installation code with KernelBridge and uses the signed entitlement snapshot, not the platform's unsigned feature list, for licensed feature decisions. Refresh the platform license after a subscription change, and ensure the scheduler runs for automatic reconciliation. A plan with no expiry remains non-expiring; the activation-code expiry is a separate field. Deploy the AlignEx database migration and an updated AlignEx Server build before using this flow.

## Commands

```bash
php artisan vendor:publish --tag=kernelbridge-licensing-assets --force
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
npm run build
php artisan test
```

## Security

- Confirm `APP_DEBUG=false`.
- Confirm candidate API responses hide answer keys.
- Confirm admin routes require authenticated portal users.
- Confirm candidates cannot access `/dashboard`.
- Confirm supervisors and examiners cannot access unrelated tenants.
- Rotate credentials after staging imports.

## Operational Checks

- Log in as super admin.
- Switch through organization, secondary school, professional school, and CBT center contexts.
- Create one exam per context.
- Generate candidate papers.
- Complete a candidate exam using `/exam/login`.
- Verify result calculation and audit logs.
- Verify certificates for certification exams.
- As an authorized license manager, open `/license-activation` and verify the KernelBridge-branded page loads its stylesheet and logo. Test linking and status refresh with staging credentials; an approved link must also have an active license before access is granted.

## Rollback Notes

- Backup database before migration.
- Keep previous build assets available.
- Use `php artisan down` only during planned maintenance windows.
- Do not roll back migrations containing live exam attempts without a data recovery plan.
