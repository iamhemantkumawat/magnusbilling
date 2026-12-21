# Managed voice campaign worker

Use for a single MB8 host with local AMI, the campaign tables, and a deployed billing AGI. This optional service replaces the massivecall cron job on that host. The default installer retains the call-file path. It never needs to load pbx_spool or reload PJSIP.

Before enabling, review all automatic campaigns, outstanding calls, schedules, consent, billing and local AMI permissions. Disable the legacy massivecall job and wait for existing workers to exit. Confirm the service account can read the local manager configuration, that exactly one account declares originate, and that billing and mbcast-g711 are already loaded. Keep manager credentials private. Check that the local speech engine or selected provider is configured and that permissions permit calling.

Capture the maximum pkg_campaign_run.id and pkg_campaign.id during a quiet deployment with no open runs. Store those two nonnegative integers in a root-owned /etc/mbilling-voice-worker.json readable by www-data, for example on an empty database:

    {"last_run":0,"last_campaign":0}

Never use zero for a populated database. Do not reset these values on upgrades. The worker skips runs at or below last_run. Existing campaigns require a new dashboard or API start. A new active always or scheduled campaign can start automatically in its window if it has no prior run. Manual campaigns require an explicit start.

Install script/mbilling-voice.service under /etc/systemd/system and use systemctl daemon-reload, then systemctl enable --now mbilling-voice.service. Inspect the journal and verify that deployment did not change existing run counts. The worker polls about every two seconds when idle, recycles after 15 minutes, and drains pending originate replies before a normal recycle. The worker limits the host to 10 active campaign attempts and spaces origination by at least 500 ms. Account and campaign limits still apply. These limits are operational defaults, not measured carrier capacity.

The worker intersects a configured SIP trunk group with the tariff group. It checks for a G.711 mbcast endpoint first and otherwise uses the configured trunk with a campaign-only media offer. Each call uses the normal billing context, run token and AGI. AMI sockets receive only their own originate replies. Unknown delivery outcomes pause for operator review. Never replay an unconfirmed attempt. A clean AMI failure uses the campaign retry settings. Multiple registered SIP contacts ring in one Dial for voice transfers.

To suspend new work, pause campaigns from the dashboard, allow pending handoffs to finish and disable the service. Keep the cutoff file and legacy cron disabled. Before rollback, verify the queue and call state. Do not restore the previous command with any active scheduler. Service files outside the webroot need separate review on upgrade.

The tests/voice-worker.php harness requires a disposable MariaDB socket under /run/mb-voice-test/ with no access to production databases, php-mysql, pcntl and an isolated network. It creates a synthetic database named voice_test. It exercises concurrent owner locks and capacity checks, multiple simulated manager replies, and scheduler cutoffs. No carrier calls are made.
