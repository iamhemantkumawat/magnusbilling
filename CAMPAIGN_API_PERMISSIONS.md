# Voice broadcasting API permissions

Send an HMAC-signed form POST to `/index.php/{module}/{action}`. Include the matching
`module` and `action` in the signed fields and use the existing Magnus API nonce
and signing convention. Keep the key and signing secret on the portal server.

| Module | Actions | API key rights |
| --- | --- | --- |
| campaign | concurrencyLimit, voiceOptions, previewSpeech, runHistory, runDetails, runStatus | Read |
| campaign | quick (legacy campaign creation) | Create |
| campaign | quickPreview, startCampaign, testCampaign, pauseCampaign, resumeCampaign, stopCampaign | Edit |
| campaign | voiceTts | Edit and root account |
| ivr | previewSpeech | Read |
| sip | registrationDefaults | Read and administrator account |

For `quickPreview` and `startCampaign`, supplying `run_csv` also requires Create.
Supplying `run_phonebook` requires Read in addition to Edit. Use one source per request.
CSV starts still require `confirm_consent=1`. Existing group and controller checks
continue to apply. A signed request denied by the API action policy returns HTTP 403.

The API runs as the key's Magnus account. When using a shared service account,
NestJS must independently verify ownership of each campaign, run and contact list.
Do not expose root configuration through client routes.

Run `php tests/campaign-api-permissions.php` to check the permission matrix without
connecting to a database or starting any calls.
