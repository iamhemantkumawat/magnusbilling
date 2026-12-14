# Voice campaigns, Phase 1

This branch is for integration testing. Build the Sencha frontend and run the database migration together before enabling cron. The existing cron entry calls massivecall every minute. Start records a contact snapshot and returns without placing calls. Check campaign validates the voice schedule only.

## Run rules

- Manual waits for Start. Always and Scheduled can start the first run automatically when active. Scheduled checks the server weekday, dates and daily window. The stop time is exclusive. Use Start for subsequent runs. Cron never restarts a stopped or completed run.
- Pause and Stop prevent new dispatches. Calls handed to Asterisk can finish. Resume keeps the same snapshot. Stop cancels pending work and preserves incomplete progress.
- Only active numbers with explicit voice consent on a phonebook owned by the campaign user qualify. Existing contacts start with unknown consent. Use international digits with an optional leading plus. Keep opted-out records or add the number to the permanent restricted list. Deleting a contact also deletes its contact-level opt-out.
- A run deduplicates numbers across linked books. Remaining counts contacts, not attempts. Exclusions after start count as processed. Failures count contacts after retries are exhausted.
- Retries default to zero. Set up to five retries and 1–1440 minutes between attempts. The worker only retries a matching archived failed or expired Asterisk file. Verify archive access and retention on every dialer. Unknown handoffs require operator review. Do not blindly replay them.
- Existing campaign, account and credit limits still apply. Online calls and outstanding campaign claims are counted conservatively and can overlap. This may reduce throughput.
- Before upgrading, finish or stop legacy runs. The worker does not adopt old runs without snapshots. Existing campaigns must be reviewed for consent and schedule before deployment.

## Verification

On an isolated MB8 test server with a pre-migration schema, create an empty mbilling_test_voice database and run `php tools/tests/campaign-engine.php` with local database access. Tests create temporary tables using the original table definitions only. The call writer, tariff lookup and credit service are simulated.

Before release, verify the compiled UI, real cron dispatch, archive statuses, answered-call callbacks and concurrency on a closed test extension. Confirm migrations on an upgraded database. SIP selection, spending budgets and billing reconciliation belong to Phase 2.
